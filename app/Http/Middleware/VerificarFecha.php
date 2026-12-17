<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Carbon\Carbon;

class VerificarFecha
{
    public function handle(Request $request, Closure $next)
    {
        $fechaActual = date('Y-m-d');
        $cacheKey = "fecha_habilitada_{$fechaActual}";

        $fechaExiste = Cache::get($cacheKey);

        if ($fechaExiste === null) {
            try {
                $fechaExiste = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('todos_fecha')
                    ->where('Fecha', $fechaActual)
                    ->where('ActivoInactivo', 0)
                    ->exists();
            } catch (\Exception $e) {
                Log::error('Error verificando fecha: ' . $e->getMessage());
                $fechaExiste = true;
            }

            if ($fechaExiste) {
                // Abierta: cachear hasta medianoche
                $segundosHastaMedianoche = Carbon::now()->diffInSeconds(Carbon::tomorrow());
                Cache::put($cacheKey, true, $segundosHastaMedianoche);
            } else {
                // Cerrada: cachear solo 10 segundos
                Cache::put($cacheKey, false, 10);
            }
        }

        if (!$fechaExiste) {
            return Inertia::render('Gestion/Todos/Operador/FechaNoHabilitada', [
                'fecha' => date('d/m/Y')
            ]);
        }

        return $next($request);
    }
}