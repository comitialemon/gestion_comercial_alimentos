<?php
// app/Models/Gestion/Impuestos/VentaFacturacionExterna.php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class VentaFacturacionExterna extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_ventas_facturacion_externa';
    protected $primaryKey = 'IdFacturacion';
    public $timestamps = true;

    protected $fillable = [
        'IdVentas',
        'NumeroFactura',
        'IdOperadorFactura',
        'FechaFactura',
        'IdCliente',
        'IdSucursal',
    ];

    protected $casts = [
        'IdVentas' => 'integer',
        'IdOperadorFactura' => 'integer',
        'FechaFactura' => 'datetime',
    ];

    public function scopePorContexto($query)
    {
        return $query->where('IdCliente', session('cliente_id'))
                     ->where('IdSucursal', session('cliente_sucursal_id'));
    }

    public function venta()
    {
        return $this->belongsTo(Venta::class, 'IdVentas', 'IdVentas');
    }
}