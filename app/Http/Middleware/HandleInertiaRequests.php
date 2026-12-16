<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Services\Gestion\Menu\MenuService;
use App\Models\Gestion\Todos\ClienteTema;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    protected $menuService;
    
    public function __construct(MenuService $menuService)
    {
        $this->menuService = $menuService;
    }
    
    public function share(Request $request): array
    {
        // Obtener el nombre completo del operador
        $operadorNombre = session('operador_nombre');
        
        if (!$operadorNombre && session('operador_id')) {
            $operador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('o.IdOperador', session('operador_id'))
                ->first();
            $operadorNombre = $operador->Nombre ?? session('operador_nombre');
        }

        // Cargar empresa y sucursal desde BD si no están en sesión
        $empresaNombre = session('global_empresa_nombre');
        $sucursalNombre = session('global_sucursal_nombre');
        
        if (!$empresaNombre && session('cliente_id')) {
            $empresa = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente')
                ->where('IdCliente', session('cliente_id'))
                ->first();
            $empresaNombre = $empresa->Nombre ?? null;
            if ($empresaNombre) session(['global_empresa_nombre' => $empresaNombre]);
        }
        
        if (!$sucursalNombre && session('cliente_sucursal_id')) {
            $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente_sucursal')
                ->where('IdClienteSucursal', session('cliente_sucursal_id'))
                ->first();
            $sucursalNombre = $sucursal->Nombre ?? null;
            if ($sucursalNombre) session(['global_sucursal_nombre' => $sucursalNombre]);
        }

        // 🔥 TEMA DINÁMICO POR CLIENTE
        $theme = $this->loadTheme(session('cliente_id'));

        // 🔥 Obtener el detalle del tipo de operador (para saber si es vendedor)
        $operadorTipoDetalle = null;
        if (session('operador_tipo_id')) {
            $tipo = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador_tipo')
                ->where('IdOperadorTipo', session('operador_tipo_id'))
                ->first();
            $operadorTipoDetalle = $tipo->Detalle ?? null;
        }

        // 🔥 NUEVO: NotificacionTipo (roles) del operador en el cliente actual
        $notificacionTipos = [];
        if (session('operador_id') && session('cliente_id')) {
            $notificacionTipos = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('operador_notificaciones as on')
                ->join('notificaciones_tipos as nt', 'on.IdNotificacionTipo', '=', 'nt.IdNotificacionTipo')
                ->where('on.IdOperador', session('operador_id'))
                ->where('on.IdCliente', session('cliente_id'))
                ->where('on.ActivoInactivo', 1)
                ->pluck('nt.Nombre')
                ->map(fn ($n) => trim((string) $n))
                ->filter()
                ->values()
                ->toArray();
        }

        $auth = [
            'operador' => [
                'id'      => (int) session('operador_id'),
                'nombre'  => (string) $operadorNombre,
                'tipo_id' => (int) session('operador_tipo_id'),
                'tipo_detalle' => $operadorTipoDetalle,
                'notificacion_tipos' => $notificacionTipos, // 🔥 NUEVO
            ],
        ];

        $ctx = [
            'cliente_id'             => session('cliente_id'),
            'cliente_sucursal_id'    => session('cliente_sucursal_id'),
            'global_empresa_nombre'  => session('global_empresa_nombre'),
            'global_sucursal_nombre' => session('global_sucursal_nombre'),
            'global_sucursal_numero' => session('global_sucursal_numero'),
            'ready' => (bool) (session()->has('cliente_id') && session()->has('cliente_sucursal_id')),
        ];

        // 🔥 MENÚ
        $menu = [];
        if ($ctx['ready'] && !empty($auth['operador']['tipo_id'])) {
            $menu = $this->menuService->obtenerArbol(
                (int)$auth['operador']['tipo_id'],
                (int)$auth['operador']['id'],
                (int)$ctx['cliente_id']
            );
        }

        // 🔥 ZONA HORARIA
        $zonaHoraria = session('zona_horaria', config('app.timezone', 'America/La_Paz'));

        // 🔥 BILLETERA DEL OPERADOR (con cache de 5 segundos)
        $billetera = $this->loadBilletera(session('operador_id'));

        return array_merge(parent::share($request), [
            'auth'            => $auth,
            'ctx'             => $ctx,
            'menu'            => $menu,
            'empresaNombre'   => $empresaNombre,
            'sucursalNombre'  => $sucursalNombre,
            'operadorNombre'  => $operadorNombre,
            'theme'           => $theme,
            'zonaHoraria'     => $zonaHoraria,
            'billetera'       => $billetera,
        ]);
    }

    /**
     * 🔥 Carga el tema del cliente (colores, logo, etc.)
     */
    private function loadTheme($clienteId): array
    {
        $defaultTheme = [
            'primary' => '#1f2937',
            'primary_rgb' => '31, 41, 55',
            'secondary' => '#4b5563',
            'secondary_rgb' => '75, 85, 99',
            'accent' => '#6b7280',
            'accent_rgb' => '107, 114, 128',
            'background' => '#ffffff',
            'text_dark' => '#111827',
            'text_light' => '#ffffff',
            'logo' => null,
            'systemName' => 'Sistema Gestion',
            'hasCustomTheme' => false,
        ];

        if (!$clienteId) {
            return $defaultTheme;
        }

        try {
            $tema = ClienteTema::where('id_cliente', $clienteId)
                ->where('activo', 1)
                ->first();

            if (!$tema) {
                return $defaultTheme;
            }

            return [
                'primary' => $tema->color_principal ?? '#1f2937',
                'primary_rgb' => $this->hexToRgb($tema->color_principal ?? '#1f2937'),
                'secondary' => $tema->color_secundario ?? '#4b5563',
                'secondary_rgb' => $this->hexToRgb($tema->color_secundario ?? '#4b5563'),
                'accent' => $tema->color_acento ?? '#6b7280',
                'accent_rgb' => $this->hexToRgb($tema->color_acento ?? '#6b7280'),
                'background' => $tema->color_fondo ?? '#ffffff',
                'text_dark' => $tema->color_texto_oscuro ?? '#111827',
                'text_light' => $tema->color_texto_claro ?? '#ffffff',
                'logo' => $tema->logo_url ?? null,
                'systemName' => $tema->nombre_sistema ?? 'Sistema Gestion',
                'hasCustomTheme' => true,
            ];

        } catch (\Exception $e) {
            \Log::error('Error cargando tema: ' . $e->getMessage());
            return $defaultTheme;
        }
    }

    /**
     * 🔥 Carga la billetera del operador (con cache de 5 segundos)
     * 
     * Devuelve null si no tiene billetera.
     * Cache de 5s evita golpear la BD en cada request concurrente.
     */
    private function loadBilletera($operadorId): ?array
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$operadorId || !$clienteId || !$sucursalId) {
            return null;
        }

        $cacheKey = "billetera_operador_{$operadorId}_{$clienteId}_{$sucursalId}";

        return Cache::remember($cacheKey, 5, function () use ($operadorId, $clienteId, $sucursalId) {
            try {
                $billetera = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('operacion_pedidos_operadores_billeteras')
                    ->where('IdOperador', $operadorId)
                    ->where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->select('IdBilletera', 'SaldoActual', 'ActivoInactivo', 'SaldoMinimoAlerta')
                    ->first();

                if (!$billetera) {
                    return null;
                }

                $saldo = (float) $billetera->SaldoActual;

                $saldoBajo = (float) $billetera->SaldoMinimoAlerta > 0
                    && $saldo <= (float) $billetera->SaldoMinimoAlerta;

                return [
                    'tiene_billetera' => true,
                    'activa' => (int) $billetera->ActivoInactivo === 0,
                    'saldo' => $saldo,
                    'saldo_formateado' => number_format($saldo, 2, ',', '.'),
                    'saldo_bajo' => $saldoBajo,
                ];

            } catch (\Exception $e) {
                \Log::error('Error cargando billetera en middleware: ' . $e->getMessage());
                return null;
            }
        });
    }

    /**
     * Convierte color HEX a RGB
     */
    private function hexToRgb($hex): string
    {
        $hex = str_replace('#', '', $hex);
        
        if (strlen($hex) == 3) {
            $r = hexdec(substr($hex, 0, 1) . substr($hex, 0, 1));
            $g = hexdec(substr($hex, 1, 1) . substr($hex, 1, 1));
            $b = hexdec(substr($hex, 2, 1) . substr($hex, 2, 1));
        } else {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        }
        
        return "{$r}, {$g}, {$b}";
    }
}