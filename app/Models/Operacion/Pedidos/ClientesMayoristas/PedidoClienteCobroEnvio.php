<?php

namespace App\Models\Operacion\Pedidos\ClientesMayoristas;

use Illuminate\Database\Eloquent\Model;

class PedidoClienteCobroEnvio extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'pedidos_clientes_envios_cobro';
    protected $primaryKey = 'IdCobroEnvio';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente',
        'IdSucursal',
        'IdIdentificador',
        'IdSucursalEntrega', // ✅ NUEVO
        'PrecioCobro',
        'ActivoInactivo',
        'IdOperadorInserta',
        'FechaInserta',
        'IdOperadorActualiza',
        'FechaActualiza',
    ];

    protected $casts = [
        'PrecioCobro'       => 'decimal:2',
        'ActivoInactivo'    => 'integer',
        'IdSucursalEntrega' => 'integer',
    ];

    // ==================== SCOPES ====================

    public function scopePorContexto($query, $clienteId = null, $sucursalId = null)
    {
        $clienteId  = $clienteId  ?? session('cliente_id');
        $sucursalId = $sucursalId ?? session('cliente_sucursal_id');

        return $query->where('IdCliente', $clienteId)
                     ->where('IdSucursal', $sucursalId);
    }

    public function scopeActivos($query)
    {
        return $query->where('ActivoInactivo', 0);
    }

    // ==================== HELPERS ====================

    /**
     * Devuelve el monto de cobro configurado para un cliente final en una sucursal de entrega específica.
     */
    public static function montoDe(int $clienteId, int $sucursalId, int $identificadorId, int $idSucursalEntrega): float
    {
        $config = self::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdIdentificador', $identificadorId)
            ->where('IdSucursalEntrega', $idSucursalEntrega)
            ->where('ActivoInactivo', 0)
            ->orderByDesc('IdCobroEnvio')
            ->first();

        return $config ? (float) $config->PrecioCobro : 0.0;
    }

    /**
     * ¿El cliente tiene configurado un monto de cobro > 0 en esa sucursal de entrega?
     */
    public static function tieneCobroConfigurado(int $clienteId, int $sucursalId, int $identificadorId, int $idSucursalEntrega): bool
    {
        return self::montoDe($clienteId, $sucursalId, $identificadorId, $idSucursalEntrega) > 0;
    }

    /**
     * Devuelve un mapa [IdSucursalEntrega => PrecioCobro] para un cliente.
     */
    public static function mapaPorIdentificadorYSucursales(int $clienteId, int $sucursalId, int $identificadorId, array $idsSucursalesEntrega): array
    {
        if (empty($idsSucursalesEntrega)) return [];

        return self::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdIdentificador', $identificadorId)
            ->whereIn('IdSucursalEntrega', $idsSucursalesEntrega)
            ->where('ActivoInactivo', 0)
            ->orderByDesc('IdCobroEnvio')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->IdSucursalEntrega => (float) $item->PrecioCobro];
            })
            ->toArray();
    }
}