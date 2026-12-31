<?php

namespace App\Http\Controllers\Gestion\Banco;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Banco\BancoCredencial;
use App\Models\Gestion\Banco\BancoPagoQR;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClientePago;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraRecargaQR;
use Illuminate\Support\Facades\Cache;

class BancoGanaderoWebhookController extends Controller
{
    protected $numeroPedidoService;

    public function __construct(\App\Services\Pedidos\NumeroPedidoService $numeroPedidoService)
    {
        $this->numeroPedidoService = $numeroPedidoService;
    }

    public function login(Request $request)
    {
        Log::info('🔐 Webhook Login - BANCO GANADERO', [
            'ip' => $request->ip(),
            'userName' => $request->input('userName'),
            'has_password' => !empty($request->input('password')),
        ]);

        $request->validate([
            'userName' => 'required|string',
            'password' => 'required|string',
        ]);

        $credencial = BancoCredencial::where('WebhookUser', $request->userName)
            ->where('CodigoBanco', 'BGAN')
            ->where('ActivoInactivo', 1)
            ->first();

        if (!$credencial) {
            Log::warning('❌ Webhook Login - Usuario no encontrado', [
                'userName' => $request->userName,
            ]);
            return response()->json([
                'result' => 'COD001',
                'message' => 'Credenciales inválidas',
            ], 401);
        }

        $expectedPassword = $credencial->webhook_password_descifrado;

        if (empty($expectedPassword) || !hash_equals($expectedPassword, $request->password)) {
            Log::warning('❌ Webhook Login - Password incorrecto', [
                'userName' => $request->userName,
                'IdCredencial' => $credencial->IdCredencial,
            ]);
            return response()->json([
                'result' => 'COD001',
                'message' => 'Credenciales inválidas',
            ], 401);
        }

        $token = $credencial->webhook_token_descifrado;

        if (empty($token)) {
            Log::error('❌ Webhook Login - Token no configurado', [
                'IdCredencial' => $credencial->IdCredencial,
            ]);
            return response()->json([
                'result' => 'COD003',
                'message' => 'Error de configuración',
            ], 500);
        }

        Log::info('✅ Webhook Login - Exitoso', [
            'IdCredencial' => $credencial->IdCredencial,
            'userName' => $request->userName,
        ]);

        return response()->json([
            'result' => 'COD000',
            'message' => 'Autenticación exitosa',
            'token' => $token,
        ]);
    }

    public function payments(Request $request)
    {
        Log::info('💰 Webhook Payments - BANCO GANADERO', [
            'ip' => $request->ip(),
            'body' => $request->all(),
        ]);

        $authHeader = $request->header('Authorization');
        $tokenRecibido = str_replace('Bearer ', '', $authHeader ?? '');

        if (empty($tokenRecibido)) {
            Log::warning('❌ Webhook Payments - Token requerido');
            return response()->json(['result' => 'COD001', 'message' => 'Token requerido'], 401);
        }

        $credencial = BancoCredencial::where('CodigoBanco', 'BGAN')
            ->where('ActivoInactivo', 1)
            ->whereNotNull('WebhookTokenCifrado')
            ->get()
            ->first(function ($cred) use ($tokenRecibido) {
                $storedToken = $cred->webhook_token_descifrado;
                return !empty($storedToken) && hash_equals($storedToken, $tokenRecibido);
            });

        if (!$credencial) {
            Log::warning('❌ Webhook Payments - Token inválido');
            return response()->json(['result' => 'COD001', 'message' => 'Token inválido'], 401);
        }

        $request->validate([
            'qrId' => 'required|string',
            'transactionId' => 'required',
            'payDate' => 'required|string',
        ]);

        $qrId = $request->input('qrId');
        $transactionId = $request->input('transactionId');

        $pago = PedidoClientePago::where('QrId', $qrId)->first()
            ?? BancoPagoQR::where('QrId', $qrId)->first()
            ?? BilleteraRecargaQR::where('QrId', $qrId)->first();

        if (!$pago) {
            Log::warning('⚠️ Webhook Payments - QR no encontrado', ['qrId' => $qrId]);
            return response()->json(['result' => 'COD000', 'message' => 'QR no encontrado']);
        }

        DB::beginTransaction();

        try {
            if ($pago->Estado === 'PAGADO') {
                DB::rollBack();
                Log::info('ℹ️ Webhook Payments - Pago ya registrado', ['qrId' => $qrId]);
                return response()->json(['result' => 'COD000', 'message' => 'Pago ya registrado']);
            }

            if ($pago instanceof BilleteraRecargaQR) {
                $datosPago = array_merge(
                    $request->all(),
                    ['webhook_received_at' => now()->toIso8601String()]
                );

                $pago->update(['MontoPagado' => $pago->Monto]);
                $acreditado = $pago->acreditarEnBilletera($datosPago);

                DB::commit();

                if ($acreditado) {
                    Cache::forget("billetera_operador_{$pago->IdOperador}_{$pago->IdCliente}_{$pago->IdSucursal}");
                    Log::info('✅ Webhook Payments - Recarga QR acreditada', [
                        'qrId' => $qrId,
                        'IdRecarga' => $pago->IdRecargasQRBilleteras,
                        'Monto' => $pago->MontoPagado,
                    ]);
                    $this->dispararNotificacionRecargaQR($pago->fresh());
                } else {
                    Log::info('ℹ️ Webhook Payments - Recarga ya estaba pagada', ['qrId' => $qrId]);
                }

                return response()->json(['result' => 'COD000', 'message' => 'Pago registrado correctamente']);
            }

            $pago->update([
                'Estado' => 'PAGADO',
                'StatusQrCodeBanco' => 2,
                'MontoPagado' => $pago->Monto,
                'FechaPago' => now(),
                'DatosPago' => array_merge(
                    $request->all(),
                    ['webhook_received_at' => now()->toIso8601String()]
                ),
                'FechaUltimaActualizacion' => now(),
            ]);

            $pedidoNotificar = null;

            if ($pago instanceof PedidoClientePago) {
                $pedido = PedidoCliente::find($pago->IdPedidoCliente);

                if ($pedido && $pedido->EstadoPedido === 'Esperando Pago') {
                    $numeroFormateado = $this->numeroPedidoService->obtenerSiguiente(
                        $pedido->IdCliente,
                        $pedido->IdSucursal
                    );

                    $pedido->update([
                        'EstadoPedido' => 'Pendiente',
                        'ActivoInactivo' => 1,
                        'NumeroPedido' => $numeroFormateado,
                        'IdOperadorActualiza' => $credencial->IdOperadorIngresa ?? 1,
                        'FechaActualiza' => now(),
                    ]);

                    $pedidoNotificar = $pedido->fresh();

                    Log::info('✅ Pedido actualizado desde webhook', [
                        'IdPedidoCliente' => $pedido->IdPedidoCliente,
                        'NumeroPedido' => $numeroFormateado,
                    ]);
                }
            }

            DB::commit();

            if ($pedidoNotificar) {
                $this->dispararNotificacionPedido($pedidoNotificar);
            }

            Log::info('✅ Webhook Payments - Pago procesado', [
                'qrId' => $qrId,
                'transactionId' => $transactionId,
                'IdCredencial' => $credencial->IdCredencial,
            ]);

            return response()->json(['result' => 'COD000', 'message' => 'Pago registrado correctamente']);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('❌ Error procesando webhook', [
                'qrId' => $qrId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['result' => 'COD003', 'message' => 'Error al procesar'], 500);
        }
    }

    private function resolverCodigoNotificacionPedido($pedido): ?string
    {
        $clienteId  = $pedido->IdCliente;
        $sucursalId = $pedido->IdSucursal;

        $asignacion = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('operacion_pedidos_operadores_clientes as opc')
            ->join('todos_operador_sucursaldb as osdb', 'osdb.IdSucursalDB', '=', 'opc.IdSucursalDB')
            ->where('opc.IdOperador', $pedido->IdOperador)
            ->where('opc.IdCliente', $clienteId)
            ->where('osdb.IdSucursal', $sucursalId)
            ->first(['opc.Ciudad', 'opc.Provincia']);

        if (!$asignacion) return null;

        if ((int) $asignacion->Ciudad === 1) return 'PEDIDO_CIUDAD';
        if ((int) $asignacion->Provincia === 1) return 'PEDIDO_PROVINCIA';

        return null;
    }

    private function dispararNotificacionPedido($pedido): void
    {
        try {
            $codigo = $this->resolverCodigoNotificacionPedido($pedido);

            if (!$codigo) return;

            $operador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador')
                ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
                ->where('todos_operador.IdOperador', $pedido->IdOperador)
                ->first(['todos_identificador.Nombre']);

            $nombreOperador = $operador->Nombre ?? 'Sin nombre';

            $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente_sucursal')
                ->where('IdClienteSucursal', $pedido->IdSucursal)
                ->first(['Nombre']);

            $sucursalNombre = $sucursal->Nombre ?? '';

            app(\App\Services\Gestion\Menu\Notificaciones\NotificacionPersonalizadaService::class)->crearPorEvento(
                codigoEvento: $codigo, // 'PEDIDO_CIUDAD' o 'PEDIDO_PROVINCIA'
                clienteId: (int) $pedido->IdCliente,
                sucursalId: (int) $pedido->IdSucursal,
                payload: [
                    'Titulo' => "Pedido #{$pedido->NumeroPedido}",
                    'Mensaje' => "Pedido de {$nombreOperador}",
                    'Url' => "/operacion/pedidos/clientes-mayoristas/distribucion/reparto?pedido={$pedido->IdPedidoCliente}",
                    'EntidadTipo' => 'PedidoCliente',
                    'EntidadId' => $pedido->IdPedidoCliente,
                    'pedido' => $pedido->NumeroPedido,
                    'operador' => $nombreOperador,
                    'sucursal' => $sucursalNombre,
                    'url' => url("/operacion/pedidos/clientes-mayoristas/distribucion/reparto?pedido={$pedido->IdPedidoCliente}"),
                ]
            );
        } catch (\Exception $e) {
            Log::error('Error disparando notificación personalizada (webhook): ' . $e->getMessage(), [
                'IdPedidoCliente' => $pedido->IdPedidoCliente ?? null,
            ]);
        }
    }
    private function dispararNotificacionRecargaQR($recarga): void
    {
        try {
            $operador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador')
                ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
                ->where('todos_operador.IdOperador', $recarga->IdOperador)
                ->first(['todos_identificador.Nombre']);

            $nombreOperador = $operador->Nombre ?? 'Sin nombre';

            $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente_sucursal')
                ->where('IdClienteSucursal', $recarga->IdSucursal)
                ->first(['Nombre']);

            $sucursalNombre = $sucursal->Nombre ?? '';

            app(\App\Services\Gestion\Menu\Notificaciones\NotificacionPersonalizadaService::class)->crearPorEvento(
                codigoEvento: 'QR_RECARGA',
                clienteId: (int) $recarga->IdCliente,
                sucursalId: (int) $recarga->IdSucursal,
                payload: [
                    'Titulo' => "Recarga QR #{$recarga->IdRecargasQRBilleteras}",
                    'Mensaje' => "Recarga de Bs. " . number_format($recarga->Monto, 2) . " por {$nombreOperador}",
                    'Url' => "/gestion/billetera/recargas-qr",
                    'EntidadTipo' => 'BilleteraRecargaQR',
                    'EntidadId' => $recarga->IdRecargasQRBilleteras,
                    'operador' => $nombreOperador,
                    'montoRecarga' => number_format($recarga->Monto, 2),
                    'sucursal' => $sucursalNombre,
                    'url' => url("/gestion/billetera/recargas-qr"),
                ]
            );
        } catch (\Exception $e) {
            Log::error('Error disparando notificación de recarga QR: ' . $e->getMessage(), [
                'IdRecarga' => $recarga->IdRecargasQRBilleteras ?? null,
            ]);
        }
    }
}