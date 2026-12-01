<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\Envio;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\Transportadora;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EnvioController extends Controller
{
    // ============================================================
    // VISTA: LISTADO DE ENVÍOS AGRUPADOS POR CLIENTE
    // ============================================================
    public function index(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$clienteId) {
            return redirect()->route('contexto.index')
                ->with('error', 'Debes seleccionar una empresa primero');
        }

        $transportadoras = Transportadora::with('identificador')
            ->where('ActivoInactivo', 1)
            ->get();

        // ✅ Fechas abiertas con query directo (patrón EgresoController)
        $fechasAbiertas = $this->getFechasAbiertas();

        return Inertia::render('Operacion/ClientesMayoristas/Envios/Index', [
            'transportadoras' => $transportadoras,
            'fechasAbiertas'  => $fechasAbiertas,
        ]);
    }

    // ============================================================
    // HELPER: fechas abiertas (globales + auxiliares por sucursal)
    // Patrón EgresoController::getFechasDisponibles()
    // ============================================================
    private function getFechasAbiertas()
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        // 1. Fechas globales abiertas
        $fechasGlobales = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_fecha')
            ->where('ActivoInactivo', 0)
            ->where('CierreSucursal', 0)
            ->where('CierrePermanente', 0)
            ->select('IdFecha', 'Fecha')
            ->orderBy('IdFecha', 'desc')
            ->get();

        // 2. Fechas auxiliares abiertas por sucursal
        $fechasAuxiliares = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_fecha_auxiliar_sucursal as fas')
            ->join('todos_fecha as f', 'fas.IdFecha', '=', 'f.IdFecha')
            ->where('fas.IdCliente', $clienteId)
            ->where('fas.IdSucursal', $sucursalId)
            ->select('f.IdFecha', 'f.Fecha')
            ->orderBy('f.IdFecha', 'desc')
            ->get();

        // 3. Merge + unique + orden + limit
        return $fechasGlobales
            ->merge($fechasAuxiliares)
            ->unique('IdFecha')
            ->sortByDesc('IdFecha')
            ->take(60)
            ->map(fn ($f) => [
                'IdFecha' => (int) $f->IdFecha,
                'Fecha'   => $f->Fecha,
            ])
            ->values();
    }

    // ============================================================
    // AJAX: LISTADO AGRUPADO POR CLIENTE
    // ============================================================
    public function getEnvios(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $buscar = trim($request->get('q', ''));
        $estado = $request->get('estado', 'todos');

        try {
            $query = Envio::query()
                ->join('pedidos_clientes as p', 'p.IdPedidoCliente', '=', 'pedidos_clientes_envios.IdPedidoCliente')
                ->where('p.IdCliente', $clienteId)
                ->where('p.IdSucursal', $sucursalId)
                ->with([
                    'transportadora.identificador',
                    'fechaEnvio',
                    'pedido.operador.identificador',
                ])
                ->select('pedidos_clientes_envios.*');

            if ($estado === 'abiertos') {
                $query->where('pedidos_clientes_envios.ActivoInactivo', 0);
            } elseif ($estado === 'cerrados') {
                $query->where('pedidos_clientes_envios.ActivoInactivo', 1);
            }

            if (strlen($buscar) >= 2) {
                $query->where(function ($q) use ($buscar) {
                    $q->where('pedidos_clientes_envios.NumeroGuia', 'LIKE', "%{$buscar}%")
                      ->orWhere('p.NumeroPedido', 'LIKE', "%{$buscar}%");
                });
            }

            $envios = $query->orderBy('pedidos_clientes_envios.FechaEnvio', 'desc')
                ->limit(500)
                ->get();

            $agrupado = $envios->groupBy(function ($e) {
                return $e->pedido->operador->IdIdentificador ?? 0;
            })->map(function ($items, $idIdentificador) {
                $primero = $items->first();
                $operador = $primero->pedido->operador ?? null;
                $identificador = $operador->identificador ?? null;

                return [
                    'IdIdentificador' => $idIdentificador,
                    'ClienteNombre'   => $identificador->Nombre ?? 'Sin nombre',
                    'ClienteCI_NIT'   => $identificador->CI_NIT ?? '',
                    'TotalEnvios'     => $items->count(),
                    'TotalAbiertos'   => $items->where('ActivoInactivo', 0)->count(),
                    'TotalCerrados'   => $items->where('ActivoInactivo', 1)->count(),
                    'Envios'          => $items->values()->map(function ($e) {
                        return [
                            'IdEnvio'          => $e->IdEnvio,
                            'IdPedidoCliente'  => $e->IdPedidoCliente,
                            'NumeroPedido'     => $e->pedido->NumeroPedido ?? '-',
                            'NumeroGuia'       => $e->NumeroGuia,
                            'CostoEnvio'       => (float) $e->CostoEnvio,
                            'FechaEnvio'       => $e->FechaEnvio?->format('Y-m-d H:i'),
                            'IdFechaEnvio'     => $e->IdFechaEnvio,
                            'FechaEnvioReal'   => $e->fechaEnvio?->Fecha ?? null,
                            'FechaEntregaReal' => $e->FechaEntregaReal?->format('Y-m-d H:i'),
                            'Observaciones'    => $e->Observaciones,
                            'ActivoInactivo'   => (int) $e->ActivoInactivo,
                            'EsEditable'       => (int) $e->ActivoInactivo === 0,
                            'Transportadora'   => [
                                'IdTransportadora' => $e->transportadora->IdTransportadora ?? null,
                                'Nombre'           => $e->transportadora->identificador->Nombre ?? 'Sin transportadora',
                                'CI_NIT'           => $e->transportadora->identificador->CI_NIT ?? '',
                            ],
                        ];
                    }),
                ];
            })->values();

            return response()->json([
                'success' => true,
                'data'    => $agrupado,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al obtener envíos: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ============================================================
    // ABRIR EDICIÓN
    // ============================================================
    public function abrir($id)
    {
        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');

        try {
            $envio = $this->buscarEnvioDelCliente($id, $clienteId);

            if (!$envio) {
                return response()->json(['success' => false, 'message' => 'Envío no encontrado.'], 404);
            }

            if ($envio->ActivoInactivo == 0) {
                return response()->json(['success' => false, 'message' => 'El envío ya está abierto para edición.'], 422);
            }

            $envio->update([
                'ActivoInactivo'  => 0,
                'IdOperadorEdita' => $operadorId,
                'FechaEdita'      => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Envío abierto para edición.',
            ]);

        } catch (\Exception $e) {
            Log::error('Error al abrir envío: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ============================================================
    // CERRAR EDICIÓN
    // ============================================================
    public function cerrar($id)
    {
        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');

        try {
            $envio = $this->buscarEnvioDelCliente($id, $clienteId);

            if (!$envio) {
                return response()->json(['success' => false, 'message' => 'Envío no encontrado.'], 404);
            }

            $envio->update([
                'ActivoInactivo'  => 1,
                'IdOperadorEdita' => $operadorId,
                'FechaEdita'      => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Envío cerrado correctamente.',
            ]);

        } catch (\Exception $e) {
            Log::error('Error al cerrar envío: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ============================================================
    // ACTUALIZAR ENVÍO (solo fecha real de envío)
    // ============================================================
    public function actualizar(Request $request, $id)
    {
        // ✅ Solo se valida la fecha. El resto se toma del envío existente.
        $request->validate([
            'id_fecha_envio' => 'required|integer|exists:todos_fecha,IdFecha',
        ]);

        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');
        $conexion   = DB::connection('mysql_gestion_comercial_alimentos');

        try {
            $envio = $this->buscarEnvioDelCliente($id, $clienteId);

            if (!$envio) {
                return response()->json(['success' => false, 'message' => 'Envío no encontrado.'], 404);
            }

            if ($envio->ActivoInactivo == 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'El envío está cerrado. Ábrelo primero para editar.',
                ], 422);
            }

            // ✅ Sucursal del pedido (para validar fechas auxiliares)
            $sucursalId = $envio->pedido->IdSucursal ?? session('cliente_sucursal_id');

            // ✅ Validar fecha abierta (global o auxiliar)
            if (!$this->fechaEsAbierta((int) $request->id_fecha_envio, $clienteId, (int) $sucursalId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'La fecha seleccionada no está abierta.'
                ], 422);
            }

            $conexion->beginTransaction();

            // ✅ Solo se actualiza la fecha y auditoría
            $envio->update([
                'IdFechaEnvio'    => (int) $request->id_fecha_envio,
                'IdOperadorEdita' => $operadorId,
                'FechaEdita'      => now(),
            ]);

            $conexion->commit();

            return response()->json([
                'success' => true,
                'message' => 'Fecha de envío actualizada correctamente.',
            ]);

        } catch (\Exception $e) {
            $conexion->rollBack();
            Log::error('Error al actualizar envío: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ============================================================
    // HELPER: ¿La fecha está abierta (global o auxiliar por sucursal)?
    // ============================================================
    private function fechaEsAbierta(int $idFecha, int $clienteId, int $sucursalId): bool
    {
        // 1. Global
        $esGlobal = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_fecha')
            ->where('IdFecha', $idFecha)
            ->where('ActivoInactivo', 0)
            ->where('CierreSucursal', 0)
            ->where('CierrePermanente', 0)
            ->exists();

        if ($esGlobal) return true;

        // 2. Auxiliar por sucursal
        return DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_fecha_auxiliar_sucursal')
            ->where('IdFecha', $idFecha)
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->exists();
    }

    // ============================================================
    // HELPER
    // ============================================================
    private function buscarEnvioDelCliente($idEnvio, $clienteId)
    {
        return Envio::where('IdEnvio', $idEnvio)
            ->whereHas('pedido', function ($q) use ($clienteId) {
                $q->where('IdCliente', $clienteId);
            })
            ->first();
    }
}