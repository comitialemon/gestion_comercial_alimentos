<?php

namespace App\Http\Controllers\Gestion\Menu\Notificaciones;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaEvento;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaTipo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificacionPersonalizadaTipoController extends Controller
{
    public function list(Request $request)
    {
        $clienteId = $request->session()->get('cliente_id');

        $tipos = NotificacionPersonalizadaTipo::query()
            ->where('IdCliente', $clienteId)
            ->with('evento')
            ->orderBy('Modulo')
            ->orderBy('Nombre')
            ->get();

        return response()->json($tipos);
    }

    public function store(Request $request)
    {
        $clienteId = $request->session()->get('cliente_id');
        $sucursalId = $request->session()->get('cliente_sucursal_id');

        $data = $request->validate([
            'IdEvento' => 'required|integer|exists:mysql_gestion_comercial_alimentos.notificaciones_personalizadas_eventos,IdEvento',
            'Nombre' => 'required|string|max:100',
            'Descripcion' => 'nullable|string|max:255',
            'Modulo' => 'nullable|string|max:50',
            'Icono' => 'nullable|string|max:50',
            'Color' => 'nullable|string|max:50',
            'PlantillaWpp' => 'nullable|string',
            'IdClienteSucursal' => 'nullable|integer',
        ]);

        $evento = NotificacionPersonalizadaEvento::findOrFail($data['IdEvento']);

        $tipo = NotificacionPersonalizadaTipo::create([
            'IdCliente' => $clienteId,
            'IdClienteSucursal' => $data['IdClienteSucursal'] ?? $sucursalId,
            'IdEvento' => $evento->IdEvento,
            'Codigo' => $evento->CodigoEvento, // se llena automático con el código del evento
            'Nombre' => $data['Nombre'],
            'Descripcion' => $data['Descripcion'] ?? null,
            'Modulo' => $data['Modulo'] ?? null,
            'Icono' => $data['Icono'] ?? null,
            'Color' => $data['Color'] ?? null,
            'PlantillaWpp' => $data['PlantillaWpp'] ?? null,
            'ActivoInactivo' => 1,
        ]);

        return response()->json($tipo, 201);
    }

    public function update(Request $request, int $id)
    {
        $clienteId = $request->session()->get('cliente_id');

        $tipo = NotificacionPersonalizadaTipo::where('IdCliente', $clienteId)
            ->where('IdNotificacionPersonalizadaTipo', $id)
            ->firstOrFail();

        $data = $request->validate([
            'IdEvento' => 'required|integer|exists:mysql_gestion_comercial_alimentos.notificaciones_personalizadas_eventos,IdEvento',
            'Nombre' => 'required|string|max:100',
            'Descripcion' => 'nullable|string|max:255',
            'Modulo' => 'nullable|string|max:50',
            'Icono' => 'nullable|string|max:50',
            'Color' => 'nullable|string|max:50',
            'PlantillaWpp' => 'nullable|string',
        ]);

        $evento = NotificacionPersonalizadaEvento::findOrFail($data['IdEvento']);

        $tipo->update([
            'IdEvento' => $evento->IdEvento,
            'Codigo' => $evento->CodigoEvento,
            'Nombre' => $data['Nombre'],
            'Descripcion' => $data['Descripcion'] ?? null,
            'Modulo' => $data['Modulo'] ?? null,
            'Icono' => $data['Icono'] ?? null,
            'Color' => $data['Color'] ?? null,
            'PlantillaWpp' => $data['PlantillaWpp'] ?? null,
        ]);

        return response()->json($tipo);
    }

    public function destroy(Request $request, int $id)
    {
        $clienteId = $request->session()->get('cliente_id');

        $tipo = NotificacionPersonalizadaTipo::where('IdCliente', $clienteId)
            ->where('IdNotificacionPersonalizadaTipo', $id)
            ->firstOrFail();

        if ($tipo->notificaciones()->exists()) {
            $tipo->update(['ActivoInactivo' => 0]);
            return response()->json(['message' => 'Tipo desactivado (tiene notificaciones históricas).']);
        }

        $tipo->delete();
        return response()->json(['message' => 'Tipo eliminado.']);
    }

    public function toggle(Request $request, int $id)
    {
        $clienteId = $request->session()->get('cliente_id');

        $tipo = NotificacionPersonalizadaTipo::where('IdCliente', $clienteId)
            ->where('IdNotificacionPersonalizadaTipo', $id)
            ->firstOrFail();

        $tipo->update(['ActivoInactivo' => !$tipo->ActivoInactivo]);

        return response()->json($tipo);
    }
}