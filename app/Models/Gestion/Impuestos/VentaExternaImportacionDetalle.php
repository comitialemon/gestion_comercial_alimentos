<?php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class VentaExternaImportacionDetalle extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_ventas_externas_importacion_detalle';
    protected $primaryKey = 'IdDetalle';
    public $timestamps = false;

    protected $fillable = [
        'IdImportacion',
        'IdProductoDetalle',
        'Porcion',
        'CantidadTotal',
        'DescripcionProductoDetalle',
    ];

    public function importacion()
    {
        return $this->belongsTo(VentaExternaImportacion::class, 'IdImportacion', 'IdImportacion');
    }

    public function productoDetalle()
    {
        return $this->belongsTo(
            \App\Models\Gestion\Inventario\ProductoDetalle::class,
            'IdProductoDetalle',
            'IdProducto'
        );
    }
}