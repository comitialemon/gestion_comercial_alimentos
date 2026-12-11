<?php

namespace App\Models\Gestion\Inventario;

use Illuminate\Database\Eloquent\Model;

class PrecioSolicitudVoto extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'inventario_precio_solicitud_voto';
    protected $primaryKey = 'IdVoto';
    public $timestamps = false;

    const ESTADO_PENDIENTE = 'pendiente';
    const ESTADO_APROBADO = 'aprobado';
    const ESTADO_RECHAZADO = 'rechazado';

    protected $fillable = [
        'IdSolicitud', 'IdOperadorAprobador', 'Estado', 'Comentario', 'FechaVoto',
    ];

    protected $casts = [
        'FechaVoto' => 'datetime',
    ];

    public function solicitud()
    {
        return $this->belongsTo(PrecioSolicitud::class, 'IdSolicitud', 'IdSolicitud');
    }

    public function aprobador()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Operador::class, 'IdOperadorAprobador', 'IdOperador');
    }
}