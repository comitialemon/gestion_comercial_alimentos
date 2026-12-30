<?php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class VentaExternaProductoConfig extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_ventas_externas_productos';
    protected $primaryKey = 'IdConfiguracion';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente',
        'IdProductoDetalle',
        'ActivoInactivo',
        'IdOperadorConfigura',
        'FechaConfigura',
        'IdOperadorActualiza',
        'FechaActualiza',
    ];

    public function productoDetalle()
    {
        return $this->belongsTo(
            \App\Models\Gestion\Inventario\ProductoDetalle::class,
            'IdProductoDetalle',
            'IdProducto'
        );
    }

    /**
     * Scope: seleccionados activos de un cliente
     */
    public function scopeActivosDeCliente($query, $clienteId)
    {
        return $query->where('IdCliente', $clienteId)
                     ->where('ActivoInactivo', 0);
    }
}