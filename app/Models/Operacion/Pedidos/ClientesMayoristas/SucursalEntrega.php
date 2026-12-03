<?php

namespace App\Models\Operacion\Pedidos\ClientesMayoristas;

use Illuminate\Database\Eloquent\Model;

class SucursalEntrega extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'pedidos_clientes_sucursales_entrega';
    protected $primaryKey = 'IdSucursalEntrega';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente',
        'IdSucursal',
        'IdOperador',
        'Nombre',
        'Direccion',
        'Ubicacion',
        'ActivoInactivo',
        'IdOperadorInserta',
        'FechaInserta',
        'IdOperadorActualiza',
        'FechaActualiza',
    ];

    protected $casts = [
        'IdSucursalEntrega' => 'integer',
        'IdCliente'         => 'integer',
        'IdSucursal'        => 'integer',
        'IdOperador'        => 'integer',
        'ActivoInactivo'    => 'integer',
        'FechaInserta'      => 'datetime',
        'FechaActualiza'    => 'datetime',
    ];

    // ============================================================
    // SCOPES
    // ============================================================

    public function scopePorContexto($query, $clienteId = null, $sucursalId = null)
    {
        $clienteId  = $clienteId  ?? session('cliente_id');
        $sucursalId = $sucursalId ?? session('cliente_sucursal_id');

        return $query->where('IdCliente', $clienteId)
                     ->where('IdSucursal', $sucursalId);
    }

    public function scopeDelOperador($query, $operadorId = null)
    {
        $operadorId = $operadorId ?? session('operador_id');

        return $query->where('IdOperador', $operadorId);
    }

    public function scopeActivas($query)
    {
        return $query->where('ActivoInactivo', 1);
    }

    // ============================================================
    // HELPERS
    // ============================================================

    public static function listarDelOperador($operadorId = null, $soloActivas = true)
    {
        $query = static::porContexto()
            ->delOperador($operadorId)
            ->orderBy('Nombre');

        if ($soloActivas) {
            $query->activas();
        }

        return $query->get();
    }

    public static function perteneceAlOperador($idSucursalEntrega, $operadorId = null)
    {
        return static::porContexto()
            ->delOperador($operadorId)
            ->where('IdSucursalEntrega', $idSucursalEntrega)
            ->exists();
    }
}