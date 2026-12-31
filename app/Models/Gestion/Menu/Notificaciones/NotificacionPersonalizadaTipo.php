<?php

namespace App\Models\Gestion\Menu\Notificaciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificacionPersonalizadaTipo extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'notificaciones_personalizadas_tipos';
    protected $primaryKey = 'IdNotificacionPersonalizadaTipo';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente', 'IdClienteSucursal', 'IdEvento', 'Codigo', 'Nombre', 'Descripcion',
        'Modulo', 'Icono', 'Color', 'PlantillaWpp', 'ActivoInactivo',
    ];

    protected $casts = [
        'ActivoInactivo' => 'boolean',
        'FechaCreacion' => 'datetime',
        'FechaActualizacion' => 'datetime',
    ];

    public function evento(): BelongsTo
    {
        return $this->belongsTo(
            NotificacionPersonalizadaEvento::class,
            'IdEvento',
            'IdEvento'
        );
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(
            NotificacionPersonalizadaAsignacion::class,
            'IdNotificacionPersonalizadaTipo',
            'IdNotificacionPersonalizadaTipo'
        );
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(
            NotificacionPersonalizada::class,
            'IdNotificacionPersonalizadaTipo',
            'IdNotificacionPersonalizadaTipo'
        );
    }

    public function scopeActivos($query)
    {
        return $query->where('ActivoInactivo', 1);
    }
}