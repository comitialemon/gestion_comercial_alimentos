<?php

namespace App\Models\Gestion\Inventario;

use Illuminate\Database\Eloquent\Model;

class PrecioSolicitud extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'inventario_precio_solicitud';
    protected $primaryKey = 'IdSolicitud';
    public $timestamps = false;

    const ESTADO_PENDIENTE = 'pendiente';
    const ESTADO_APROBADA = 'aprobada';
    const ESTADO_RECHAZADA = 'rechazada';
    const ESTADO_CANCELADA = 'cancelada';

    protected $fillable = [
        'IdCliente', 'IdSucursal', 'IdProductoVenta', 'IdOperadorSolicita',
        'Estado', 'Motivo', 'Observacion', 'FechaVigencia', // 👈 Agregado
        'FechaSolicitud', 'IdOperadorActualiza', 'FechaActualiza',
    ];

    protected $casts = [
        'FechaSolicitud' => 'date',
        'FechaActualiza' => 'datetime',
        'FechaVigencia' => 'date', // 👈 Agregado
    ];

    public function detalles()
    {
        return $this->hasMany(PrecioSolicitudDetalle::class, 'IdSolicitud', 'IdSolicitud');
    }

    public function votos()
    {
        return $this->hasMany(PrecioSolicitudVoto::class, 'IdSolicitud', 'IdSolicitud');
    }

    public function producto()
    {
        return $this->belongsTo(ProductoVenta::class, 'IdProductoVenta', 'IdDetalleProducto');
    }

    public function bitacora()
    {
        return $this->hasMany(PrecioBitacora::class, 'IdSolicitud', 'IdSolicitud');
    }
}