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
        'PrecioCobro',
        'ActivoInactivo',
        'IdOperadorInserta',
        'FechaInserta',
        'IdOperadorActualiza',
        'FechaActualiza',
    ];

    protected $casts = [
        'PrecioCobro'    => 'decimal:2',
        'ActivoInactivo' => 'integer',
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
     * Devuelve el monto de cobro configurado para un cliente final.
     * Si no existe o está inactivo, devuelve 0.0 (gratis).
     */
    public static function montoDe(int $clienteId, int $sucursalId, int $identificadorId): float
    {
        $config = self::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdIdentificador', $identificadorId)
            ->where('ActivoInactivo', 0)
            ->orderByDesc('IdCobroEnvio')
            ->first();

        return $config ? (float) $config->PrecioCobro : 0.0;
    }

    /**
     * ¿El cliente tiene configurado un monto de cobro > 0?
     */
    public static function tieneCobroConfigurado(int $clienteId, int $sucursalId, int $identificadorId): bool
    {
        return self::montoDe($clienteId, $sucursalId, $identificadorId) > 0;
    }

    /**
     * Devuelve un mapa [IdIdentificador => PrecioCobro] para varios clientes.
     * Útil para listados masivos.
     */
    public static function mapaPorIdentificadores(int $clienteId, int $sucursalId, array $idsIdentificadores): array
    {
        if (empty($idsIdentificadores)) return [];

        return self::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->whereIn('IdIdentificador', $idsIdentificadores)
            ->where('ActivoInactivo', 0)
            ->orderByDesc('IdCobroEnvio')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->IdIdentificador => (float) $item->PrecioCobro];
            })
            ->toArray();
    }
}