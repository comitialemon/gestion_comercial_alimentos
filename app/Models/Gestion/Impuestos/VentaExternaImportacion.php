<?php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class VentaExternaImportacion extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_ventas_externas_importacion';
    protected $primaryKey = 'IdImportacion';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente',
        'IdClienteSucursal',
        'IdTurno',
        'TurnoNombre',
        'Gestion',
        'Sucursal',
        'Turno',
        'TipoVenta',
        'NroFactura',
        'Fecha',
        'HoraMinuto',
        'GrupoMinuto',
        'CodigoProducto',
        'NombreProducto',
        'Cantidad',
        'PrecioNeto',
        'CantidadPesoPresentacion',
        'ArchivoOrigen',
        'IdOperadorImporta',
        'FechaImportacion',
        'IdProductoMapeado',
        'ProductoEncontrado',
        'DescripcionMapeada',
    ];

    public function turno()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Turno::class, 'IdTurno', 'IdTurno');
    }

    public function sucursal()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\ClienteSucursal::class, 'IdClienteSucursal', 'IdClienteSucursal');
    }
    // Relación con el producto encontrado
    public function productoMapeado()
    {
        return $this->belongsTo(
            \App\Models\Gestion\Inventario\ProductoVenta::class,
            'IdProductoMapeado',
            'IdDetalleProducto'
        );
    }
}