<?php

namespace App\Models\Gestion\Inventario;

use Illuminate\Database\Eloquent\Model;

class PrecioBitacora extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'inventario_precio_bitacora';
    protected $primaryKey = 'IdBitacora';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente', 'IdSucursal', 'IdProductoVenta', 'TipoPrecio',
        'IdSucursalAfectada', 'IdIdentificadorAfectado',
        'PrecioAnterior', 'PrecioNuevo', 'Accion',
        'IdSolicitud', 'IdOperadorSolicita', 'IdOperadorAprueba', 
        'FechaVigencia', // 👈 Agregado
        'FechaAplicado',
    ];

    protected $casts = [
        'PrecioAnterior' => 'decimal:2',
        'PrecioNuevo' => 'decimal:2',
        'FechaAplicado' => 'datetime',
        'FechaVigencia' => 'date', // 👈 Agregado
    ];

    public function producto()
    {
        return $this->belongsTo(ProductoVenta::class, 'IdProductoVenta', 'IdDetalleProducto');
    }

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

    public function operadorSolicita()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Operador::class, 'IdOperadorSolicita', 'IdOperador');
    }

    public function operadorAprueba()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Operador::class, 'IdOperadorAprueba', 'IdOperador');
    }
}