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
    // ============================================================
    // VISTA: PEDIDOS SIN GUÍAS (En Transportadora o Recibido)
    // ============================================================
    public function pedidosSinGuias()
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

        $fechasAbiertas = $this->getFechasAbiertas();

        return Inertia::render('Operacion/ClientesMayoristas/Envios/SinGuias', [
            'transportadoras' => $transportadoras,
            'fechasAbiertas'  => $fechasAbiertas,
        ]);
    }

    // ============================================================
    // AJAX: PEDIDOS EN TRANSPORTADORA O RECIBIDO SIN GUÍAS
    // ============================================================
    public function getPedidosSinGuias(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $buscar = trim($request->get('q', ''));

        try {
            $query = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->whereIn(DB::raw('TRIM(EstadoPedido)'), ['En Transportadora', 'Recibido'])
                ->whereDoesntHave('envios')
                ->with(['cliente', 'sucursal']);

            if (strlen($buscar) >= 2) {
                $query->where('NumeroPedido', 'LIKE', "%{$buscar}%");
            }

            $pedidos = $query->orderByDesc('FechaPedido')->get();

            $resultado = $pedidos->map(function ($p) {
                $operador = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('todos_operador')
                    ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
                    ->where('todos_operador.IdOperador', $p->IdOperador)
                    ->first(['todos_identificador.Nombre']);

                $asignacion = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('operacion_pedidos_operadores_clientes as opc')
                    ->join('todos_operador_sucursaldb as osdb', 'osdb.IdSucursalDB', '=', 'opc.IdSucursalDB')
                    ->where('opc.IdOperador', $p->IdOperador)
                    ->where('opc.IdCliente', $p->IdCliente)
                    ->where('osdb.IdSucursal', $p->IdSucursal)
                    ->first(['opc.Ciudad', 'opc.Provincia']);

                return [
                    'IdPedidoCliente'   => $p->IdPedidoCliente,
                    'NumeroPedido'      => $p->NumeroPedido,
                    'EstadoPedido'      => trim($p->EstadoPedido),
                    'FechaPedido'       => $p->FechaPedido?->format('Y-m-d H:i'),
                    'FechaEntrega'      => $p->FechaEntrega?->format('Y-m-d'),
                    'TotalContenedores' => $p->TotalContenedores,
                    'OperadorNombre'    => $operador->Nombre ?? 'Sin operador',
                    'Ciudad'            => $asignacion ? (bool) $asignacion->Ciudad : false,
                    'Provincia'         => $asignacion ? (bool) $asignacion->Provincia : false,
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $resultado,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al obtener pedidos sin guías: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ============================================================
    // GUARDAR N GUÍAS A UN PEDIDO SIN GUÍAS
    // ============================================================
    public function agregarGuias(Request $request, $idPedido)
    {
        $request->validate([
            'guias'                     => 'required|array|min:1',
            'guias.*.id_transportadora' => 'required|integer|exists:pedidos_clientes_transportadoras,IdTransportadora',
            'guias.*.numero_guia'       => 'nullable|string|max:100',
            'guias.*.costo_envio'       => 'nullable|numeric|min:0',
            'guias.*.id_fecha_envio'    => 'required|integer|exists:todos_fecha,IdFecha',
            'guias.*.observacion'       => 'nullable|string|max:255',
        ]);

        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');
        $conexion   = DB::connection('mysql_gestion_comercial_alimentos');

        try {
            $conexion->beginTransaction();

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $idPedido)
                ->lockForUpdate()
                ->first();

            if (!$pedido) {
                $conexion->rollBack();
                return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            }

            $estado = trim($pedido->EstadoPedido);
            if (!in_array($estado, ['En Transportadora', 'Recibido'], true)) {
                $conexion->rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'El pedido debe estar En Transportadora o Recibido para agregar guías.'
                ], 422);
            }

            $tieneEnvios = Envio::where('IdPedidoCliente', $pedido->IdPedidoCliente)->exists();
            if ($tieneEnvios) {
                $conexion->rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Este pedido ya tiene guías registradas.'
                ], 422);
            }

            $guias = collect($request->input('guias', []))
                ->filter(fn ($g) => !empty($g['id_transportadora']))
                ->values();

            if ($guias->isEmpty()) {
                $conexion->rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Debes agregar al menos una guía con transportadora.'
                ], 422);
            }

            $totalCosto = 0;

            foreach ($guias as $guia) {
                $fechaValida = $conexion->table('todos_fecha')
                    ->where('IdFecha', $guia['id_fecha_envio'])
                    ->where('ActivoInactivo', 0)
                    ->where('CierreSucursal', 0)
                    ->where('CierrePermanente', 0)
                    ->exists();

                if (!$fechaValida) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'La fecha seleccionada no está abierta en el sistema.'
                    ], 422);
                }

                $costo = (float) ($guia['costo_envio'] ?? 0);
                $totalCosto += $costo;

                Envio::create([
                    'IdPedidoCliente'    => $pedido->IdPedidoCliente,
                    'IdTransportadora'   => $guia['id_transportadora'],
                    'NumeroGuia'         => $guia['numero_guia'] ?? null,
                    'CostoEnvio'         => $costo,
                    'FechaEnvio'         => now(),
                    'IdFechaEnvio'       => (int) $guia['id_fecha_envio'],
                    'IdOperadorDespacha' => $operadorId,
                    'Observaciones'      => $guia['observacion'] ?? null,
                    'ActivoInactivo'     => 1,
                    'FechaEntregaReal'   => $estado === 'Recibido' ? now() : null,
                ]);
            }

            if ($totalCosto > 0) {
                $billeteraCliente = \App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraOperador::where('IdOperador', $pedido->IdOperador)
                    ->where('IdCliente', $pedido->IdCliente)
                    ->where('IdSucursal', $pedido->IdSucursal)
                    ->where('ActivoInactivo', 0)
                    ->lockForUpdate()
                    ->first();

                if ($billeteraCliente && (float) $billeteraCliente->SaldoActual >= $totalCosto) {
                    $billeteraCliente->cobrarEnvio(
                        $totalCosto,
                        $pedido->IdPedidoCliente,
                        "Cobro Envío (regularización) - Pedido #{$pedido->NumeroPedido} - {$guias->count()} guía(s)",
                        $operadorId
                    );

                    \Illuminate\Support\Facades\Cache::forget(
                        "billetera_operador_{$billeteraCliente->IdOperador}_{$billeteraCliente->IdCliente}_{$billeteraCliente->IdSucursal}"
                    );

                    Log::info("✅ Costo de envío descontado (regularización)", [
                        'IdPedido' => $pedido->IdPedidoCliente,
                        'Total'    => $totalCosto,
                        'Guias'    => $guias->count(),
                    ]);
                } else {
                    Log::warning("Guías agregadas sin cobrar envío (falta de saldo/billetera)", [
                        'IdPedido' => $pedido->IdPedidoCliente,
                        'Total'    => $totalCosto,
                    ]);
                }
            }

            \App\Models\Operacion\Pedidos\ClientesMayoristas\HistorialPedido::create([
                'IdPedidoCliente' => $pedido->IdPedidoCliente,
                'EstadoAnterior'  => $estado,
                'EstadoNuevo'     => $estado,
                'IdOperador'      => $operadorId,
                'Observacion'     => "Guías agregadas (regularización): {$guias->count()} guía(s)",
                'FechaCambio'     => now(),
            ]);

            $conexion->commit();

            return response()->json([
                'success' => true,
                'message' => "Se agregaron {$guias->count()} guía(s) correctamente.",
            ]);

        } catch (\Exception $e) {
            $conexion->rollBack();
            Log::error('Error al agregar guías: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}