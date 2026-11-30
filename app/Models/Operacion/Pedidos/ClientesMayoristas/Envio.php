<?php

namespace App\Models\Operacion\Pedidos\ClientesMayoristas;

use Illuminate\Database\Eloquent\Model;

class Envio extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'pedidos_clientes_envios';
    protected $primaryKey = 'IdEnvio';
    public $timestamps = false;

    protected $fillable = [
        'IdPedidoCliente',
        'IdTransportadora',
        'NumeroGuia',
        'CostoEnvio',
        'FechaEnvio',
        'IdFechaEnvio',        // ✅ NUEVO
        'FechaEntregaReal',
        'IdOperadorDespacha',
        'Observaciones',
        'ActivoInactivo',      // ✅ NUEVO: 1=cerrado, 0=editable
        'IdOperadorEdita',     // ✅ NUEVO
        'FechaEdita',          // ✅ NUEVO
    ];

    protected $casts = [
        'FechaEnvio'       => 'datetime',
        'FechaEntregaReal' => 'datetime',
        'CostoEnvio'       => 'decimal:2',
        'IdFechaEnvio'     => 'integer',
        'ActivoInactivo'   => 'integer',
        'IdOperadorEdita'  => 'integer',
        'FechaEdita'       => 'datetime',
    ];

    // ==================== RELACIONES ====================

    public function pedido()
    {
        return $this->belongsTo(PedidoCliente::class, 'IdPedidoCliente', 'IdPedidoCliente');
    }

    public function transportadora()
    {
        return $this->belongsTo(Transportadora::class, 'IdTransportadora', 'IdTransportadora');
    }

    // ✅ NUEVA relación: fecha del envío (tabla todos_fecha)
    public function fechaEnvio()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Fecha::class, 'IdFechaEnvio', 'IdFecha');
    }

    // ==================== HELPERS ====================

    /**
     * ¿El envío es editable?
     */
    public function esEditable(): bool
    {
        return (int) $this->ActivoInactivo === 0;
    }

    /**
     * Bloquear/cerrar edición.
     */
    public function cerrar(int $operadorId): void
    {
        $this->update([
            'ActivoInactivo' => 1,
            'IdOperadorEdita' => $operadorId,
            'FechaEdita' => now(),
        ]);
    }

    /**
     * Abrir edición (solo el que despachó o un admin).
     */
    public function abrir(int $operadorId): void
    {
        $this->update([
            'ActivoInactivo' => 0,
            'IdOperadorEdita' => $operadorId,
            'FechaEdita' => now(),
        ]);
    }
        /**
     * Obtiene o crea el IdFecha para una fecha YMD dada.
     * Uso: Envio::obtenerOCrearIdFecha('2026-11-11')
     */
    public static function obtenerOCrearIdFecha(string $fechaYMD): ?int
    {
        if (!$fechaYMD) return null;

        try {
            $fecha = \Carbon\Carbon::parse($fechaYMD)->toDateString();

            // Buscar
            $fila = \DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_fecha')
                ->where('Fecha', $fecha)
                ->first(['IdFecha']);

            if ($fila) return (int) $fila->IdFecha;

            // Crear
            $id = \DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_fecha')
                ->insertGetId([
                    'Fecha' => $fecha,
                    'ActivoInactivo' => 0,
                    'CierreSucursal' => 0,
                    'CierrePermanente' => 0,
                ]);

            return (int) $id;
        } catch (\Exception $e) {
            \Log::error('Error al obtener/crear IdFecha: ' . $e->getMessage());
            return null;
        }
    }
}