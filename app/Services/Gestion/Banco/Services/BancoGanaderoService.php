<?php

namespace App\Services\Gestion\Banco\Services;

use App\Models\Gestion\Banco\BancoCredencial;
use App\Services\Gestion\Banco\BancoQRException;
use App\Services\Gestion\Banco\Contracts\BancoQRInterface;
use App\Services\Gestion\Banco\DTO\QRGeneradoDTO;
use App\Services\Gestion\Banco\DTO\QREstadoDTO;
use App\Services\Gestion\Banco\DTO\QRPagoDTO;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BancoGanaderoService implements BancoQRInterface
{
    // ============================================================
    // CONSTANTES
    // ============================================================
    private const MAX_ACCOUNT_REFERENCE = 20;
    private const MAX_GLOSS = 60;
    private const MAX_AMOUNT_SMN_MULTIPLIER = 5;
    private const SMN_BOLIVIA = 2362;
    private const MAX_EXPIRATION_YEARS = 1;
    private const TOKEN_CACHE_TTL_DEFAULT = 240; // 4 min (el banco vence ~5 min)

    protected BancoCredencial $credencial;
    protected string $baseUrl;
    protected string $username;
    protected string $password;
    protected ?string $apiKey;
    protected string $accountReference;
    protected int $timeout;
    protected int $retry;
    protected int $retryDelay;
    protected int $tokenCacheTtl;

    public function __construct(BancoCredencial $credencial)
    {
        $this->credencial = $credencial;
        $this->baseUrl = rtrim($credencial->UrlBase, '/');
        $this->username = $credencial->Usuario;
        $this->password = $credencial->password_descifrado;
        $this->apiKey = $credencial->api_key_descifrado;
        $this->accountReference = $credencial->cuenta_credito_descifrado;
        $this->timeout = (int) ($credencial->Timeout ?: 20);
        $this->retry = (int) ($credencial->Reintentos ?: 3);
        $this->retryDelay = 1000;
        $this->tokenCacheTtl = (int) ($credencial->TokenCacheTtl ?: self::TOKEN_CACHE_TTL_DEFAULT);

        if (empty($this->apiKey)) {
            throw new BancoQRException(
                "La ApiKey del Banco Ganadero no está configurada para la credencial #{$credencial->IdCredencial}. " .
                "El banco debe probar el webhook primero y luego proporcionarte la ApiKey. " .
                "Cuando la tengas, edita la credencial para agregarla.",
                'CONFIGURACION'
            );
        }
    }

    public function getIdCredencial(): int
    {
        return $this->credencial->IdCredencial;
    }

    protected function esModoFake(): bool
    {
        return (bool) config('banco_ganadero.fake_mode', false);
    }

    // =========================================================================
    // AUTENTICACIÓN
    // =========================================================================
    public function obtenerToken(bool $forzarRenovacion = false): string
    {
        if ($this->esModoFake()) {
            return 'FAKE_TOKEN_GANADERO_' . uniqid();
        }

        $cacheKey = "banco_ganadero_token_{$this->credencial->IdCredencial}";

        if ($forzarRenovacion) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, $this->tokenCacheTtl, function () {
            Log::info('🔐 Autenticando BANCO GANADERO', [
                'Usuario' => $this->username,
                'Url' => "{$this->baseUrl}/ws-servicio-codigo-qr-empresas/service/v1/qrcode/access",
            ]);

            $response = $this->httpClient()
                ->withHeaders(['X-Api-Key' => $this->apiKey])
                ->post("{$this->baseUrl}/ws-servicio-codigo-qr-empresas/service/v1/qrcode/access", [
                    'userName' => $this->username,
                    'password' => $this->password,
                ]);

            if (!$response->successful()) {
                $this->logError('Error HTTP al autenticar con Banco Ganadero', $response);
                throw new BancoQRException(
                    'Error de conexión al autenticar (HTTP ' . $response->status() . '): ' . $response->body(),
                    'CONEXION',
                    null,
                    $response->status()
                );
            }

            $data = $response->json();

            if (($data['result'] ?? '') !== 'COD000') {
                throw new BancoQRException(
                    'Error de autenticación [' . ($data['result'] ?? 'N/A') . ']: ' . ($data['message'] ?? 'Desconocido'),
                    'AUTENTICACION',
                    $data
                );
            }

            if (empty($data['token'])) {
                throw new BancoQRException('Token no recibido del banco', 'AUTENTICACION', $data);
            }

            Log::info('✅ Token Ganadero obtenido');

            return $data['token'];
        });
    }

    public function renovarToken(): string
    {
        return $this->obtenerToken(true);
    }

    // =========================================================================
    // HELPER: POST con reintento automático ante token vencido (401 o COD001)
    // =========================================================================
    protected function postConReintentoToken(string $url, array $payload, ?int $timeout = null): array
    {
        $token = $this->obtenerToken();

        $response = $this->httpClient($timeout)
            ->withToken($token)
            ->post($url, $payload);

        $necesitaRenovar = $response->status() === 401;

        if (!$necesitaRenovar) {
            $data = $response->json();
            // El banco devuelve COD001 (token vencido) con HTTP 200
            if (($data['result'] ?? '') === 'COD001') {
                $necesitaRenovar = true;
            }
        }

        if ($necesitaRenovar) {
            Log::warning('🔄 Token vencido (401/COD001), renovando y reintentando', [
                'url' => $url,
                'IdCredencial' => $this->credencial->IdCredencial,
            ]);

            $token = $this->renovarToken();

            $response = $this->httpClient($timeout)
                ->withToken($token)
                ->post($url, $payload);
        }

        if (!$response->successful()) {
            $this->logError('Error HTTP en POST con reintento de token', $response);
            throw new BancoQRException(
                'Error de conexión al banco (HTTP ' . $response->status() . ')',
                'CONEXION',
                null,
                $response->status()
            );
        }

        $data = $response->json();

        if (($data['result'] ?? '') !== 'COD000') {
            throw new BancoQRException(
                'Error del banco [' . ($data['result'] ?? 'N/A') . ']: ' . ($data['message'] ?? 'Desconocido'),
                'NEGOCIO',
                $data
            );
        }

        return $data;
    }

    // =========================================================================
    // GENERACIÓN DE QR
    // =========================================================================
    public function generarQR(
        string $transactionId,
        float $monto,
        string $descripcion,
        string $moneda = 'BOB',
        ?string $fechaVencimiento = null,
        ?string $branchCode = null,
        bool $singleUse = true,
        bool $modifyAmount = false
    ): QRGeneradoDTO {
        if ($this->esModoFake()) {
            return $this->respuestaFakeQR($transactionId, $monto, $descripcion);
        }

        $this->validarParametros($monto, $descripcion, $fechaVencimiento, $moneda);

        $fechaVenc = $fechaVencimiento
            ? date('dmY', strtotime($fechaVencimiento))
            : date('dmY', strtotime('+1 day'));

        $glosaFinal = mb_strlen($descripcion) > self::MAX_GLOSS
            ? mb_substr($descripcion, 0, self::MAX_GLOSS - 3) . '...'
            : $descripcion;

        $payload = [
            'accountReference' => $this->accountReference,
            'amount' => round($monto, 2),
            'currency' => $moneda,
            'gloss' => $glosaFinal,
            'expirationDate' => $fechaVenc,
            'singleUse' => $singleUse ? 1 : 0,
            'userName' => $this->username,
            'apiKey' => $this->apiKey,
        ];

        Log::info('📤 Generando QR Ganadero', ['transactionId' => $transactionId, 'monto' => $monto]);

        $data = $this->postConReintentoToken(
            "{$this->baseUrl}/ws-servicio-codigo-qr-empresas/service/v1/qrcode/collections",
            $payload
        );

        if (empty($data['qrId']) || empty($data['qrImage'])) {
            throw new BancoQRException('QR inválido: falta qrId o qrImage', 'NEGOCIO', $data);
        }

        Log::info('✅ QR Ganadero generado', ['qrId' => $data['qrId']]);

        return new QRGeneradoDTO(
            qrId: $data['qrId'],
            qrImage: $data['qrImage'],
            transactionId: $transactionId,
            respuestaCompleta: $data,
        );
    }

    // =========================================================================
    // CONSULTA DE ESTADO
    // =========================================================================
    public function consultarEstadoQR(string $qrId): QREstadoDTO
    {
        if ($this->esModoFake()) {
            return $this->respuestaFakeEstado($qrId);
        }

        $data = $this->postConReintentoToken(
            "{$this->baseUrl}/ws-servicio-codigo-qr-empresas/service/v1/qrcode/status",
            [
                'qrId' => $qrId,
                'userName' => $this->username,
                'apiKey' => $this->apiKey,
            ]
        );

        $orderState = (int) ($data['orderState'] ?? 0);

        $statusQRCode = match ($orderState) {
            1 => 0,   // Registrado → Activo
            2 => 1,   // Pagado
            3 => 9,   // Anulado
            5 => 9,   // Tipo incorrecto
            default => 0,
        };

        $pagos = [];
        if ($statusQRCode === 1) {
            $pagos[] = QRPagoDTO::fromArray([
                'qrId' => $qrId,
                'transactionId' => $data['transactionNumber'] ?? null,
                'paymentDate' => $data['payday'] ?? null,
                'paymentTime' => $data['payHour'] ?? null,
                'currency' => 'BOB',
                'amount' => $data['amount'] ?? null,
                'senderName' => $data['payerName'] ?? null,
                'senderAccount' => $data['payerAccount'] ?? null,
            ]);
        }

        return new QREstadoDTO(
            statusQRCode: $statusQRCode,
            pagos: $pagos,
            respuestaCompleta: $data,
        );
    }

    // =========================================================================
    // ANULACIÓN
    // =========================================================================
    public function anularQR(string $qrId): array
    {
        if ($this->esModoFake()) {
            return ['result' => 'COD000', 'message' => ''];
        }

        return $this->postConReintentoToken(
            "{$this->baseUrl}/ws-servicio-codigo-qr-empresas/service/v1/qrcode/cancellations",
            [
                'qrId'     => $qrId,
                'userName' => $this->username,   // ✅ corregido en ambos intentos
                'apiKey'   => $this->apiKey,
            ]
        );
    }

    // =========================================================================
    // LISTAR PAGADOS
    // =========================================================================
    public function listarQRPagados(string $startDate, ?string $endDate = null): array
    {
        if ($this->esModoFake()) {
            return [];
        }

        $start = date('dmY', strtotime($startDate));
        $end   = date('dmY', strtotime($endDate ?? $startDate));

        $data = $this->postConReintentoToken(
            "{$this->baseUrl}/ws-servicio-codigo-qr-empresas/service/v1/qrcode/transactions",
            [
                'userName'  => $this->username,
                'startDate' => $start,
                'endDate'   => $end,
                'apiKey'    => $this->apiKey,
            ],
            30
        );

        $orders = $data['orders'] ?? [];

        // El banco devuelve 2 registros por cada QR:
        //   type = 1 → orden de cobro (transactionId "0", payDate null)
        //   type = 2 → pago real     (transactionId real, payDate real)
        // Nos quedamos solo con los pagos reales (type = 2).
        $orders = array_values(array_filter($orders, function ($o) {
            $type = $o['type'] ?? null;
            return (string) $type === '2';
        }));

        return array_map(function ($o) {
            // El banco devuelve los campos en minúscula (qrid, orderstate, etc.)
            // pero la spec dice camelCase. Aceptamos ambos con fallback.
            $get = function (string $camel, string $lower) use ($o) {
                return $o[$camel] ?? $o[$lower] ?? null;
            };

            $orderStateRaw = $get('orderState', 'orderstate');
            $payDate       = $get('payDate', 'paydate');
            $bankName      = $get('bankName', 'bankname');

            return [
                'qrId'             => $get('qrId', 'qrid'),
                'transactionId'    => $get('transactionId', 'transactionid'),
                'amount'           => $get('amount', 'amount'),
                'currency'         => $get('currency', 'currency') ?? 'BOB',
                'orderState'       => $orderStateRaw !== null ? (int) $orderStateRaw : null,
                'orderDate'        => $get('orderDate', 'orderdate'),
                'payDate'          => $payDate,
                'description'      => $get('reference', 'reference'),
                'accountReference' => $get('accountReference', 'accountreference'),
                'bankCode'         => $get('bankCode', 'bankcode'),
                'bankName'         => $bankName,
                'type'             => $get('type', 'type'),

                // alias para compatibilidad con la vista (que usa paymentDate/paymentTime)
                'paymentDate'      => $payDate,
                'paymentTime'      => null,
                'senderName'       => $bankName,
            ];
        }, $orders);
    }
        // =========================================================================
    // VALIDACIONES
    // =========================================================================
    protected function validarParametros(
        float $monto,
        string $descripcion,
        ?string $fechaVencimiento,
        string $moneda
    ): void {
        if (strlen($this->accountReference) > self::MAX_ACCOUNT_REFERENCE) {
            throw new BancoQRException(
                'La referencia de cuenta excede ' . self::MAX_ACCOUNT_REFERENCE . ' caracteres',
                'NEGOCIO'
            );
        }

        if (empty($this->accountReference)) {
            throw new BancoQRException('La referencia de cuenta está vacía', 'NEGOCIO');
        }

        $maxMonto = self::SMN_BOLIVIA * self::MAX_AMOUNT_SMN_MULTIPLIER;
        if ($monto <= 0) {
            throw new BancoQRException('El monto debe ser mayor a 0', 'NEGOCIO');
        }
        if ($monto > $maxMonto) {
            throw new BancoQRException(
                "El monto Bs. {$monto} excede el máximo permitido (Bs. {$maxMonto})",
                'NEGOCIO'
            );
        }

        if (!in_array($moneda, ['BOB', 'USD'])) {
            throw new BancoQRException('Moneda inválida. Solo BOB o USD', 'NEGOCIO');
        }

        if (empty($descripcion)) {
            throw new BancoQRException('La glosa es obligatoria', 'NEGOCIO');
        }

        if ($fechaVencimiento) {
            $fechaVencTs = strtotime($fechaVencimiento);
            $hoyTs = strtotime(date('Y-m-d'));

            if ($fechaVencTs < $hoyTs) {
                throw new BancoQRException('La fecha de vencimiento no puede ser anterior a hoy', 'NEGOCIO');
            }

            $maxFechaTs = strtotime('+' . self::MAX_EXPIRATION_YEARS . ' year');
            if ($fechaVencTs > $maxFechaTs) {
                throw new BancoQRException(
                    'La fecha de vencimiento no puede exceder ' . self::MAX_EXPIRATION_YEARS . ' año',
                    'NEGOCIO'
                );
            }
        }
    }
    // =========================================================================
    // MODO FAKE
    // =========================================================================
    protected function respuestaFakeQR(string $transactionId, float $monto, string $descripcion): QRGeneradoDTO
    {
        $qrIdFalso = 'FAKE-GAN-' . strtoupper(uniqid());

        return new QRGeneradoDTO(
            qrId: $qrIdFalso,
            qrImage: 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            transactionId: $transactionId,
            respuestaCompleta: ['fake' => true, 'qrId' => $qrIdFalso, 'result' => 'COD000'],
        );
    }

    protected function respuestaFakeEstado(string $qrId): QREstadoDTO
    {
        if (rand(1, 100) <= 50) {
            return new QREstadoDTO(
                statusQRCode: 1,
                pagos: [QRPagoDTO::fromArray([
                    'qrId' => $qrId,
                    'transactionId' => 'FAKE-GAN-TX-' . uniqid(),
                    'paymentDate' => date('dmY'),
                    'paymentTime' => date('H:i'),
                    'currency' => 'BOB',
                    'amount' => 1.00,
                    'senderName' => 'CLIENTE PRUEBA GANADERO',
                    'senderAccount' => '******1234',
                ])],
                respuestaCompleta: ['fake' => true],
            );
        }

        return new QREstadoDTO(0, [], ['fake' => true]);
    }

    // =========================================================================
    // HELPERS
    // =========================================================================
    protected function httpClient(?int $timeout = null)
    {
        return Http::timeout($timeout ?? $this->timeout)
            ->retry($this->retry, $this->retryDelay, function ($exception, $request) {
                return $exception instanceof ConnectionException;
            })
            ->acceptJson()
            ->asJson();
    }

    protected function logError(string $mensaje, Response $response): void
    {
        Log::error($mensaje, [
            'IdCredencial' => $this->credencial->IdCredencial,
            'status' => $response->status(),
            'body' => substr($response->body(), 0, 500),
        ]);
    }
}