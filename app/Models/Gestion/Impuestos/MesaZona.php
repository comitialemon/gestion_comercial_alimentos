<?php
// app/Models/Gestion/Impuestos/MesaZona.php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class MesaZona extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_mesas_zonas';
    protected $primaryKey = 'IdZona';
    public $timestamps = true;

    // ❌ QUITA estas 2 líneas:
    // const CREATED_AT = 'CreatedAt';
    // const UPDATED_AT = 'UpdatedAt';

    protected $fillable = [
        'Nombre',
        'Color',
        'Orden',
        'Activo',
        'IdCliente',
        'IdSucursal',
    ];

    protected $casts = [
        'Orden' => 'integer',
        'Activo' => 'boolean',
    ];

    public function scopePorContexto($query)
    {
        return $query->where('IdCliente', session('cliente_id'))
                     ->where('IdSucursal', session('cliente_sucursal_id'));
    }

    public function scopeActivas($query)
    {
        return $query->where('Activo', 1);
    }

    public function mesas()
    {
        return $this->hasMany(Mesa::class, 'IdZona', 'IdZona');
    }
}