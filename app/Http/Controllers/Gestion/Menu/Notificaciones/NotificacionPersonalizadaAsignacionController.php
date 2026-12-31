<?php

namespace App\Http\Controllers\Gestion\Menu\Notificaciones;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaAsignacion;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizadaTipo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificacionPersonalizadaAsignacionController extends Controller
{
    public function getByTipo(Request $request, int $tipoId)
    {
        $clienteId = $request->session()->get('cliente_id');

        $tipo = NotificacionPersonalizadaTipo::where('IdCliente', $clienteId)
            ->where('IdNotificacionPersonalizadaTipo', $tipoId)
            ->firstOrFail();

        $asignaciones = NotificacionPersonalizadaAsignacion::query()
            ->where('IdCliente', $clienteId)
            ->where('IdNotificacionPersonalizadaTipo', $tipoId)
            ->get();

        $operadorIds = $asignaciones->where('TipoDestinatario', 'OPERADOR')->pluck('IdOperador')->unique()->values();

        $operadores = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador as o')
            ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
            ->whereIn('o.IdOperador', $operadorIds)
            ->get(['o.IdOperador', 'i.Nombre as Nombre'])
            ->keyBy('IdOperador');

        $resultado = $asignaciones->map(fn ($a) => [
            'IdAsignacion' => $a->IdAsignacion,
            'TipoDestinatario' => $a->TipoDestinatario,
            'IdOperador' => $a->IdOperador,
            'GroupId' => $a->GroupId,
            'NombreOperador' => $a->TipoDestinatario === 'OPERADOR'
                ? trim((string) ($operadores[$a->IdOperador]->Nombre ?? 'Sin nombre'))
                : null,
            'ActivoInactivo' => (bool) $a->ActivoInactivo,
        ]);

        return response()->json([
            'tipo' => $tipo,
            'asignaciones' => $resultado,
        ]);
    }

    public function store(Request $request)
    {
        $clienteId = $request->session()->get('cliente_id');
        $sucursalId = $request->session()->get('cliente_sucursal_id');

        $data = $request->validate([
            'IdNotificacionPersonalizadaTipo' => 'required|integer',
            'TipoDestinatario' => 'required|in:OPERADOR,GRUPO',
            'IdOperador' => 'required_if:TipoDestinatario,OPERADOR|nullable|integer',
            'GroupId' => 'required_if:TipoDestinatario,GRUPO|nullable|string|max:100',
            'IdClienteSucursal' => 'nullable|integer',
        ]);

        $tipo = NotificacionPersonalizadaTipo::where('IdCliente', $clienteId)
            ->where('IdNotificacionPersonalizadaTipo', $data['IdNotificacionPersonalizadaTipo'])
            ->firstOrFail();

        if ($data['TipoDestinatario'] === 'OPERADOR') {
            $asignacion = NotificacionPersonalizadaAsignacion::firstOrCreate(
                [
                    'IdCliente' => $clienteId,
                    'IdClienteSucursal' => $data['IdClienteSucursal'] ?? $sucursalId,
                    'IdNotificacionPersonalizadaTipo' => $tipo->IdNotificacionPersonalizadaTipo,
                    'TipoDestinatario' => 'OPERADOR',
                    'IdOperador' => $data['IdOperador'],
                ],
                ['GroupId' => null, 'ActivoInactivo' => 1]
            );
        } else {
            $asignacion = NotificacionPersonalizadaAsignacion::firstOrCreate(
                [
                    'IdCliente' => $clienteId,
                    'IdClienteSucursal' => $data['IdClienteSucursal'] ?? $sucursalId,
                    'IdNotificacionPersonalizadaTipo' => $tipo->IdNotificacionPersonalizadaTipo,
                    'TipoDestinatario' => 'GRUPO',
                    'GroupId' => trim($data['GroupId']),
                ],
                ['IdOperador' => null, 'ActivoInactivo' => 1]
            );
        }

        if (!$asignacion->wasRecentlyCreated) {
            $asignacion->update(['ActivoInactivo' => 1]);
        }

        return response()->json($asignacion, $asignacion->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $id)
    {
        $clienteId = $request->session()->get('cliente_id');

        $asignacion = NotificacionPersonalizadaAsignacion::where('IdCliente', $clienteId)
            ->where('IdAsignacion', $id)
            ->firstOrFail();

        $asignacion->delete();
        return response()->json(['message' => 'Asignación eliminada.']);
    }

    public function toggle(Request $request, int $id)
    {
        $clienteId = $request->session()->get('cliente_id');

        $asignacion = NotificacionPersonalizadaAsignacion::where('IdCliente', $clienteId)
            ->where('IdAsignacion', $id)
            ->firstOrFail();

        $asignacion->update(['ActivoInactivo' => !$asignacion->ActivoInactivo]);

        return response()->json($asignacion);
    }
}