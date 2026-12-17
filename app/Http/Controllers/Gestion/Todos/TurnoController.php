<?php

namespace App\Http\Controllers\Gestion\Todos;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Todos\Turno;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TurnoController extends Controller
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }

    /**
     * Listado de turnos del cliente actual
     */
    public function index(Request $request)
    {
        $clienteId = (int) session('cliente_id');

        if (!$clienteId) {
            return redirect()->route('contexto.index')
                ->with('error', 'Debes seleccionar una empresa primero');
        }

        // Turnos con su sucursal
        $turnos = $this->g()
            ->table('todos_turno as t')
            ->leftJoin('todos_cliente_sucursal as s', function ($j) {
                $j->on('s.IdClienteSucursal', '=', 't.IdSucursal')
                  ->on('s.IdCliente', '=', 't.IdCliente');
            })
            ->where('t.IdCliente', $clienteId)
            ->orderBy('s.Nombre')
            ->orderBy('t.HoraInicio')
            ->orderBy('t.Nombre')
            ->get([
                't.IdTurno',
                't.IdCliente',
                't.IdSucursal',
                't.Nombre',
                't.HoraInicio',
                't.HoraFin',
                't.ActivoInactivo',
                's.Nombre as SucursalNombre',
                's.NumeroSucursal as SucursalNumero',
            ])
            ->map(function ($t) {
                return [
                    'id'              => (int) $t->IdTurno,
                    'id_sucursal'     => (int) $t->IdSucursal,
                    'sucursal_nombre' => $t->SucursalNombre,
                    'sucursal_numero' => $t->SucursalNumero,
                    'nombre'          => $t->Nombre,
                    'hora_inicio'     => $t->HoraInicio ? substr($t->HoraInicio, 0, 5) : null,
                    'hora_fin'        => $t->HoraFin ? substr($t->HoraFin, 0, 5) : null,
                    'activo'          => (int) $t->ActivoInactivo === 0,
                ];
            })
            ->values();

        // Sucursales del cliente (para el select)
        $sucursales = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre as nombre', 'NumeroSucursal as numero'])
            ->map(fn($s) => [
                'id'     => (int) $s->id,
                'nombre' => $s->nombre,
                'numero' => $s->numero,
            ])
            ->values();

        return Inertia::render('Gestion/Todos/Turno/Index', [
            'turnos'     => $turnos,
            'sucursales' => $sucursales,
        ]);
    }

    /**
     * Crear un turno
     */
    public function store(Request $request)
    {
        $request->validate([
            'id_sucursal' => 'required|integer',
            'nombre'      => 'required|string|max:50',
            'hora_inicio' => 'nullable|date_format:H:i',
            'hora_fin'    => 'nullable|date_format:H:i',
        ]);

        $clienteId = (int) session('cliente_id');

        // Validar que la sucursal pertenezca al cliente
        $existe = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdClienteSucursal', $request->id_sucursal)
            ->where('IdCliente', $clienteId)
            ->exists();

        if (!$existe) {
            return response()->json([
                'error' => 'La sucursal no pertenece a la empresa actual.'
            ], 422);
        }

        $turno = Turno::create([
            'IdCliente'      => $clienteId,
            'IdSucursal'     => (int) $request->id_sucursal,
            'Nombre'         => $request->nombre,
            'HoraInicio'     => $request->hora_inicio ?: null,
            'HoraFin'        => $request->hora_fin ?: null,
            'ActivoInactivo' => 0,
        ]);

        return response()->json([
            'success' => true,
            'turno'   => [
                'id'              => (int) $turno->IdTurno,
                'id_sucursal'     => (int) $turno->IdSucursal,
                'nombre'          => $turno->Nombre,
                'hora_inicio'     => $turno->HoraInicio,
                'hora_fin'        => $turno->HoraFin,
                'activo'          => true,
            ],
        ]);
    }

    /**
     * Actualizar un turno
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'id_sucursal' => 'required|integer',
            'nombre'      => 'required|string|max:50',
            'hora_inicio' => 'nullable|date_format:H:i',
            'hora_fin'    => 'nullable|date_format:H:i',
            'activo'      => 'required|boolean',
        ]);

        $clienteId = (int) session('cliente_id');

        $turno = Turno::where('IdTurno', $id)
            ->where('IdCliente', $clienteId)
            ->first();

        if (!$turno) {
            return response()->json(['error' => 'Turno no encontrado'], 404);
        }

        // Validar que la sucursal pertenezca al cliente
        $existe = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdClienteSucursal', $request->id_sucursal)
            ->where('IdCliente', $clienteId)
            ->exists();

        if (!$existe) {
            return response()->json([
                'error' => 'La sucursal no pertenece a la empresa actual.'
            ], 422);
        }

        $turno->update([
            'IdSucursal'     => (int) $request->id_sucursal,
            'Nombre'         => $request->nombre,
            'HoraInicio'     => $request->hora_inicio ?: null,
            'HoraFin'        => $request->hora_fin ?: null,
            'ActivoInactivo' => $request->activo ? 0 : 1,
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Eliminar un turno
     */
    public function destroy($id)
    {
        $clienteId = (int) session('cliente_id');

        $turno = Turno::where('IdTurno', $id)
            ->where('IdCliente', $clienteId)
            ->first();

        if (!$turno) {
            return response()->json(['error' => 'Turno no encontrado'], 404);
        }

        // Verificar si hay ventas asociadas a este turno
        $tieneVentas = $this->g()
            ->table('impuestos_ventas')
            ->where('IdTurno', $id)
            ->exists();

        if ($tieneVentas) {
            return response()->json([
                'error' => 'No se puede eliminar este turno porque tiene ventas asociadas. Puedes desactivarlo en su lugar.'
            ], 422);
        }

        $turno->delete();

        return response()->json(['success' => true]);
    }
}