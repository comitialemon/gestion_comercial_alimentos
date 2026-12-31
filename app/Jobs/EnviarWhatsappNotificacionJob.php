<?php

namespace App\Jobs;

use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizada;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EnviarWhatsappNotificacionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = [30, 120, 300];

    public function __construct(
        public string $tipoDestinatario,
        public int $clienteId,
        public ?int $operadorId = null,
        public ?string $groupId = null
    ) {}

    public function handle(): void
    {
        $query = NotificacionPersonalizada::query()
            ->where('IdCliente', $this->clienteId)
            ->where('TipoDestinatario', $this->tipoDestinatario)
            ->wppPendientes(3)
            ->with('tipo')
            ->orderBy('IdNotificacionPersonalizada')
            ->limit(20);

        if ($this->tipoDestinatario === 'OPERADOR') {
            $query->where('IdOperadorDestino', $this->operadorId);
        } else {
            $query->where('GroupIdDestino', $this->groupId);
        }

        $notificaciones = $query->get();

        if ($notificaciones->isEmpty()) return;

        $destino = null;

        if ($this->tipoDestinatario === 'OPERADOR') {
            $operador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador')
                ->where('IdOperador', $this->operadorId)
                ->first(['NumeroCelular']);

            $numeroRaw = $operador->NumeroCelular ?? null;

            if (!$numeroRaw || (int) $numeroRaw === 0) {
                foreach ($notificaciones as $n) {
                    $n->update([
                        'WppEnviado' => 0,
                        'WppIntentos' => 3,
                        'WppError' => 'Operador sin celular configurado',
                    ]);
                }
                return;
            }

            $destino = $this->normalizarNumero($numeroRaw);
        } else {
            $destino = $this->groupId;
        }

        foreach ($notificaciones as $notif) {
            try {
                $mensaje = $this->armarMensaje($notif);
                $respuesta = $this->enviarUltraMsgChat($destino, $mensaje);

                $notif->update([
                    'WppEnviado' => 1,
                    'WppFechaEnvio' => now(),
                    'WppError' => null,
                    'WppNumeroDestino' => $destino,
                    'WppMessageId' => $respuesta['id'] ?? null,
                ]);
            } catch (\Exception $e) {
                $intentos = (int) $notif->WppIntentos + 1;

                $notif->update([
                    'WppIntentos' => $intentos,
                    'WppError' => substr($e->getMessage(), 0, 490),
                ]);

                Log::error('Error enviando WhatsApp', [
                    'IdNotificacionPersonalizada' => $notif->IdNotificacionPersonalizada,
                    'tipo_destinatario' => $this->tipoDestinatario,
                    'destino' => $destino,
                    'error' => $e->getMessage(),
                ]);

                if ($intentos < 3) {
                    $this->release(60 * $intentos);
                    return;
                }
            }
        }
    }

    private function armarMensaje(NotificacionPersonalizada $notif): string
    {
        $plantilla = $notif->tipo?->PlantillaWpp;

        if (!$plantilla) {
            return trim(($notif->Titulo ?? '') . "\n" . ($notif->Mensaje ?? ''));
        }

        $vars = [];
        if (!empty($notif->PayloadJson)) {
            $decoded = json_decode($notif->PayloadJson, true);
            if (is_array($decoded)) $vars = $decoded;
        }

        $pedido = $vars['pedido'] ?? '';
        if ($pedido === '' && preg_match('/#(\d+)/', $notif->Titulo ?? '', $m)) {
            $pedido = $m[1];
        }

        $operador = $vars['operador'] ?? '';
        if ($operador === '' && preg_match('/Pedido de (.+)/i', $notif->Mensaje ?? '', $m)) {
            $operador = trim($m[1]);
        }
        if ($operador === '' && preg_match('/por (.+)$/i', $notif->Mensaje ?? '', $m)) {
            $operador = trim($m[1]);
        }

        $montoRecarga = $vars['montoRecarga'] ?? '';
        if ($montoRecarga === '' && preg_match('/Bs\.\s*([\d\.,]+)/', $notif->Mensaje ?? '', $m)) {
            $montoRecarga = $m[1];
        }

        $url = $vars['url'] ?? ($notif->Url ? url($notif->Url) : '');
        if ($url && !str_starts_with($url, 'http')) {
            $url = url($url);
        }

        $reemplazos = [
            '{pedido}'       => $pedido,
            '{operador}'     => $operador,
            '{cliente}'      => $vars['cliente'] ?? '',
            '{sucursal}'     => $vars['sucursal'] ?? '',
            '{url}'          => $url,
            '{mensaje}'      => $vars['mensaje'] ?? ($notif->Mensaje ?? ''),
            '{montoRecarga}' => $montoRecarga,
        ];

        return str_replace(array_keys($reemplazos), array_values($reemplazos), $plantilla);
    }

    private function normalizarNumero($numero): string
    {
        $soloDigitos = preg_replace('/\D+/', '', (string) $numero);

        if (str_starts_with($soloDigitos, '591') && strlen($soloDigitos) >= 11) {
            return '+' . $soloDigitos;
        }

        if (strlen($soloDigitos) === 8) {
            return '+591' . $soloDigitos;
        }

        if (strlen($soloDigitos) === 9 && in_array($soloDigitos[0], ['6', '7'])) {
            return '+591' . $soloDigitos;
        }

        return '+' . ltrim($soloDigitos, '+');
    }

    private function enviarUltraMsgChat(string $to, string $body): array
    {
        $token = config('services.ultramsg.token', '4qyb89651l9hydeg');
        $instance = config('services.ultramsg.instance', 'instance8231');

        $params = [
            'token' => $token,
            'to'    => $to,
            'body'  => $body,
        ];

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => "https://api.ultramsg.com/{$instance}/messages/chat",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => "",
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => "POST",
            CURLOPT_POSTFIELDS => http_build_query($params),
            CURLOPT_HTTPHEADER => [
                "content-type: application/x-www-form-urlencoded"
            ],
        ]);

        $response = curl_exec($curl);
        $err = curl_error($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

        curl_close($curl);

        if ($err) {
            throw new \Exception("cURL Error UltraMsg: " . $err);
        }

        if ($httpCode >= 400) {
            throw new \Exception("UltraMsg HTTP {$httpCode}: {$response}");
        }

        $json = json_decode($response, true);

        if (isset($json['error']) && $json['error']) {
            throw new \Exception("UltraMsg error: " . json_encode($json));
        }

        if (isset($json['sent']) && !$json['sent'] && isset($json['message'])) {
            throw new \Exception("UltraMsg no enviado: " . json_encode($json));
        }

        return is_array($json) ? $json : [];
    }
}