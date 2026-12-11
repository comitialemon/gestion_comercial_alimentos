<?php

namespace App\Models\Gestion\Inventario;

use Illuminate\Database\Eloquent\Model;

class PrecioSolicitudDetalle extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'inventario_precio_solicitud_detalle';
    protected $primaryKey = 'IdSolicitudDetalle';
    public $timestamps = false;

    const TIPO_BASE = 'BASE';
    const TIPO_SUCURSAL = 'SUCURSAL';
    const TIPO_MAYORISTA = 'MAYORISTA';

    const ACCION_ACTUALIZAR = 'ACTUALIZAR';
    const ACCION_CREAR = 'CREAR';

    protected $fillable = [
        'IdSolicitud', 'TipoPrecio', 'IdSucursalAfectada', 'IdIdentificadorAfectado',
        'PrecioAnterior', 'PrecioNuevo', 'Accion',
    ];

    protected $casts = [
        'PrecioAnterior' => 'decimal:2',
        'PrecioNuevo' => 'decimal:2',
    ];

    public function solicitud()
    {
        return $this->belongsTo(PrecioSolicitud::class, 'IdSolicitud', 'IdSolicitud');
    }

    public function sucursalAfectada()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\ClienteSucursal::class, 'IdSucursalAfectada', 'IdClienteSucursal');
    }

    public function comisionistaAfectado()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Identificador::class, 'IdIdentificadorAfectado', 'IdIdentificador');
    }
}