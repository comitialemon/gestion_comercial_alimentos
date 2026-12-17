<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SetTimezone
{
    public function handle(Request $request, Closure $next)
    {
        // Solo si el usuario tiene contexto (cliente seleccionado)
        if ($request->session()->has('cliente_id')) {
            $clienteId = $request->session()->get('cliente_id');

            // Cachear la zona horaria por 1 día (86400 segundos)
            $zonaHoraria = Cache::remember("zona_horaria_cliente_{$clienteId}", 86400, function () use ($clienteId) {
                try {
                    $cliente = DB::connection('mysql_gestion_comercial_alimentos')
                        ->table('todos_cliente')
                        ->where('IdCliente', $clienteId)
                        ->first(['zona_horaria']);

                    if ($cliente && !empty($cliente->zona_horaria)) {
                        return $cliente->zona_horaria;
                    }
                } catch (\Exception $e) {
                    Log::error('Error obteniendo zona horaria: ' . $e->getMessage());
                }

                return 'America/La_Paz';
            });

            // Configurar la zona horaria
            Config::set('app.timezone', $zonaHoraria);
            date_default_timezone_set($zonaHoraria);
            $request->session()->put('zona_horaria', $zonaHoraria);
        } else {
            // Si no hay cliente logueado, usar la predeterminada
            Config::set('app.timezone', 'America/La_Paz');
            date_default_timezone_set('America/La_Paz');
        }

        return $next($request);
    }
}