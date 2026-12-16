<?php

namespace App\Models\Gestion\Inventario;

use Illuminate\Database\Eloquent\Model;

class ProductoHorneadoMovimiento extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'inventario_producto_horneado_movimiento';
    protected $primaryKey = 'IdMovimiento';
    public $timestamps = false;

    // 🔥 Constantes para el campo Tipo
    const TIPO_PRODUCCION = 'PRODUCCION';
    const TIPO_VENTA = 'VENTA';
    const TIPO_AJUSTE = 'AJUSTE';
    const TIPO_MERMA = 'MERMA';
    const TIPO_REINICIO_DIA = 'REINICIO_DIA';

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