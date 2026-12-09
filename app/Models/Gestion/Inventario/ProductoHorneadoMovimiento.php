<?php

namespace App\Models\Gestion\Inventario;

use Illuminate\Database\Eloquent\Model;

class ProductoHorneadoMovimiento extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'inventario_producto_horneado_movimiento';
    protected $primaryKey = 'IdMovimiento';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente', 'IdSucursal', 'IdProductoVendible',
        'Tipo', 'Unidades', 'SaldoResultante',
        'IdDocumento', 'Glosa', 'IdFecha', 'FechaHora', 'IdOperador',
    ];

    protected $casts = [
        'Unidades' => 'decimal:3',
        'SaldoResultante' => 'decimal:3',
    ];
}