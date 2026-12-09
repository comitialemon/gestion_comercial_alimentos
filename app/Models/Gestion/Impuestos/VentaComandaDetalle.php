<?php
// app/Models/Gestion/Impuestos/VentaComandaDetalle.php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class VentaComandaDetalle extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_ventas_comandas_detalle';
    protected $primaryKey = 'IdComandaDetalle';
    public $timestamps = false;

    protected $fillable = [
        'IdComanda',
        'IdDetalleVenta',
        'IdProducto',
        'NombreProducto',
        'Unidades',
        'PrecioUnitario',
        'Personalizacion',
        'Notas',
    ];

    protected $casts = [
        'Unidades' => 'float',
        'PrecioUnitario' => 'float',
    ];

    public function comanda()
    {
        return $this->belongsTo(VentaComanda::class, 'IdComanda', 'IdComanda');
    }
}