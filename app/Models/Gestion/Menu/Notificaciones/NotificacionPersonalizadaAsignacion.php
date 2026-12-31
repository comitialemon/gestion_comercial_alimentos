<?php

namespace App\Models\Gestion\Menu\Notificaciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificacionPersonalizadaAsignacion extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'notificaciones_personalizadas_asignaciones';
    protected $primaryKey = 'IdAsignacion';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente', 'IdClienteSucursal', 'IdNotificacionPersonalizadaTipo',
        'TipoDestinatario', 'IdOperador', 'GroupId', 'ActivoInactivo',
    ];

    protected $casts = [
        'ActivoInactivo' => 'boolean',
        'FechaCreacion' => 'datetime',
        'FechaActualizacion' => 'datetime',
    ];

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(
            NotificacionPersonalizadaTipo::class,
            'IdNotificacionPersonalizadaTipo',
            'IdNotificacionPersonalizadaTipo'
        );
    }

    public function scopeActivas($query)
    {
        return $query->where('ActivoInactivo', 1);
    }
}