<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Gestion\Inventario\PrecioSolicitud;
use App\Services\Inventario\PrecioSolicitudService;
use Carbon\Carbon;

class AplicarVigenciasPrecios extends Command
{
    // El nombre del comando que usaremos en la terminal
    protected $signature = 'precios:aplicar-vigencias';
    protected $description = 'Aplica los cambios de precio aprobados cuya fecha de vigencia ha llegado';

    public function handle(PrecioSolicitudService $service)
    {
        $hoy = Carbon::today()->toDateString();

        // Buscamos solicitudes aprobadas que no tengan registro en bitácora aún
        $solicitudes = PrecioSolicitud::where('Estado', PrecioSolicitud::ESTADO_APROBADA)
            ->whereDate('FechaVigencia', '<=', $hoy)
            ->whereDoesntHave('bitacora') 
            ->get();

        $contador = 0;
        foreach ($solicitudes as $solicitud) {
            $operador = $solicitud->IdOperadorActualiza ?? 1; // Operador que aprobó o el sistema
            $service->aplicarCambios($solicitud, $operador);
            $contador++;
        }

        $this->info("Se aplicaron {$contador} solicitudes de precio vigentes.");
    }
}