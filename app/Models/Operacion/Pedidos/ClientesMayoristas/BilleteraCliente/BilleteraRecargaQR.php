<?php

namespace App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class BilleteraRecargaQR extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'operacion_pedidos_operadores_billeteras_recargas_qr';
    protected $primaryKey = 'IdRecargasQRBilleteras';
    public $timestamps = false;

    protected $fillable = [
        'IdBilletera', 'IdOperador', 'IdCliente', 'IdSucursal',
        'IdCredencial', 'CodigoBanco', 'QrId', 'TransactionId', 'BranchCode',
        'Moneda', 'Monto', 'MontoPagado', 'MonedaPagada',
        'Estado', 'StatusQRCodeBanco', 'Descripcion',
        'FechaVencimiento', 'FechaCreacion', 'FechaPago', 'FechaAnulacion',
        'FechaExpiracion', 'FechaUltimaActualizacion',
        'IdOperadorIngresa', 'IdOperadorActualiza',
        'DatosGeneracion', 'DatosPago',
        'Conciliado', 'FechaConciliacion', 'ObservacionConciliacion',
        'IntentosConsulta', 'UltimoError', 'ObservacionAnulacion',
        'IdMovimientoBilletera',
    ];

    protected $casts = [
        'Monto' => 'decimal:2',
        'MontoPagado' => 'decimal:2',
        'StatusQRCodeBanco' => 'integer',
        'Conciliado' => 'boolean',
        'IntentosConsulta' => 'integer',
        'FechaVencimiento' => 'date',
        'FechaCreacion' => 'datetime',
        'FechaPago' => 'datetime',
        'FechaAnulacion' => 'datetime',
        'FechaExpiracion' => 'datetime',
        'FechaUltimaActualizacion' => 'datetime',
        'FechaConciliacion' => 'datetime',
        'DatosGeneracion' => 'array',
        'DatosPago' => 'array',
    ];

    // ============================================================
    // RELACIONES
    // ============================================================

    public function billetera(): BelongsTo
    {
        return $this->belongsTo(BilleteraOperador::class, 'IdBilletera', 'IdBilletera');
    }

    public function operador(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Operador::class, 'IdOperador', 'IdOperador');
    }

    public function operadorIngresa(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Operador::class, 'IdOperadorIngresa', 'IdOperador');
    }

    public function operadorActualiza(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Gestion\Todos\Operador::class, 'IdOperadorActualiza', 'IdOperador');
    }

    public function credencial(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Gestion\Banco\BancoCredencial::class, 'IdCredencial', 'IdCredencial');
    }

    public function movimientoBilletera(): BelongsTo
    {
        return $this->belongsTo(BilleteraMovimiento::class, 'IdMovimientoBilletera', 'IdMovimiento');
    }

    // ============================================================
    // SCOPES
    // ============================================================

    public function scopePorBilletera($query, int $idBilletera)
    {
        return $query->where('IdBilletera', $idBilletera);
    }

    public function scopePorContexto($query)
    {
        return $query->where('IdCliente', session('cliente_id'))
            ->where('IdSucursal', session('cliente_sucursal_id'));
    }

    public function scopePendientes($query)
    {
        return $query->where('Estado', 'PENDIENTE');
    }

    public function scopePagados($query)
    {
        return $query->where('Estado', 'PAGADO');
    }

    // ============================================================
    // HELPERS DE ESTADO
    // ============================================================

    public function estaPendiente(): bool
    {
        return $this->Estado === 'PENDIENTE';
    }

    public function estaPagado(): bool
    {
        return $this->Estado === 'PAGADO';
    }

    public function estaAnulado(): bool
    {
        return $this->Estado === 'ANULADO';
    }

    public function estaExpirado(): bool
    {
        return $this->Estado === 'EXPIRADO';
    }

    public function haExpirado(): bool
    {
        if (!$this->FechaCreacion) return false;
        return $this->FechaCreacion->copy()->addMinutes(15)->isPast();
    }

    public function segundosRestantes(): int
    {
        if (!$this->FechaCreacion) return 0;
        $expira = $this->FechaCreacion->copy()->addMinutes(15);
        $restantes = now()->diffInSeconds($expira, false);
        return max(0, (int) $restantes);
    }

    // ============================================================
    // ACREDITAR EN BILLETERA (idempotente y con lock)
    // ============================================================

    /**
     * Marca la recarga como PAGADA y acredita el saldo en la billetera.
     * Todo en una sola transacción con lockForUpdate.
     * Si ya está PAGADA, no hace nada y devuelve false (idempotente).
     *
     * @return bool true si acreditó, false si ya estaba pagada
     * @throws \Exception
     */
    public function acreditarEnBilletera(?array $datosPagoBanco = null): bool
    {
        return DB::connection('mysql_gestion_comercial_alimentos')
            ->transaction(function () use ($datosPagoBanco) {

                $recarga = self::where('IdRecargasQRBilleteras', $this->IdRecargasQRBilleteras)
                    ->lockForUpdate()
                    ->first();

                if (!$recarga) {
                    throw new \Exception('Recarga QR no encontrada.');
                }

                // 🔒 Candado de idempotencia: si ya está PAGADO, no acreditar de nuevo
                if ($recarga->Estado === 'PAGADO') {
                    return false;
                }

                if ($recarga->Estado === 'ANULADO') {
                    throw new \Exception('No se puede acreditar una recarga anulada.');
                }

                $billetera = BilleteraOperador::where('IdBilletera', $recarga->IdBilletera)
                    ->lockForUpdate()
                    ->first();

                if (!$billetera) {
                    throw new \Exception('Billetera no encontrada.');
                }

                if (!$billetera->estaActiva()) {
                    throw new \Exception('La billetera está inactiva. No se puede acreditar la recarga.');
                }

                $monto = round((float) ($recarga->MontoPagado ?? $recarga->Monto), 2);

                if ($monto <= 0) {
                    throw new \Exception('El monto a acreditar debe ser mayor a cero.');
                }

                // Crear movimiento en la billetera (ABONO con origen QR_BANCO)
                $movimiento = $billetera->cargarSaldo(
                    $monto,
                    "Recarga por QR - {$recarga->CodigoBanco}",
                    'QR_BANCO',
                    $recarga->QrId,
                    "TransactionId: {$recarga->TransactionId}",
                    $recarga->IdOperador
                );

                // Marcar recarga como PAGADA
                $recarga->update([
                    'Estado' => 'PAGADO',
                    'StatusQRCodeBanco' => 1,
                    'MontoPagado' => $monto,
                    'FechaPago' => now(),
                    'FechaUltimaActualizacion' => now(),
                    'IdMovimientoBilletera' => $movimiento->IdMovimiento,
                    'DatosPago' => $datosPagoBanco ?? $recarga->DatosPago,
                ]);

                $this->refresh();

                return true;
            });
    }

    /**
     * Anular la recarga (si el operador o el sistema deciden cancelarla)
     */
    public function anular(?string $motivo = null, ?int $idOperadorActualiza = null): bool
    {
        if ($this->Estado === 'PAGADO') {
            throw new \Exception('No se puede anular una recarga ya pagada.');
        }
        if ($this->Estado === 'ANULADO') {
            return false;
        }

        $this->update([
            'Estado' => 'ANULADO',
            'StatusQRCodeBanco' => 9,
            'FechaAnulacion' => now(),
            'FechaUltimaActualizacion' => now(),
            'ObservacionAnulacion' => $motivo,
            'IdOperadorActualiza' => $idOperadorActualiza,
        ]);

        return true;
    }

    /**
     * Marcar como expirada si pasaron 15 min sin pago
     */
    public function marcarExpirada(): bool
    {
        if ($this->Estado !== 'PENDIENTE' || !$this->haExpirado()) {
            return false;
        }

        $this->update([
            'Estado' => 'EXPIRADO',
            'FechaExpiracion' => now(),
            'FechaUltimaActualizacion' => now(),
        ]);

        return true;
    }
}