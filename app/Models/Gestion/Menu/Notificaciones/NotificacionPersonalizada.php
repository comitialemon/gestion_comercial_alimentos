<?php

namespace App\Models\Gestion\Menu\Notificaciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class NotificacionPersonalizada extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'notificaciones_personalizadas';
    protected $primaryKey = 'IdNotificacionPersonalizada';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente', 'IdClienteSucursal', 'IdNotificacionPersonalizadaTipo',
        'TipoDestinatario', 'IdOperadorDestino', 'GroupIdDestino',
        'Titulo', 'Mensaje', 'Url', 'PayloadJson',
        'EntidadTipo', 'EntidadId',
        'Leida', 'FechaLeida',
        'WppEnviado', 'WppFechaEnvio', 'WppError', 'WppIntentos',
        'WppMessageId', 'WppNumeroDestino',
        'ActivoInactivo',
    ];

    protected $casts = [
        'Leida' => 'boolean',
        'WppEnviado' => 'boolean',
        'WppIntentos' => 'integer',
        'ActivoInactivo' => 'boolean',
        'FechaCreacion' => 'datetime',
        'FechaLeida' => 'datetime',
        'WppFechaEnvio' => 'datetime',
    ];

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(
            NotificacionPersonalizadaTipo::class,
            'IdNotificacionPersonalizadaTipo',
            'IdNotificacionPersonalizadaTipo'
        );
    }

    public function scopeNoLeidas(Builder $q): Builder
    {
        return $q->where('Leida', 0)->where('ActivoInactivo', 1);
    }

    public function scopeParaOperador(Builder $q, int $operadorId): Builder
    {
        return $q->where('IdOperadorDestino', $operadorId);
    }

    public function scopeWppPendientes(Builder $q, int $maxIntentos = 3): Builder
    {
        return $q->where('WppEnviado', 0)
                 ->where('WppIntentos', '<', $maxIntentos)
                 ->where('ActivoInactivo', 1);
    }

    public function scopePorEntidad(Builder $q, string $tipo, int $id): Builder
    {
        return $q->where('EntidadTipo', $tipo)->where('EntidadId', $id);
    }

    public function marcarLeida(): void
    {
        if (!$this->Leida) {
            $this->update(['Leida' => 1, 'FechaLeida' => now()]);
        }
    }
}