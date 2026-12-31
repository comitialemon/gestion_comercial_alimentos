<?php

namespace App\Services\Gestion\Menu\Notificaciones;

use App\Jobs\EnviarWhatsappNotificacionJob;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaAsignacion;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaEvento;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaTipo;
use Illuminate\Support\Facades\DB;

class NotificacionPersonalizadaService
{
    /**
     * Dispara notificaciones buscando el tipo por Código de Evento (recomendado).
     */
    public function crearPorEvento(string $codigoEvento, int $clienteId, ?int $sucursalId, array $payload): int
    {
        $evento = NotificacionPersonalizadaEvento::query()
            ->where('CodigoEvento', $codigoEvento)
            ->where('ActivoInactivo', 1)
            ->first();

        if (!$evento) return 0;

        $tipo = NotificacionPersonalizadaTipo::query()
            ->where('IdCliente', $clienteId)
            ->where('IdEvento', $evento->IdEvento)
            ->where('ActivoInactivo', 1)
            ->when($sucursalId, fn($q) => $q->where(function ($q) use ($sucursalId) {
                $q->whereNull('IdClienteSucursal')->orWhere('IdClienteSucursal', $sucursalId);
            }))
            ->first();

        if (!$tipo) return 0;

        return $this->despacharParaTipo($tipo, $clienteId, $sucursalId, $payload);
    }

    /**
     * Dispara por Código de Tipo (compatibilidad con lo que ya tienes).
     */
    public function crearParaTipo(string $codigoTipo, int $clienteId, ?int $sucursalId, array $payload): int
    {
        $tipo = NotificacionPersonalizadaTipo::query()
            ->where('IdCliente', $clienteId)
            ->where('Codigo', $codigoTipo)
            ->where('ActivoInactivo', 1)
            ->when($sucursalId, fn($q) => $q->where(function ($q) use ($sucursalId) {
                $q->whereNull('IdClienteSucursal')->orWhere('IdClienteSucursal', $sucursalId);
            }))
            ->first();

        if (!$tipo) return 0;

        return $this->despacharParaTipo($tipo, $clienteId, $sucursalId, $payload);
    }

    private function despacharParaTipo(NotificacionPersonalizadaTipo $tipo, int $clienteId, ?int $sucursalId, array $payload): int
    {
        $asignaciones = NotificacionPersonalizadaAsignacion::query()
            ->where('IdCliente', $clienteId)
            ->where('IdNotificacionPersonalizadaTipo', $tipo->IdNotificacionPersonalizadaTipo)
            ->where('ActivoInactivo', 1)
            ->when($sucursalId, fn($q) => $q->where(function ($q) use ($sucursalId) {
                $q->whereNull('IdClienteSucursal')->orWhere('IdClienteSucursal', $sucursalId);
            }))
            ->get();

        if ($asignaciones->isEmpty()) return 0;

        $ahora = now();

        $varsParaPlantilla = [
            'pedido'       => $payload['pedido'] ?? null,
            'operador'     => $payload['operador'] ?? null,
            'cliente'      => $payload['cliente'] ?? null,
            'sucursal'     => $payload['sucursal'] ?? null,
            'montoRecarga' => $payload['montoRecarga'] ?? null,
            'mensaje'      => $payload['mensaje'] ?? ($payload['Mensaje'] ?? null),
            'url'          => $payload['url'] ?? ($payload['Url'] ?? null),
        ];
        $varsParaPlantilla = array_filter($varsParaPlantilla, fn($v) => $v !== null && $v !== '');
        $payloadJson = json_encode($varsParaPlantilla, JSON_UNESCAPED_UNICODE);

        $rows = $asignaciones->map(function ($a) use ($clienteId, $sucursalId, $tipo, $payload, $payloadJson, $ahora) {
            return [
                'IdCliente' => $clienteId,
                'IdClienteSucursal' => $sucursalId,
                'IdNotificacionPersonalizadaTipo' => $tipo->IdNotificacionPersonalizadaTipo,
                'TipoDestinatario' => $a->TipoDestinatario,
                'IdOperadorDestino' => $a->TipoDestinatario === 'OPERADOR' ? $a->IdOperador : null,
                'GroupIdDestino' => $a->TipoDestinatario === 'GRUPO' ? $a->GroupId : null,
                'Titulo' => $payload['Titulo'],
                'Mensaje' => $payload['Mensaje'] ?? null,
                'Url' => $payload['Url'] ?? null,
                'PayloadJson' => $payloadJson,
                'EntidadTipo' => $payload['EntidadTipo'] ?? null,
                'EntidadId' => $payload['EntidadId'] ?? null,
                'Leida' => 0,
                'WppEnviado' => 0,
                'WppIntentos' => 0,
                'ActivoInactivo' => 1,
                'FechaCreacion' => $ahora,
            ];
        })->all();

        DB::connection('mysql_gestion_comercial_alimentos')
            ->table('notificaciones_personalizadas')
            ->insert($rows);

        $operadores = $asignaciones->where('TipoDestinatario', 'OPERADOR')->pluck('IdOperador')->filter()->unique()->values();
        foreach ($operadores as $opId) {
            EnviarWhatsappNotificacionJob::dispatch('OPERADOR', $clienteId, (int) $opId, null)
                ->onQueue('whatsapp');
        }

        $grupos = $asignaciones->where('TipoDestinatario', 'GRUPO')->pluck('GroupId')->filter()->unique()->values();
        foreach ($grupos as $groupId) {
            EnviarWhatsappNotificacionJob::dispatch('GRUPO', $clienteId, null, (string) $groupId)
                ->onQueue('whatsapp');
        }

        return count($rows);
    }
}