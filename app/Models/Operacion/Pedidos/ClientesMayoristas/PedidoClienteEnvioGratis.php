<?php

namespace App\Models\Operacion\Pedidos\ClientesMayoristas;

use Illuminate\Database\Eloquent\Model;

class PedidoClienteEnvioGratis extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'pedidos_clientes_envios_gratis';
    protected $primaryKey = 'IdEnvioGratis';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente',
        'IdSucursal',
        'IdIdentificador',
        'IdSucursalEntrega', // ✅ NUEVO
        'DiaSemana',
        'ActivoInactivo',
        'IdOperadorInserta',
        'FechaInserta',
        'IdOperadorActualiza',
        'FechaActualiza',
    ];

    protected $casts = [
        'DiaSemana'         => 'integer',
        'ActivoInactivo'    => 'integer',
        'IdSucursalEntrega' => 'integer',
    ];

    // ==================== HELPERS ====================

    public static function dias(): array
    {
        return [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            7 => 'Domingo',
        ];
    }

    /**
     * Devuelve los días gratis activos de un cliente en una sucursal de entrega específica.
     */
    public static function diasGratisDe(int $clienteId, int $sucursalId, int $identificadorId, int $idSucursalEntrega): array
    {
        return self::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdIdentificador', $identificadorId)
            ->where('IdSucursalEntrega', $idSucursalEntrega)
            ->where('ActivoInactivo', 0)
            ->orderBy('DiaSemana')
            ->pluck('DiaSemana')
            ->map(fn ($d) => (int) $d)
            ->toArray();
    }

    /**
     * ¿Un cliente tiene envío gratis un día de la semana específico en esa sucursal de entrega?
     */
    public static function esDiaGratis(int $clienteId, int $sucursalId, int $identificadorId, int $idSucursalEntrega, int $diaSemana): bool
    {
        return self::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdIdentificador', $identificadorId)
            ->where('IdSucursalEntrega', $idSucursalEntrega)
            ->where('DiaSemana', $diaSemana)
            ->where('ActivoInactivo', 0)
            ->exists();
    }

    /**
     * ¿Una fecha cae en día gratis para el cliente en esa sucursal de entrega?
     */
    public static function esFechaGratis(int $clienteId, int $sucursalId, int $identificadorId, int $idSucursalEntrega, $fecha): bool
    {
        if (!$fecha) return false;
        try {
            $carbon = \Carbon\Carbon::parse($fecha);
            $diaSemana = (int) $carbon->format('N');
            return self::esDiaGratis($clienteId, $sucursalId, $identificadorId, $idSucursalEntrega, $diaSemana);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Devuelve un mapa [IdSucursalEntrega => [DiasGratis]] para un cliente.
     */
    public static function mapaDiasPorIdentificadorYSucursales(int $clienteId, int $sucursalId, int $identificadorId, array $idsSucursalesEntrega): array
    {
        if (empty($idsSucursalesEntrega)) return [];

        $items = self::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdIdentificador', $identificadorId)
            ->whereIn('IdSucursalEntrega', $idsSucursalesEntrega)
            ->where('ActivoInactivo', 0)
            ->get();

        $resultado = [];
        foreach ($items as $item) {
            $resultado[$item->IdSucursalEntrega][] = (int) $item->DiaSemana;
        }
        return $resultado;
    }
}