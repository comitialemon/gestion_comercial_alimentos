<?php
// app/Models/Gestion/Impuestos/VentaItemEnviado.php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class VentaItemEnviado extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_ventas_items_enviados';
    protected $primaryKey = 'IdItemEnviado';
    public $timestamps = false;

    protected $fillable = [
        'IdDetalleVenta',
        'IdComanda',
    ];

    public function comanda()
    {
        return $this->belongsTo(VentaComanda::class, 'IdComanda', 'IdComanda');
    }
}