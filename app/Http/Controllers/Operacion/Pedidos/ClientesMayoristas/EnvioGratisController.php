<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteEnvioGratis;
use App\Models\Operacion\Pedidos\ClientesMayoristas\GrupoCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\SucursalEntrega;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteCobroEnvio;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class EnvioGratisController extends Controller
{
    // ============================================================
    // VISTA PRINCIPAL
    // ============================================================
    public function index(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$clienteId) {
            return redirect()->route('contexto.index')
                ->with('error', 'Debes seleccionar una empresa primero');
        }

        $grupos = GrupoCliente::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('ActivoInactivo', 1)
            ->orderBy('Nombre')
            ->get(['IdGrupoCliente', 'Nombre']);

        return Inertia::render('Operacion/ClientesMayoristas/EnviosGratis/Index', [
            'grupos'       => $grupos,
            'grupoFiltro'  => $request->query('grupo'),
            'diasSemana'   => PedidoClienteEnvioGratis::dias(),
        ]);
    }

    // ============================================================
    // LISTADO DE OPERADORES Y SUS SUCURSALES CON DÍAS/COBRO (AJAX)
    // ============================================================
    public function getClientes(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $buscar    = trim($request->get('q', ''));
        $grupoId   = $request->get('grupo');

        try {
            $query = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_identificador as i')
                ->join('todos_operador as o', 'i.IdIdentificador', '=', 'o.IdIdentificador')
                ->join('todos_operador_tipo as ot', 'o.IdOperadorTipo', '=', 'ot.IdOperadorTipo')
                ->join('todos_operador_sucursaldb as osd', 'osd.IdOperador', '=', 'o.IdOperador')
                ->join('operacion_pedidos_operadores_clientes as opc', 'opc.IdOperador', '=', 'o.IdOperador')
                ->where('ot.Detalle', 'PedidoClientes')
                ->where('o.ActivoInactivo', 0)
                ->where('osd.IdCliente', $clienteId)
                ->where('osd.IdSucursal', $sucursalId)
                ->where('opc.IdCliente', $clienteId)
                ->where('opc.Ciudad', 1);

            if (strlen($buscar) >= 2) {
                $query->where(function ($q) use ($buscar) {
                    $q->where('i.Nombre', 'LIKE', "%{$buscar}%")
                    ->orWhere('i.CI_NIT', 'LIKE', "%{$buscar}%");
                });
            }

            if ($grupoId) {
                $idsEnGrupo = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('operacion_pedidos_grupos_clientes_detalle')
                    ->where('IdGrupoCliente', $grupoId)
                    ->where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->pluck('IdIdentificador')
                    ->toArray();

                if (empty($idsEnGrupo)) {
                    return response()->json(['success' => true, 'data' => []]);
                }

                $query->whereIn('i.IdIdentificador', $idsEnGrupo);
            }

            $operadores = $query
                ->select('i.IdIdentificador', 'o.IdOperador', 'i.Nombre', 'i.CI_NIT')
                ->orderBy('i.Nombre')
                ->distinct()
                ->limit(200)
                ->get();

            if ($operadores->isEmpty()) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $idsOperadores = $operadores->pluck('IdOperador')->toArray();
            
            $sucursales = SucursalEntrega::porContexto()
                ->whereIn('IdOperador', $idsOperadores)
                ->activas()
                ->orderBy('Nombre')
                ->get()
                ->groupBy('IdOperador');

            $resultado = $operadores->map(function ($op) use ($sucursales, $clienteId, $sucursalId) {
                $sucsOp = $sucursales[$op->IdOperador] ?? collect();
                $idsSucs = $sucsOp->pluck('IdSucursalEntrega')->toArray();

                $mapaDias = PedidoClienteEnvioGratis::mapaDiasPorIdentificadorYSucursales(
                    $clienteId, $sucursalId, $op->IdIdentificador, $idsSucs
                );
                
                $mapaCobros = PedidoClienteCobroEnvio::mapaPorIdentificadorYSucursales(
                    $clienteId, $sucursalId, $op->IdIdentificador, $idsSucs
                );

                return [
                    'IdIdentificador' => $op->IdIdentificador,
                    'IdOperador'      => $op->IdOperador,
                    'Nombre'          => $op->Nombre ?? 'Sin nombre',
                    'CI_NIT'          => $op->CI_NIT ?? '',
                    'Sucursales'      => $sucsOp->map(function($s) use ($mapaDias, $mapaCobros) {
                        return [
                            'IdSucursalEntrega' => $s->IdSucursalEntrega,
                            'Nombre'            => $s->Nombre,
                            'Direccion'         => $s->Direccion,
                            'DiasGratis'        => $mapaDias[$s->IdSucursalEntrega] ?? [],
                            'PrecioCobro'       => $mapaCobros[$s->IdSucursalEntrega] ?? 0.0,
                        ];
                    })->values()
                ];
            });

            return response()->json(['success' => true, 'data' => $resultado]);

        } catch (\Exception $e) {
            Log::error('Error al obtener clientes envíos gratis: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    // ============================================================
    // GUARDAR DÍAS GRATIS + MONTO DE COBRO (BULK)
    // ============================================================
    public function guardar(Request $request)
    {
        $request->validate([
            'sucursales'                             => 'required|array',
            'sucursales.*.IdIdentificador'           => 'required|integer',
            'sucursales.*.IdSucursalEntrega'         => 'required|integer',
            'sucursales.*.DiasGratis'                => 'nullable|array',
            'sucursales.*.DiasGratis.*'              => 'integer|in:1,2,3,4,5,6,7',
            'sucursales.*.PrecioCobro'               => 'nullable|numeric|min:0',
        ]);

        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');
        $ahora      = Carbon::now('America/La_Paz');

        try {
            DB::connection('mysql_gestion_comercial_alimentos')->beginTransaction();

            foreach ($request->sucursales as $item) {
                $idIdent = (int) $item['IdIdentificador'];
                $idSucursalEntrega = (int) $item['IdSucursalEntrega'];

                // A) DÍAS GRATIS
                $diasNuevos = array_values(array_unique(array_map('intval', $item['DiasGratis'] ?? [])));
                $diasNuevos = array_values(array_filter($diasNuevos, fn ($d) => $d >= 1 && $d <= 7));

                $diasActuales = PedidoClienteEnvioGratis::where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->where('IdIdentificador', $idIdent)
                    ->where('IdSucursalEntrega', $idSucursalEntrega)
                    ->where('ActivoInactivo', 0)
                    ->pluck('DiaSemana')
                    ->map(fn ($d) => (int) $d)
                    ->toArray();

                $diasAEliminar = array_diff($diasActuales, $diasNuevos);
                if (!empty($diasAEliminar)) {
                    PedidoClienteEnvioGratis::where('IdCliente', $clienteId)
                        ->where('IdSucursal', $sucursalId)
                        ->where('IdIdentificador', $idIdent)
                        ->where('IdSucursalEntrega', $idSucursalEntrega)
                        ->whereIn('DiaSemana', $diasAEliminar)
                        ->delete();
                }

                $diasAInsertar = array_diff($diasNuevos, $diasActuales);
                if (!empty($diasAInsertar)) {
                    $inserts = [];
                    foreach ($diasAInsertar as $dia) {
                        $inserts[] = [
                            'IdCliente'           => $clienteId,
                            'IdSucursal'          => $sucursalId,
                            'IdIdentificador'     => $idIdent,
                            'IdSucursalEntrega'   => $idSucursalEntrega,
                            'DiaSemana'           => $dia,
                            'ActivoInactivo'      => 0,
                            'IdOperadorInserta'   => $operadorId,
                            'FechaInserta'        => $ahora,
                            'IdOperadorActualiza' => $operadorId,
                            'FechaActualiza'      => $ahora,
                        ];
                    }
                    PedidoClienteEnvioGratis::insert($inserts);
                }

                // B) MONTO DE COBRO
                $precioCobro = isset($item['PrecioCobro']) && $item['PrecioCobro'] !== null && $item['PrecioCobro'] !== ''
                    ? (float) $item['PrecioCobro']
                    : null;

                if ($precioCobro !== null) {
                    $configExistente = PedidoClienteCobroEnvio::where('IdCliente', $clienteId)
                        ->where('IdSucursal', $sucursalId)
                        ->where('IdIdentificador', $idIdent)
                        ->where('IdSucursalEntrega', $idSucursalEntrega)
                        ->where('ActivoInactivo', 0)
                        ->first();

                    if ($configExistente) {
                        if ((float) $configExistente->PrecioCobro !== $precioCobro) {
                            $configExistente->update([
                                'PrecioCobro'          => $precioCobro,
                                'IdOperadorActualiza'  => $operadorId,
                                'FechaActualiza'       => $ahora,
                            ]);
                        }
                    } else {
                        PedidoClienteCobroEnvio::create([
                            'IdCliente'           => $clienteId,
                            'IdSucursal'          => $sucursalId,
                            'IdIdentificador'     => $idIdent,
                            'IdSucursalEntrega'   => $idSucursalEntrega,
                            'PrecioCobro'         => $precioCobro,
                            'ActivoInactivo'      => 0,
                            'IdOperadorInserta'   => $operadorId,
                            'FechaInserta'        => $ahora,
                        ]);
                    }
                }
            }

            DB::connection('mysql_gestion_comercial_alimentos')->commit();

            return response()->json([
                'success' => true,
                'message' => "Configuración guardada correctamente"
            ]);

        } catch (\Exception $e) {
            DB::connection('mysql_gestion_comercial_alimentos')->rollBack();
            Log::error('Error al guardar días gratis / cobro: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }
}