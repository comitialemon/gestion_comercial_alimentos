<?php

namespace App\Http\Controllers\Gestion\Menu\Notificaciones;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaEvento;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaTipo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class NotificacionPersonalizadaController extends Controller
{
    public function index(Request $request)
    {
        $clienteId = $request->session()->get('cliente_id');
        $sucursalId = $request->session()->get('cliente_sucursal_id');

        $tipos = NotificacionPersonalizadaTipo::query()
            ->where('IdCliente', $clienteId)
            ->with('evento')
            ->orderBy('Modulo')
            ->orderBy('Nombre')
            ->get()
            ->map(fn ($t) => [
                'IdNotificacionPersonalizadaTipo' => $t->IdNotificacionPersonalizadaTipo,
                'IdCliente' => $t->IdCliente,
                'IdClienteSucursal' => $t->IdClienteSucursal,
                'IdEvento' => $t->IdEvento,
                'CodigoEvento' => $t->evento?->CodigoEvento,
                'DescripcionEvento' => $t->evento?->Descripcion,
                'Codigo' => $t->Codigo,
                'Nombre' => $t->Nombre,
                'Descripcion' => $t->Descripcion,
                'Modulo' => $t->Modulo,
                'Icono' => $t->Icono,
                'Color' => $t->Color,
                'PlantillaWpp' => $t->PlantillaWpp,
                'ActivoInactivo' => (bool) $t->ActivoInactivo,
                'asignaciones_count' => $t->asignaciones()->where('ActivoInactivo', 1)->count(),
            ]);

        $eventos = NotificacionPersonalizadaEvento::activos()
            ->orderBy('IdEvento')
            ->get(['IdEvento', 'CodigoEvento', 'Descripcion']);

        return Inertia::render('Gestion/Menu/NotificacionesPersonalizadas/Index', [
            'tipos' => $tipos,
            'eventos' => $eventos,
            'clienteId' => $clienteId,
            'sucursalId' => $sucursalId,
        ]);
    }

    public function operadores(Request $request)
    {
        $clienteId = $request->session()->get('cliente_id');

        try {
            $todos = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('o.ActivoInactivo', 0) // 0 = activo en tu BD
                ->orderBy('i.Nombre')
                ->get([
                    'o.IdOperador',
                    'i.Nombre as Nombre',
                    'o.IdOperadorTipo',
                    'o.NumeroCelular',
                    'o.TelefonoDomicilio',
                ])
                ->map(fn ($o) => [
                    'IdOperador' => $o->IdOperador,
                    'Nombre' => trim((string) ($o->Nombre ?? '')),
                    'IdOperadorTipo' => $o->IdOperadorTipo ?? null,
                    'NumeroCelular' => ($o->NumeroCelular && (int) $o->NumeroCelular > 0)
                        ? (string) $o->NumeroCelular
                        : (($o->TelefonoDomicilio && (int) $o->TelefonoDomicilio > 0)
                            ? (string) $o->TelefonoDomicilio
                            : 'Sin celular'),
                ])
                ->keyBy('IdOperador');

            if ($todos->isEmpty()) return response()->json([]);

            $permitidos = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador_sucursaldb')
                ->where('IdCliente', $clienteId)
                ->pluck('IdOperador')
                ->unique()
                ->values();

            if ($permitidos->isEmpty()) return response()->json($todos->values());

            $operadores = $permitidos
                ->map(fn ($id) => $todos[$id] ?? null)
                ->filter()
                ->values();

            if ($operadores->isEmpty()) return response()->json($todos->values());

            return response()->json($operadores);
        } catch (\Exception $e) {
            \Log::error('Error cargando operadores: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}