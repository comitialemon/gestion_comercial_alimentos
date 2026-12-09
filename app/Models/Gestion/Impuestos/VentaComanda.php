<?php
// app/Models/Gestion/Impuestos/VentaComanda.php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class VentaComanda extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'impuestos_ventas_comandas';
    protected $primaryKey = 'IdComanda';
    public $timestamps = true;

    protected $fillable = [
        'IdVentas',
        'IdMesa',
        'NumeroMesa',
        'IdMesero',
        'Estado',
        'Notas',
        'FechaPedido',
        'FechaListo',
        'FechaEntrega',
        'IdCliente',
        'IdSucursal',
    ];

    protected $casts = [
        'IdVentas' => 'integer',
        'IdMesa' => 'integer',
        'NumeroMesa' => 'integer',
        'IdMesero' => 'integer',
        'FechaPedido' => 'datetime',
        'FechaListo' => 'datetime',
        'FechaEntrega' => 'datetime',
    ];

    const ESTADO_PENDIENTE = 'pendiente';
    const ESTADO_PREPARANDO = 'preparando';
    const ESTADO_LISTO = 'listo';
    const ESTADO_ENTREGADO = 'entregado';
    const ESTADO_CANCELADO = 'cancelado';

    public function scopePorContexto($query)
    {
        return $query->where('IdCliente', session('cliente_id'))
                     ->where('IdSucursal', session('cliente_sucursal_id'));
    }

    public function scopeActivas($query)
    {
        return $query->whereIn('Estado', [
            self::ESTADO_PENDIENTE,
            self::ESTADO_PREPARANDO,
            self::ESTADO_LISTO,
        ]);
    }

    public function venta()
    {
        return $this->belongsTo(Venta::class, 'IdVentas', 'IdVentas');
    }

    public function mesa()
    {
        return $this->belongsTo(Mesa::class, 'IdMesa', 'IdMesa');
    }

    public function detalles()
    {
        return $this->hasMany(VentaComandaDetalle::class, 'IdComanda', 'IdComanda');
    }
}