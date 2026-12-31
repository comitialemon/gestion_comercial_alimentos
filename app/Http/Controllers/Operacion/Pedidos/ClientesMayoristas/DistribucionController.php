<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\Transportadora;
use App\Models\Operacion\Pedidos\ClientesMayoristas\Envio;
use App\Models\Operacion\Pedidos\ClientesMayoristas\HistorialPedido;
use App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraOperador;
use App\Models\Gestion\Todos\Identificador;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class DistribucionController extends Controller
{
    // ============================================================
    // VISTA 1A: REPARTO CIUDAD
    // ============================================================
    public function indexRepartoCiudad()
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $pendientes = $this->pedidosConOperadorYZona('Pendiente', $clienteId, $sucursalId)
            ->filter(fn ($p) => $p->Ciudad === true || $p->SinZona === true)->values();

        $enTransito = $this->pedidosConOperadorYZonaMultiple(
            ['En Distribución', 'En Transportadora'],
            $clienteId, $sucursalId
        )->filter(fn ($p) => $p->Ciudad === true || $p->SinZona === true)->values();

        $finalizados = $this->pedidosConOperadorYZona('Recibido', $clienteId, $sucursalId)
            ->filter(fn ($p) => $p->Ciudad === true || $p->SinZona === true)->values();

        return Inertia::render('Operacion/ClientesMayoristas/Distribucion/RepartoCiudad', [
            'pedidosPendientes'  => $pendientes,
            'pedidosEnTransito'  => $enTransito,
            'pedidosFinalizados' => $finalizados,
        ]);
    }

    // ============================================================
    // VISTA 1B: REPARTO PROVINCIA
    // ============================================================
    public function indexRepartoProvincia()
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $pendientes = $this->pedidosConOperadorYZona('Pendiente', $clienteId, $sucursalId)
            ->filter(fn ($p) => $p->Provincia === true)->values();

        $enTransito = $this->pedidosConOperadorYZonaMultiple(
            ['En Distribución', 'En Transportadora'],
            $clienteId, $sucursalId
        )->filter(fn ($p) => $p->Provincia === true)->values();

        $finalizados = $this->pedidosConOperadorYZona('Recibido', $clienteId, $sucursalId)
            ->filter(fn ($p) => $p->Provincia === true)->values();

        return Inertia::render('Operacion/ClientesMayoristas/Distribucion/RepartoProvincia', [
            'pedidosPendientes'  => $pendientes,
            'pedidosEnTransito'  => $enTransito,
            'pedidosFinalizados' => $finalizados,
        ]);
    }

    // ============================================================
    // VISTA 2: DESPACHO
    // ============================================================
    public function indexDespacho()
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $pedidosEnDistribucion = $this->pedidosConOperadorYZona('En Distribución', $clienteId, $sucursalId);

        $pedidosTransportadoraRaw = PedidoCliente::where('pedidos_clientes.IdCliente', $clienteId)
            ->where('pedidos_clientes.IdSucursal', $sucursalId)
            ->whereRaw('TRIM(EstadoPedido) = ?', ['En Transportadora'])
            ->with(['cliente', 'sucursal', 'envios.transportadora.identificador', 'envios.fechaEnvio'])
            ->orderBy('pedidos_clientes.FechaPedido', 'desc')
            ->get();

        $pedidosEnTransportadora = $pedidosTransportadoraRaw->map(function ($pedido) use ($clienteId) {
            return $this->decorarPedido($pedido, $clienteId);
        });

        $pedidosRecibidosRaw = PedidoCliente::where('pedidos_clientes.IdCliente', $clienteId)
            ->where('pedidos_clientes.IdSucursal', $sucursalId)
            ->whereRaw('TRIM(EstadoPedido) = ?', ['Recibido'])
            ->with(['cliente', 'sucursal', 'envios.transportadora.identificador', 'envios.fechaEnvio'])
            ->orderBy('pedidos_clientes.FechaActualiza', 'desc')
            ->limit(100)
            ->get();

        $pedidosRecibidos = $pedidosRecibidosRaw->map(function ($pedido) use ($clienteId) {
            return $this->decorarPedido($pedido, $clienteId);
        });

        $transportadoras = Transportadora::with('identificador')
            ->where('ActivoInactivo', 1)
            ->get();

        // ✅ Fechas abiertas con query directo (patrón EgresoController)
        $fechasAbiertas = $this->getFechasAbiertas();

        return Inertia::render('Operacion/ClientesMayoristas/Distribucion/Despacho', [
            'pedidosEnDistribucion'   => $pedidosEnDistribucion,
            'pedidosEnTransportadora' => $pedidosEnTransportadora,
            'pedidosRecibidos'        => $pedidosRecibidos,
            'transportadoras'         => $transportadoras,
            'fechasAbiertas'          => $fechasAbiertas,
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
    // HELPER COMPARTIDO
    // ============================================================
    private function pedidosConOperadorYZonaMultiple(array $estados, $clienteId, $sucursalId)
    {
        $pedidos = PedidoCliente::where('pedidos_clientes.IdCliente', $clienteId)
            ->where('pedidos_clientes.IdSucursal', $sucursalId)
            ->whereIn('EstadoPedido', $estados)
            ->with(['cliente', 'sucursal', 'envios.transportadora.identificador', 'envios.fechaEnvio'])
            ->orderBy('pedidos_clientes.FechaPedido', 'desc')
            ->get();

        return $pedidos->map(function ($pedido) use ($clienteId) {
            return $this->decorarPedido($pedido, $clienteId);
        });
    }

    private function pedidosConOperadorYZona(string $estado, $clienteId, $sucursalId)
    {
        $pedidos = PedidoCliente::where('pedidos_clientes.IdCliente', $clienteId)
            ->where('pedidos_clientes.IdSucursal', $sucursalId)
            ->where('EstadoPedido', $estado)
            ->with(['cliente', 'sucursal'])
            ->orderBy('pedidos_clientes.FechaPedido', 'asc')
            ->get();

        return $pedidos->map(function ($pedido) use ($clienteId) {
            return $this->decorarPedido($pedido, $clienteId);
        });
    }

    private function decorarPedido($pedido, $clienteId)
    {
        $operador = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador')
            ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
            ->where('todos_operador.IdOperador', $pedido->IdOperador)
            ->first(['todos_identificador.Nombre']);

        $pedido->OperadorNombre = $operador->Nombre ?? 'Sin operador';

        $asignacion = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('operacion_pedidos_operadores_clientes as opc')
            ->join('todos_operador_sucursaldb as osdb', 'osdb.IdSucursalDB', '=', 'opc.IdSucursalDB')
            ->where('opc.IdOperador', $pedido->IdOperador)
            ->where('opc.IdCliente', $clienteId)
            ->where('osdb.IdSucursal', $pedido->IdSucursal)
            ->first(['opc.Ciudad', 'opc.Provincia']);

        $pedido->Ciudad    = $asignacion ? (bool) $asignacion->Ciudad : false;
        $pedido->Provincia = $asignacion ? (bool) $asignacion->Provincia : false;
        $pedido->SinZona   = !$asignacion || (!$pedido->Ciudad && !$pedido->Provincia);

        if ($pedido->SinZona) {
            Log::warning('Pedido sin asignación de zona', [
                'IdPedidoCliente' => $pedido->IdPedidoCliente,
                'IdOperador'      => $pedido->IdOperador,
                'IdCliente'       => $clienteId,
                'IdSucursal'      => $pedido->IdSucursal,
            ]);
        }

        return $pedido;
    }

    // ============================================================
    // CAMBIAR ESTADO
    // ============================================================
    public function cambiarEstado(Request $request, $id)
    {
        $request->validate([
            'modo'                      => 'nullable|in:reparto,despacho',
            'nuevo_estado'              => 'required|in:En Distribución,En Transportadora,Recibido',
            'observacion'               => 'nullable|string|max:255',
            'guias'                     => 'nullable|array|min:1',
            'guias.*.id_transportadora' => 'required|integer|exists:pedidos_clientes_transportadoras,IdTransportadora',
            'guias.*.numero_guia'       => 'nullable|string|max:100',
            'guias.*.costo_envio'       => 'nullable|numeric|min:0',
            'guias.*.id_fecha_envio'    => 'required|integer|exists:todos_fecha,IdFecha',
            'guias.*.observacion'       => 'nullable|string|max:255',
        ]);

        $modo        = $request->input('modo', 'despacho');
        $nuevoEstado = $request->input('nuevo_estado');

        $permitidas = match ($modo) {
            'reparto'  => ['En Distribución'],
            'despacho' => ['En Transportadora', 'Recibido'],
            default    => [],
        };

        if (!in_array($nuevoEstado, $permitidas, true)) {
            return response()->json([
                'success' => false,
                'message' => "Transición '{$nuevoEstado}' no permitida en el módulo '{$modo}'.",
            ], 422);
        }

        $operadorId = session('operador_id');
        $clienteId  = session('cliente_id');
        $conexion   = DB::connection('mysql_gestion_comercial_alimentos');

        try {
            $conexion->beginTransaction();

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->lockForUpdate()
                ->first();

            if (!$pedido) {
                $conexion->rollBack();
                return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            }

            $guias = collect($request->input('guias', []))
                ->filter(fn ($g) => !empty($g['id_transportadora']))
                ->values();

            // Validar guías obligatorias para provincia
            if ($nuevoEstado === 'En Transportadora') {
                $asignacion = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('operacion_pedidos_operadores_clientes as opc')
                    ->join('todos_operador_sucursaldb as osdb', 'osdb.IdSucursalDB', '=', 'opc.IdSucursalDB')
                    ->where('opc.IdOperador', $pedido->IdOperador)
                    ->where('opc.IdCliente', $clienteId)
                    ->where('osdb.IdSucursal', $pedido->IdSucursal)
                    ->first(['opc.Ciudad', 'opc.Provincia']);

                $esProvincia = $asignacion ? (bool) $asignacion->Provincia : false;

                if ($esProvincia && $guias->isEmpty()) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'No se puede enviar a transportadora sin guías. Debes agregar al menos una guía con transportadora.'
                    ], 422);
                }
            }

            $estadoAnterior = $pedido->EstadoPedido;

            $pedido->update([
                'EstadoPedido'        => $nuevoEstado,
                'IdOperadorActualiza' => $operadorId,
                'FechaActualiza'      => now(),
            ]);

            // Crear guías y cobrar envío
            if ($nuevoEstado === 'En Transportadora' && $guias->isNotEmpty()) {
                foreach ($guias as $guia) {
                    if (!$this->fechaEsAbierta((int) $guia['id_fecha_envio'], $clienteId, $pedido->IdSucursal)) {
                        $conexion->rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'La fecha seleccionada no está abierta en el sistema.'
                        ], 422);
                    }

                    Envio::create([
                        'IdPedidoCliente'    => $pedido->IdPedidoCliente,
                        'IdTransportadora'   => $guia['id_transportadora'],
                        'NumeroGuia'         => $guia['numero_guia'] ?? null,
                        'CostoEnvio'         => (float) ($guia['costo_envio'] ?? 0),
                        'FechaEnvio'         => now(),
                        'IdFechaEnvio'       => (int) $guia['id_fecha_envio'],
                        'IdOperadorDespacha' => $operadorId,
                        'Observaciones'      => $guia['observacion'] ?? null,
                        'ActivoInactivo'     => 1,
                    ]);
                }

                $totalCosto = $guias->sum(fn ($g) => (float) ($g['costo_envio'] ?? 0));

                if ($totalCosto > 0) {
                    $billeteraCliente = BilleteraOperador::where('IdOperador', $pedido->IdOperador)
                        ->where('IdCliente', $pedido->IdCliente)
                        ->where('IdSucursal', $pedido->IdSucursal)
                        ->where('ActivoInactivo', 0)
                        ->lockForUpdate()
                        ->first();

                    if (!$billeteraCliente) {
                        $conexion->rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'El operador no tiene billetera activa en esta sucursal. No se puede despachar.'
                        ], 422);
                    }

                    $saldoActual = (float) $billeteraCliente->SaldoActual;
                    $deudaActual = (float) $billeteraCliente->DeudaPendiente;
                    $limiteDeuda = (float) $billeteraCliente->LimiteDeuda;

                    $aCobrarDelSaldo = min($saldoActual, $totalCosto);
                    $faltante        = $totalCosto - $aCobrarDelSaldo;

                    // Validar límite de deuda (si está configurado)
                    if ($faltante > 0 && $limiteDeuda > 0 && ($deudaActual + $faltante) > $limiteDeuda) {
                        $conexion->rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => sprintf(
                                'Límite de deuda superado. Deuda actual: Bs. %s / Límite: Bs. %s / Faltante: Bs. %s',
                                number_format($deudaActual, 2),
                                number_format($limiteDeuda, 2),
                                number_format($faltante, 2)
                            ),
                        ], 422);
                    }

                    // 1. Cobrar lo que alcance del saldo
                    if ($aCobrarDelSaldo > 0) {
                        $billeteraCliente->cobrarEnvio(
                            $aCobrarDelSaldo,
                            $pedido->IdPedidoCliente,
                            "Cobro Envío - Pedido #{$pedido->NumeroPedido} - {$guias->count()} guía(s)",
                            $operadorId
                        );
                    }

                    // 2. Registrar deuda por el faltante
                    if ($faltante > 0) {
                        $billeteraCliente->registrarDeudaEnvio(
                            $faltante,
                            $pedido->IdPedidoCliente,
                            "Cobro envío pendiente - Pedido #{$pedido->NumeroPedido} - {$guias->count()} guía(s)",
                            $operadorId
                        );

                        Log::info("Deuda registrada por envío", [
                            'IdPedido'    => $pedido->IdPedidoCliente,
                            'Faltante'    => $faltante,
                            'IdBilletera' => $billeteraCliente->IdBilletera,
                        ]);
                    }

                    Cache::forget(
                        "billetera_operador_{$billeteraCliente->IdOperador}_{$billeteraCliente->IdCliente}_{$billeteraCliente->IdSucursal}"
                    );
                }
            }

            if ($nuevoEstado === 'Recibido') {
                Envio::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                    ->whereNull('FechaEntregaReal')
                    ->update([
                        'FechaEntregaReal' => now(),
                        'ActivoInactivo'   => 1,
                        'IdOperadorEdita'  => $operadorId,
                        'FechaEdita'       => now(),
                    ]);
            }

            HistorialPedido::create([
                'IdPedidoCliente' => $pedido->IdPedidoCliente,
                'EstadoAnterior'  => $estadoAnterior,
                'EstadoNuevo'     => $nuevoEstado,
                'IdOperador'      => $operadorId,
                'Observacion'     => $request->input('observacion'),
                'FechaCambio'     => now(),
            ]);

            $conexion->commit();

            return response()->json([
                'success' => true,
                'message' => "Estado actualizado a '{$nuevoEstado}' correctamente.",
            ]);

        } catch (\Exception $e) {
            $conexion->rollBack();
            Log::error('Error en distribucion: ' . $e->getMessage());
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
    // HISTORIAL
    // ============================================================
    public function getHistorial($id)
    {
        try {
            $clienteId = session('cliente_id');
            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->with(['envios.transportadora.identificador', 'envios.fechaEnvio'])
                ->first();

            if (!$pedido) {
                return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            }

            $historial = HistorialPedido::where('IdPedidoCliente', $id)
                ->orderBy('FechaCambio', 'asc')
                ->get();

            return response()->json([
                'success'       => true,
                'estado_actual' => $pedido->EstadoPedido,
                'historial'     => $historial,
                'envios'        => $pedido->envios,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ============================================================
    // BUSCAR IDENTIFICADORES
    // ============================================================
    public function buscarIdentificadores(Request $request)
    {
        $q = trim($request->input('q', ''));

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        try {
            $identificadores = Identificador::where('Nombre', 'like', "%{$q}%")
                ->orWhere('CI_NIT', 'like', "%{$q}%")
                ->orderBy('Nombre')
                ->limit(15)
                ->get(['IdIdentificador', 'Nombre', 'CI_NIT']);

            $idsYaTransportadora = Transportadora::whereIn(
                'IdIdentificador',
                $identificadores->pluck('IdIdentificador')
            )->pluck('IdIdentificador')->toArray();

            return response()->json(
                $identificadores->map(fn ($i) => [
                    'IdIdentificador'   => $i->IdIdentificador,
                    'Nombre'            => $i->Nombre,
                    'CI_NIT'            => $i->CI_NIT,
                    'YaEsTransportadora'=> in_array($i->IdIdentificador, $idsYaTransportadora),
                ])
            );
        } catch (\Exception $e) {
            Log::error('Error buscando identificadores: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ============================================================
    // GUARDAR TRANSPORTADORA
    // ============================================================
    public function guardarTransportadora(Request $request)
    {
        $request->validate([
            'IdIdentificador' => 'nullable|integer',
            'Nombre'          => 'required_without:IdIdentificador|string|max:100',
            'CI_NIT'          => 'nullable|numeric',
        ]);

        $operadorId = session('operador_id');
        $conexion   = DB::connection('mysql_gestion_comercial_alimentos');

        try {
            $conexion->beginTransaction();

            if ($request->filled('IdIdentificador')) {
                $identificador = Identificador::find($request->IdIdentificador);

                if (!$identificador) {
                    $conexion->rollBack();
                    return response()->json(['success' => false, 'message' => 'Identificador no encontrado.'], 404);
                }

                $yaExiste = Transportadora::where('IdIdentificador', $identificador->IdIdentificador)->exists();
                if ($yaExiste) {
                    $conexion->rollBack();
                    return response()->json(['success' => false, 'message' => 'Ese identificador ya está registrado como transportadora.'], 422);
                }
            } else {
                $identificador = null;
                if ($request->filled('CI_NIT')) {
                    $identificador = Identificador::where('CI_NIT', $request->CI_NIT)->first();
                }

                if (!$identificador) {
                    $ciNit = $request->filled('CI_NIT') ? (int) $request->CI_NIT : mt_rand(1000000, 9999999);
                    $identificador = Identificador::create([
                        'Nombre'            => $request->Nombre,
                        'CI_NIT'            => $ciNit,
                        'IdOperadorIngreso' => (int) ($operadorId ?? 1),
                        'FechaIngreso'      => now(),
                        'IdOperadorEdita'   => (int) ($operadorId ?? 1),
                        'FechaEdita'        => now(),
                    ]);
                }
            }

            $trans = Transportadora::create([
                'IdIdentificador' => $identificador->IdIdentificador,
                'ActivoInactivo'  => 1,
            ]);

            $conexion->commit();
            $trans->load('identificador');

            return response()->json([
                'success'        => true,
                'message'        => 'Transportadora creada correctamente.',
                'transportadora' => $trans,
            ]);
        } catch (\Exception $e) {
            $conexion->rollBack();
            Log::error('Error creando transportadora: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
    
}