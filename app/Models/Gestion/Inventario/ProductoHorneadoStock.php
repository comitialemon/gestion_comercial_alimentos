<?php

namespace App\Models\Gestion\Inventario;

use Illuminate\Database\Eloquent\Model;

class ProductoHorneadoStock extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'inventario_producto_horneado_stock';
    protected $primaryKey = 'IdStockHorneado';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente', 'IdSucursal', 'IdProductoVendible',
        'CantidadDisponible', 'FechaActualiza', 'IdOperadorActualiza',
    ];

    protected $casts = [
        'CantidadDisponible' => 'decimal:3',
    ];
}