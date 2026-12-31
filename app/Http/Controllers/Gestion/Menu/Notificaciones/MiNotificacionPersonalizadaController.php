<?php

namespace App\Http\Controllers\Gestion\Menu\Notificaciones;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Menu\Notificaciones\NotificacionPersonalizada;
use Illuminate\Http\Request;

class MiNotificacionPersonalizadaController extends Controller
{
    public function index(Request $request)
    {
        $operadorId = $request->session()->get('operador_id');
        $clienteId = $request->session()->get('cliente_id');

        if (!$operadorId || !$clienteId) {
            return response()->json(['total' => 0, 'items' => []]);
        }

        $items = NotificacionPersonalizada::query()
            ->where('IdCliente', $clienteId)
            ->paraOperador((int) $operadorId)
            ->noLeidas()                       // 🔥 solo no leídas
            ->with('tipo')
            ->orderByDesc('FechaCreacion')
            ->limit(20)
            ->get()
            ->map(fn ($n) => [
                'IdNotificacionPersonalizada' => $n->IdNotificacionPersonalizada,
                'Titulo' => $n->Titulo,
                'Mensaje' => $n->Mensaje,
                'Url' => $n->Url,
                'Leida' => false,              // siempre false porque filtramos
                'FechaCreacion' => $n->FechaCreacion?->toIso8601String(),
                'Tipo' => [
                    'Codigo' => $n->tipo?->Codigo,
                    'Nombre' => $n->tipo?->Nombre,
                    'Icono' => $n->tipo?->Icono,
                    'Color' => $n->tipo?->Color,
                ],
            ]);

        $noLeidas = NotificacionPersonalizada::query()
            ->where('IdCliente', $clienteId)
            ->paraOperador((int) $operadorId)
            ->noLeidas()
            ->count();

        return response()->json([
            'total' => $noLeidas,
            'items' => $items,
        ]);
    }

    public function noLeidas(Request $request)
    {
        $operadorId = $request->session()->get('operador_id');
        $clienteId = $request->session()->get('cliente_id');

        if (!$operadorId || !$clienteId) {
            return response()->json(['total' => 0]);
        }

        $total = NotificacionPersonalizada::query()
            ->where('IdCliente', $clienteId)
            ->paraOperador((int) $operadorId)
            ->noLeidas()
            ->count();

        return response()->json(['total' => $total]);
    }

    public function marcarLeida(Request $request, int $id)
    {
        $operadorId = $request->session()->get('operador_id');
        $clienteId = $request->session()->get('cliente_id');

        $notif = NotificacionPersonalizada::query()
            ->where('IdCliente', $clienteId)
            ->paraOperador((int) $operadorId)
            ->where('IdNotificacionPersonalizada', $id)
            ->firstOrFail();

        $notif->marcarLeida();

        return response()->json(['ok' => true]);
    }

    public function marcarTodasLeidas(Request $request)
    {
        $operadorId = $request->session()->get('operador_id');
        $clienteId = $request->session()->get('cliente_id');

        NotificacionPersonalizada::query()
            ->where('IdCliente', $clienteId)
            ->paraOperador((int) $operadorId)
            ->noLeidas()
            ->update(['Leida' => 1, 'FechaLeida' => now()]);

        return response()->json(['ok' => true]);
    }
    
}