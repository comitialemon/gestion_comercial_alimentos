<?php

namespace App\Models\Gestion\Impuestos;

use Illuminate\Database\Eloquent\Model;

class Venta extends Model
{
    protected $connection = "mysql_gestion_comercial_alimentos";
    protected $table = "impuestos_ventas";
    protected $primaryKey = "IdVentas";
    public $timestamps = false;

    protected $fillable = [
        "FechaVenta",
        "NumeroFactura",
        "NumeroAutorizacion",
        "IdEstado",
        "IdNIT",
        "ImporteVenta",
        "ImporteExcento",
        "ImporteExportaciones",
        "ImporteTasaCero",
        "ImporteDescuentos",
        "CodigoControl",
        "ActivoInactivo",
        "IdOperadorIngresa",
        "IdCliente",
        "IdClienteSucursal",
        "IdTurno",
        "FechaUltimaActualizcion",
        "IdOperadorActualiza",
        "Entrega",
        "TicketDia",
        "FechaEntrega",
        "LiquidadoVendedor",
        "LugarVenta",
        "IdComisionista",
        "Observacion",
    ];

    // ==================== RELACIONES ====================

    public function detalles()
    {
        return $this->hasMany(VentaDetalle::class, "idventas", "IdVentas");
    }

    /**
     * 🔥 Turno al que pertenece esta venta
     */
    public function turno()
    {
        return $this->belongsTo(
            \App\Models\Gestion\Todos\Turno::class,
            'IdTurno',
            'IdTurno'
        );
    }

    /**
     * 🔥 NUEVO: Identificador del cliente (NIT/CI) para filtro por NIT
     */
    public function identificador()
    {
        return $this->belongsTo(
            \App\Models\Gestion\Todos\Identificador::class,
            'IdNIT',
            'IdIdentificador'
        );
    }
}