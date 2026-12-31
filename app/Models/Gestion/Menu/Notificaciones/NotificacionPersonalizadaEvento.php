<?php

namespace App\Models\Gestion\Menu\Notificaciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificacionPersonalizadaEvento extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'notificaciones_personalizadas_eventos';
    protected $primaryKey = 'IdEvento';
    public $timestamps = false;

    protected $fillable = [
        'CodigoEvento', 'Descripcion', 'ActivoInactivo',
    ];

    protected $casts = [
        'ActivoInactivo' => 'boolean',
        'FechaCreacion' => 'datetime',
    ];

    public function tipos(): HasMany
    {
        return $this->hasMany(
            NotificacionPersonalizadaTipo::class,
            'IdEvento',
            'IdEvento'
        );
    }

    public function scopeActivos($query)
    {
        return $query->where('ActivoInactivo', 1);
    }

    public function scopePorCodigo($query, string $codigo)
    {
        return $query->where('CodigoEvento', $codigo);
    }
}