<?php

namespace App\Models\Gestion\Todos;

use Illuminate\Database\Eloquent\Model;

class Turno extends Model
{
    protected $connection = 'mysql_gestion_comercial_alimentos';
    protected $table = 'todos_turno';
    protected $primaryKey = 'IdTurno';
    public $timestamps = false;

    protected $fillable = [
        'IdCliente',
        'IdSucursal',
        'Nombre',
        'HoraInicio',
        'HoraFin',
        'ActivoInactivo',
    ];

    // ==================== RELACIONES ====================

    /**
     * Empresa a la que pertenece este turno
     */
    public function empresa()
    {
        return $this->belongsTo(Cliente::class, 'IdCliente', 'IdCliente');
    }

    /**
     * Sucursal a la que pertenece este turno
     */
    public function sucursal()
    {
        return $this->belongsTo(ClienteSucursal::class, 'IdSucursal', 'IdClienteSucursal');
    }

    /**
     * Ventas que se hicieron en este turno
     */
    public function ventas()
    {
        return $this->hasMany(\App\Models\Gestion\Impuestos\Venta::class, 'IdTurno', 'IdTurno');
    }

    // ==================== SCOPES ====================

    /**
     * Scope para turnos activos (0 = Activo, 1 = Inactivo)
     */
    public function scopeActivo($query)
    {
        return $query->where('ActivoInactivo', 0);
    }

    /**
     * Scope para turnos inactivos
     */
    public function scopeInactivo($query)
    {
        return $query->where('ActivoInactivo', 1);
    }

    /**
     * Scope para filtrar por empresa y sucursal
     */
    public function scopeDeSucursal($query, $idCliente, $idSucursal)
    {
        return $query->where('IdCliente', $idCliente)
                     ->where('IdSucursal', $idSucursal);
    }

    // ==================== MÉTODOS ESTÁTICOS ====================

    /**
     * Obtener los turnos activos de una sucursal específica.
     * Este es el método que usará ContextoController para saber
     * si la sucursal usa turnos y cuáles mostrar en el dropdown.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public static function activosDeSucursal(int $idCliente, int $idSucursal)
    {
        return self::deSucursal($idCliente, $idSucursal)
            ->activo()
            ->orderByRaw('HoraInicio IS NULL, HoraInicio ASC')
            ->orderBy('Nombre')
            ->get();
    }

    /**
     * ¿Esta sucursal usa turnos? (tiene al menos un turno activo)
     */
    public static function sucursalUsaTurnos(int $idCliente, int $idSucursal): bool
    {
        return self::deSucursal($idCliente, $idSucursal)
            ->activo()
            ->exists();
    }

    /**
     * Sugerir el turno según la hora actual.
     * Devuelve el turno cuyo rango [HoraInicio, HoraFin] contiene la hora actual,
     * o null si ninguno coincide o no tienen horas definidas.
     */
    public static function sugeridoPorHora(int $idCliente, int $idSucursal): ?self
    {
        $ahora = now()->format('H:i:s');

        return self::deSucursal($idCliente, $idSucursal)
            ->activo()
            ->whereNotNull('HoraInicio')
            ->whereNotNull('HoraFin')
            ->where('HoraInicio', '<=', $ahora)
            ->where(function ($q) use ($ahora) {
                // Si HoraFin < HoraInicio (ej: 20:00 a 00:00), es un turno que cruza medianoche
                $q->where('HoraFin', '>=', $ahora)
                  ->orWhere('HoraFin', '<', 'HoraInicio');
            })
            ->orderBy('HoraInicio')
            ->first();
    }

    // ==================== ACCESORS ====================

    /**
     * Nombre con horario: "Turno 1 - Mañana (08:00 a 14:00)"
     */
    public function getNombreConHorarioAttribute(): string
    {
        if ($this->HoraInicio && $this->HoraFin) {
            return sprintf(
                '%s (%s a %s)',
                $this->Nombre,
                substr($this->HoraInicio, 0, 5),
                substr($this->HoraFin, 0, 5)
            );
        }
        return $this->Nombre;
    }

    /**
     * Estado como texto
     */
    public function getEstadoTextoAttribute(): string
    {
        return $this->ActivoInactivo == 0 ? 'Activo' : 'Inactivo';
    }
}