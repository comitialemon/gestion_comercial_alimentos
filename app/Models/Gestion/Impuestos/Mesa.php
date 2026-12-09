<?php
// app/Models/Gestion/Impuestos/Mesa.php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class Mesa extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_mesas';
    protected $primaryKey = 'IdMesa';
    public $timestamps = true;

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $fillable = [
        'Numero',
        'Nombre',
        'IdZona',
        'IdComisionista',
        'Capacidad',
        'Estado',
        'IdVentaActiva',
        'IdCliente',
        'IdSucursal',
        'Activo',
        'Orden',
    ];

    protected $casts = [
        'Numero' => 'integer',
        'Capacidad' => 'integer',
        'IdVentaActiva' => 'integer',
        'IdComisionista' => 'integer',
        'Activo' => 'boolean',
        'Orden' => 'integer',
    ];

    const ESTADO_LIBRE = 'libre';
    const ESTADO_OCUPADA = 'ocupada';
    const ESTADO_POR_COBRAR = 'por_cobrar';

    public function scopePorContexto($query)
    {
        return $query->where('IdCliente', session('cliente_id'))
                     ->where('IdSucursal', session('cliente_sucursal_id'));
    }

    public function scopeActivas($query)
    {
        return $query->where('Activo', 1);
    }

    public function zona()
    {
        return $this->belongsTo(MesaZona::class, 'IdZona', 'IdZona');
    }

    public function comisionista()
    {
        return $this->belongsTo(Comisionista::class, 'IdComisionista', 'IdComisionista');
    }

    public function ventaActiva()
    {
        return $this->belongsTo(Venta::class, 'IdVentaActiva', 'IdVentas');
    }

    public function estaOcupada(): bool
    {
        return $this->Estado !== self::ESTADO_LIBRE && $this->IdVentaActiva;
    }
}