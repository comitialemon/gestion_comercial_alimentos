<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraOperador;
use App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraRecargaQR;
use App\Models\Gestion\Banco\BancoCredencial;
use App\Services\Gestion\Banco\BancoFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BilleteraRecargaQRController extends Controller
{
    public function generarQR(Request $request)
    {
        $request->validate([
            'Monto' => 'required|numeric|min:1|max:11810',
            'CodigoBanco' => 'nullable|string|in:BECO,BGAN',
        ]);

        $operadorId = session('operador_id');
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$operadorId || !$clienteId || !$sucursalId) {
            return response()->json(['success' => false, 'message' => 'Sesión inválida.'], 401);
        }

        $billetera = BilleteraOperador::where('IdOperador', $operadorId)
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->first();

        if (!$billetera) {
            return response()->json(['success' => false, 'message' => 'No tienes billetera creada.'], 404);
        }

        if (!$billetera->estaActiva()) {
            return response()->json(['success' => false, 'message' => 'Tu billetera está inactiva.'], 422);
        }

        $pendiente = BilleteraRecargaQR::porBilletera($billetera->IdBilletera)
            ->pendientes()
            ->latest('IdRecargasQRBilleteras')
            ->first();

        if ($pendiente) {
            try {
                $credPend = $pendiente->credencial;
                if ($credPend) {
                    BancoFactory::desdeCredencial($credPend)->anularQR($pendiente->QrId);
                }
            } catch (\Exception $e) {
                Log::warning('No se pudo anular QR de recarga anterior', ['error' => $e->getMessage()]);
            }
            $pendiente->update([
                'Estado' => 'ANULADO',
                'FechaAnulacion' => now(),
                'FechaUltimaActualizacion' => now(),
                'ObservacionAnulacion' => 'Reemplazado por nuevo QR',
            ]);
        }

        $queryCred = BancoCredencial::porCliente($clienteId)->where('ActivoInactivo', 1);
        if ($request->filled('CodigoBanco')) {
            $queryCred->porBanco($request->CodigoBanco);
        }
        $credencial = $queryCred->first();

        if (!$credencial) {
            return response()->json(['success' => false, 'message' => 'No hay credencial de banco activa.'], 400);
        }

        $monto = round((float) $request->Monto, 2);
        $glosa = 'Recarga Billetera - ' . ($billetera->operador->identificador->Nombre ?? 'Operador');
        if (mb_strlen($glosa) > 60) $glosa = mb_substr($glosa, 0, 57) . '...';

        $transactionId = sprintf(
            'REC-%d-%d-%s',
            $billetera->IdBilletera,
            $operadorId,
            strtoupper(substr(uniqid(), -6))
        );

        try {
            $service = BancoFactory::desdeCredencial($credencial);
            $qr = $service->generarQR(
                $transactionId,
                $monto,
                $glosa,
                'BOB',
                null,
                $credencial->BranchCode,
                true,
                false
            );

            $recarga = BilleteraRecargaQR::create([
                'IdBilletera' => $billetera->IdBilletera,
                'IdOperador' => $operadorId,
                'IdCliente' => $clienteId,
                'IdSucursal' => $sucursalId,
                'IdCredencial' => $credencial->IdCredencial,
                'CodigoBanco' => $credencial->CodigoBanco,
                'QrId' => $qr->qrId,
                'TransactionId' => $transactionId,
                'BranchCode' => $credencial->BranchCode,
                'Moneda' => 'BOB',
                'Monto' => $monto,
                'Estado' => 'PENDIENTE',
                'Descripcion' => $glosa,
                'FechaVencimiento' => date('Y-m-d'),
                'FechaCreacion' => now(),
                'IdOperadorIngresa' => $operadorId,
                'DatosGeneracion' => $qr->respuestaCompleta,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'QR generado. Escanea para recargar.',
                'recarga' => [
                    'IdRecarga' => $recarga->IdRecargasQRBilleteras,
                    'QrId' => $recarga->QrId,
                    'QrImage' => $qr->qrImage,
                    'Monto' => (float) $monto,
                    'Descripcion' => $glosa,
                    'ExpiraEnSegundos' => 900,
                    'CodigoBanco' => $credencial->CodigoBanco,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error generando QR de recarga', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Error al generar QR: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function verificarEstado($id)
    {
        $operadorId = session('operador_id');
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $recarga = BilleteraRecargaQR::where('IdRecargasQRBilleteras', $id)
            ->where('IdOperador', $operadorId)
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->first();

        if (!$recarga) {
            return response()->json(['success' => false, 'message' => 'Recarga no encontrada.'], 404);
        }

        if ($recarga->estaPagado()) {
            return response()->json([
                'success' => true,
                'estado' => 'PAGADO',
                'monto_pagado' => (float) $recarga->MontoPagado,
                'fecha_pago' => $recarga->FechaPago?->format('Y-m-d H:i:s'),
            ]);
        }

        if ($recarga->estaAnulado()) {
            return response()->json(['success' => true, 'estado' => 'ANULADO']);
        }

        if ($recarga->estaExpirado() || $recarga->marcarExpirada()) {
            return response()->json(['success' => true, 'estado' => 'EXPIRADO', 'message' => 'QR expirado.']);
        }

        $cacheKey = "recarga_qr_consulta_{$recarga->IdRecargasQRBilleteras}";
        if (Cache::has($cacheKey)) {
            return response()->json([
                'success' => true,
                'estado' => $recarga->Estado,
                'segundos_restantes' => $recarga->segundosRestantes(),
            ]);
        }
        Cache::put($cacheKey, true, 3);

        try {
            $credencial = $recarga->credencial;
            if (!$credencial) {
                return response()->json(['success' => false, 'message' => 'Credencial no encontrada.'], 500);
            }

            $service = BancoFactory::desdeCredencial($credencial);
            $estadoBanco = $service->consultarEstadoQR($recarga->QrId);

            if ($estadoBanco->estaPagado()) {
                $primerPago = $estadoBanco->getPrimerPago();
                $datosPago = $estadoBanco->respuestaCompleta['payment'] ?? $estadoBanco->respuestaCompleta;

                $recarga->update(['MontoPagado' => $primerPago?->amount ?? $recarga->Monto]);
                $acreditado = $recarga->acreditarEnBilletera($datosPago);

                if ($acreditado) {
                    Cache::forget("billetera_operador_{$recarga->IdOperador}_{$recarga->IdCliente}_{$recarga->IdSucursal}");
                    Log::info('✅ Recarga QR acreditada por consulta', ['IdRecarga' => $recarga->IdRecargasQRBilleteras]);
                    $this->dispararNotificacionRecargaQR($recarga->fresh());
                }

                return response()->json([
                    'success' => true,
                    'estado' => 'PAGADO',
                    'monto_pagado' => (float) $recarga->fresh()->MontoPagado,
                    'fecha_pago' => $recarga->fresh()->FechaPago?->format('Y-m-d H:i:s'),
                ]);
            }

            if ($estadoBanco->estaAnulado()) {
                $recarga->update([
                    'Estado' => 'ANULADO',
                    'StatusQRCodeBanco' => 9,
                    'FechaAnulacion' => now(),
                    'FechaUltimaActualizacion' => now(),
                ]);
                return response()->json(['success' => true, 'estado' => 'ANULADO']);
            }

            return response()->json([
                'success' => true,
                'estado' => 'PENDIENTE',
                'segundos_restantes' => $recarga->segundosRestantes(),
            ]);

        } catch (\Exception $e) {
            Log::error('Error verificando recarga QR', ['id' => $id, 'error' => $e->getMessage()]);
            $recarga->increment('IntentosConsulta');
            $recarga->update(['UltimoError' => substr($e->getMessage(), 0, 500)]);

            return response()->json([
                'success' => false,
                'message' => 'Error al verificar: ' . $e->getMessage(),
                'estado' => 'ERROR',
            ], 500);
        }
    }

    public function cancelar($id)
    {
        $operadorId = session('operador_id');
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $recarga = BilleteraRecargaQR::where('IdRecargasQRBilleteras', $id)
            ->where('IdOperador', $operadorId)
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->first();

        if (!$recarga) {
            return response()->json(['success' => false, 'message' => 'Recarga no encontrada.'], 404);
        }

        if (!$recarga->estaPendiente()) {
            return response()->json(['success' => false, 'message' => 'Solo se puede cancelar una recarga pendiente.'], 422);
        }

        try {
            $credencial = $recarga->credencial;
            if ($credencial) {
                BancoFactory::desdeCredencial($credencial)->anularQR($recarga->QrId);
            }
        } catch (\Exception $e) {
            Log::warning('No se pudo anular QR en el banco', ['error' => $e->getMessage()]);
        }

        $recarga->anular('Cancelado por el operador', $operadorId);

        return response()->json(['success' => true, 'message' => 'QR cancelado.']);
    }

    public function historial(Request $request)
    {
        $operadorId = session('operador_id');
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $query = BilleteraRecargaQR::where('IdOperador', $operadorId)
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId);

        if ($request->filled('estado')) {
            $query->where('Estado', $request->estado);
        }

        $recargas = $query->orderBy('FechaCreacion', 'desc')
            ->paginate(30)
            ->withQueryString();

        return response()->json($recargas);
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