<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteEnvioGratis;
use App\Models\Operacion\Pedidos\ClientesMayoristas\GrupoCliente;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteCobroEnvio;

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

        // Grupos disponibles para el filtro
        $grupos = GrupoCliente::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('ActivoInactivo', 1)
            ->orderBy('Nombre')
            ->get(['IdGrupoCliente', 'Nombre']);

        return Inertia::render('Operacion/ClientesMayoristas/EnviosGratis/Index', [
            'grupos'       => $grupos,
            'grupoFiltro'  => $request->query('grupo'), // deep link ?grupo=ID
            'diasSemana'   => PedidoClienteEnvioGratis::dias(),
        ]);
    }

    // ============================================================
    // LISTADO DE CLIENTES CON SUS DÍAS GRATIS (AJAX) — SOLO CIUDAD
    // ============================================================
    public function getClientes(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $buscar    = trim($request->get('q', ''));
        $grupoId   = $request->get('grupo');

        try {
            // 1. Clientes (operadores PedidoClientes) SOLO CIUDAD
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

            $clientes = $query
                ->select('i.IdIdentificador', 'i.Nombre', 'i.CI_NIT')
                ->orderBy('i.Nombre')
                ->distinct()
                ->limit(200)
                ->get();

            if ($clientes->isEmpty()) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $idsIdentificadores = $clientes->pluck('IdIdentificador')->toArray();

            // 2. Días gratis guardados
            $diasGuardados = PedidoClienteEnvioGratis::where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->whereIn('IdIdentificador', $idsIdentificadores)
                ->where('ActivoInactivo', 0)
                ->get()
                ->groupBy('IdIdentificador')
                ->map(fn ($items) => $items->pluck('DiaSemana')->map(fn ($d) => (int) $d)->values()->toArray());

            // 3. ✅ NUEVO: Montos de cobro guardados
            $montosGuardados = PedidoClienteCobroEnvio::mapaPorIdentificadores(
                $clienteId,
                $sucursalId,
                $idsIdentificadores
            );

            // 4. Armar resultado
            $resultado = $clientes->map(function ($c) use ($diasGuardados, $montosGuardados) {
                return [
                    'IdIdentificador' => $c->IdIdentificador,
                    'Nombre'          => $c->Nombre ?? 'Sin nombre',
                    'CI_NIT'          => $c->CI_NIT ?? '',
                    'DiasGratis'      => $diasGuardados[$c->IdIdentificador] ?? [],
                    'PrecioCobro'     => $montosGuardados[$c->IdIdentificador] ?? 0.0, // ✅ NUEVO
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $resultado,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al obtener clientes envíos gratis: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }
        // ============================================================
    // GUARDAR DÍAS GRATIS + MONTO DE COBRO (BULK) — UPSERT POR DIFF
    // ============================================================
    public function guardar(Request $request)
    {
        $request->validate([
            'clientes'                    => 'required|array',
            'clientes.*.IdIdentificador'  => 'required|integer|exists:todos_identificador,IdIdentificador',
            'clientes.*.DiasGratis'       => 'nullable|array',
            'clientes.*.DiasGratis.*'     => 'integer|in:1,2,3,4,5,6,7',
            'clientes.*.PrecioCobro'      => 'nullable|numeric|min:0',
        ]);

        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');
        $ahora      = Carbon::now('America/La_Paz');

        try {
            DB::connection('mysql_gestion_comercial_alimentos')->beginTransaction();

            $totalInsertadosDias     = 0;
            $totalEliminadosDias     = 0;
            $totalCobrosInsertados   = 0;
            $totalCobrosActualizados = 0;

            foreach ($request->clientes as $item) {
                $idIdent = (int) $item['IdIdentificador'];

                // ============================================================
                // A) DÍAS GRATIS (upsert por diff: solo cambios)
                // ============================================================
                $diasNuevos = array_values(array_unique(array_map('intval', $item['DiasGratis'] ?? [])));
                $diasNuevos = array_values(array_filter($diasNuevos, fn ($d) => $d >= 1 && $d <= 7));

                // Días actuales en BD
                $diasActuales = PedidoClienteEnvioGratis::where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->where('IdIdentificador', $idIdent)
                    ->where('ActivoInactivo', 0)
                    ->pluck('DiaSemana')
                    ->map(fn ($d) => (int) $d)
                    ->toArray();

                // Días a eliminar (están en BD pero no en nuevos)
                $diasAEliminar = array_diff($diasActuales, $diasNuevos);
                if (!empty($diasAEliminar)) {
                    $deleted = PedidoClienteEnvioGratis::where('IdCliente', $clienteId)
                        ->where('IdSucursal', $sucursalId)
                        ->where('IdIdentificador', $idIdent)
                        ->whereIn('DiaSemana', $diasAEliminar)
                        ->delete();
                    $totalEliminadosDias += $deleted;
                }

                // Días a insertar (están en nuevos pero no en BD)
                $diasAInsertar = array_diff($diasNuevos, $diasActuales);
                if (!empty($diasAInsertar)) {
                    $inserts = [];
                    foreach ($diasAInsertar as $dia) {
                        $inserts[] = [
                            'IdCliente'           => $clienteId,
                            'IdSucursal'          => $sucursalId,
                            'IdIdentificador'     => $idIdent,
                            'DiaSemana'           => $dia,
                            'ActivoInactivo'      => 0,
                            'IdOperadorInserta'   => $operadorId,
                            'FechaInserta'        => $ahora,
                            'IdOperadorActualiza' => $operadorId,
                            'FechaActualiza'      => $ahora,
                        ];
                    }
                    PedidoClienteEnvioGratis::insert($inserts);
                    $totalInsertadosDias += count($inserts);
                }

                // ============================================================
                // B) MONTO DE COBRO (upsert: actualiza o crea)
                // ============================================================
                $precioCobro = isset($item['PrecioCobro']) && $item['PrecioCobro'] !== null && $item['PrecioCobro'] !== ''
                    ? (float) $item['PrecioCobro']
                    : null;

                if ($precioCobro !== null) {
                    $configExistente = PedidoClienteCobroEnvio::where('IdCliente', $clienteId)
                        ->where('IdSucursal', $sucursalId)
                        ->where('IdIdentificador', $idIdent)
                        ->where('ActivoInactivo', 0)
                        ->first();

                    if ($configExistente) {
                        // Solo actualizar si el monto cambió (evita updates innecesarios)
                        if ((float) $configExistente->PrecioCobro !== $precioCobro) {
                            $configExistente->update([
                                'PrecioCobro'          => $precioCobro,
                                'IdOperadorActualiza'  => $operadorId,
                                'FechaActualiza'       => $ahora,
                            ]);
                            $totalCobrosActualizados++;
                        }
                    } else {
                        PedidoClienteCobroEnvio::create([
                            'IdCliente'           => $clienteId,
                            'IdSucursal'          => $sucursalId,
                            'IdIdentificador'     => $idIdent,
                            'PrecioCobro'         => $precioCobro,
                            'ActivoInactivo'      => 0,
                            'IdOperadorInserta'   => $operadorId,
                            'FechaInserta'        => $ahora,
                        ]);
                        $totalCobrosInsertados++;
                    }
                }
            }

            DB::connection('mysql_gestion_comercial_alimentos')->commit();

            return response()->json([
                'success' => true,
                'message' => "Configuración actualizada (días: +{$totalInsertadosDias}/-{$totalEliminadosDias}, cobros: +{$totalCobrosInsertados}/~{$totalCobrosActualizados})",
                'resumen' => [
                    'dias_insertados'     => $totalInsertadosDias,
                    'dias_eliminados'     => $totalEliminadosDias,
                    'cobros_insertados'   => $totalCobrosInsertados,
                    'cobros_actualizados' => $totalCobrosActualizados,
                ],
            ]);

        } catch (\Exception $e) {
            DB::connection('mysql_gestion_comercial_alimentos')->rollBack();
            Log::error('Error al guardar días gratis / cobro envío: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }
}