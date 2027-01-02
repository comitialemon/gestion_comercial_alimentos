<?php

namespace App\Models\Operacion\Pedidos\ClientesMayoristas;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class PedidoClienteContrato extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'pedidos_clientes_contrato';
    protected $primaryKey = 'IdContrato';
    public $timestamps = false;

    public const ESTADO_VIGENTE   = 'VIGENTE';
    public const ESTADO_VENCIDO   = 'VENCIDO';
    public const ESTADO_CANCELADO = 'CANCELADO';

    protected $fillable = [
        'IdCliente',
        'IdIdentificador',
        'NumeroContrato',
        'FechaInicio',
        'FechaFin',
        'Estado',
        'Observaciones',
        'MotivoCancelacion',
        'FechaCancelacion',
        'IdOperadorInserta',
        'FechaInserta',
        'IdOperadorActualiza',
        'FechaActualiza',
    ];

    protected $casts = [
        'FechaInicio'      => 'date',
        'FechaFin'         => 'date',
        'FechaCancelacion' => 'datetime',
        'FechaInserta'     => 'datetime',
        'FechaActualiza'   => 'datetime',
    ];

    // ==================== RELACIONES ====================

    public function cliente()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Cliente::class, 'IdCliente', 'IdCliente');
    }

    public function identificador()
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Identificador::class, 'IdIdentificador', 'IdIdentificador');
    }

    // ==================== SCOPES ====================

    public function scopeVigentes($query)
    {
        return $query->where('Estado', self::ESTADO_VIGENTE);
    }

    public function scopePorCliente($query, $idCliente)
    {
        return $query->where('IdCliente', $idCliente);
    }

    public function scopePorIdentificador($query, $idIdentificador)
    {
        return $query->where('IdIdentificador', $idIdentificador);
    }

    public function scopeEnRangoFecha($query, $fecha = null)
    {
        $fecha = $fecha ? Carbon::parse($fecha) : Carbon::today();
        return $query->where('FechaInicio', '<=', $fecha)
                     ->where('FechaFin', '>=', $fecha);
    }

    // ==================== HELPERS ====================

    public function estaVigenteHoy(): bool
    {
        if ($this->Estado !== self::ESTADO_VIGENTE) return false;

        $hoy = Carbon::today();
        return $this->FechaInicio <= $hoy && $this->FechaFin >= $hoy;
    }

    public function debeMarcarseVencido(): bool
    {
        return $this->Estado === self::ESTADO_VIGENTE
            && $this->FechaFin < Carbon::today();
    }

    // ==================== ESTÁTICOS ====================

    /**
     * Contrato vigente actual para cliente + identificador.
     * Auto-corrige: si encuentra uno VIGENTE con FechaFin pasada, lo marca VENCIDO.
     */
    public static function vigenteActual(int $idCliente, int $idIdentificador): ?self
    {
        \Log::info('🔍 vigenteActual consultando', [
            'IdCliente'       => $idCliente,
            'IdIdentificador' => $idIdentificador,
        ]);

        // Traer TODOS los contratos VIGENTE de esa persona en esa empresa
        $contratos = self::porCliente($idCliente)
            ->porIdentificador($idIdentificador)
            ->vigentes()
            ->orderByDesc('FechaInicio')
            ->get();

        \Log::info('🔍 vigenteActual contratos encontrados', [
            'cantidad' => $contratos->count(),
            'contratos' => $contratos->map(fn($c) => [
                'IdContrato'  => $c->IdContrato,
                'FechaInicio' => $c->FechaInicio?->format('Y-m-d'),
                'FechaFin'    => $c->FechaFin?->format('Y-m-d'),
                'Estado'      => $c->Estado,
            ])->toArray(),
        ]);

        if ($contratos->isEmpty()) {
            return null;
        }

        // Buscar el primero que esté vigente HOY
        foreach ($contratos as $contrato) {
            if ($contrato->debeMarcarseVencido()) {
                $contrato->update([
                    'Estado'         => self::ESTADO_VENCIDO,
                    'FechaActualiza' => now(),
                ]);
                continue;
            }

            if ($contrato->estaVigenteHoy()) {
                return $contrato;
            }
        }

        return null;
    }

    public static function tieneContratoVigente(int $idCliente, int $idIdentificador): bool
    {
        return self::vigenteActual($idCliente, $idIdentificador) !== null;
    }

    /**
     * Marca VENCIDO cualquier contrato VIGENTE anterior del mismo cliente + identificador.
     * Se usa al crear un contrato nuevo.
     */
    public static function vencerVigentesAnteriores(int $idCliente, int $idIdentificador, ?int $idOperadorActualiza = null): void
    {
        self::porCliente($idCliente)
            ->porIdentificador($idIdentificador)
            ->vigentes()
            ->update([
                'Estado'              => self::ESTADO_VENCIDO,
                'IdOperadorActualiza' => $idOperadorActualiza,
                'FechaActualiza'      => now(),
            ]);
    }
}