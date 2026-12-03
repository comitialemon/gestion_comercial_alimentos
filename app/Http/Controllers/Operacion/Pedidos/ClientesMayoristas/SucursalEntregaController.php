<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\SucursalEntrega;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Inertia\Inertia;

class SucursalEntregaController extends Controller
{
    // ============================================================
    // VISTA PRINCIPAL (INERTIA)
    // ============================================================
    public function index(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$clienteId || !$sucursalId) {
            return redirect()->route('contexto.index')
                ->with('error', 'Debes seleccionar una empresa primero');
        }

        return Inertia::render('Operacion/ClientesMayoristas/SucursalesClientes/Index', [
            'operadorFiltro' => $request->query('operador'),
        ]);
    }

    // ============================================================
    // LISTADO DE OPERADORES CIUDAD + SUS SUCURSALES (AJAX)
    // ============================================================
    public function getOperadores(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $buscar = trim($request->get('q', ''));

        try {
            // 1. Operadores (PedidoClientes) SOLO CIUDAD - Mismo patrón que EnvioGratis
            $query = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_identificador as i')
                ->join('todos_operador as o', 'i.IdIdentificador', '=', 'o.IdIdentificador')
                ->join('todos_operador_tipo as ot', 'o.IdOperadorTipo', '=', 'ot.IdOperadorTipo')
                ->join('todos_operador_sucursaldb as osd', 'osd.IdOperador', '=', 'o.IdOperador')
                ->join('operacion_pedidos_operadores_clientes as opc', 'opc.IdOperador', '=', 'o.IdOperador')
                ->where('ot.Detalle', 'PedidoClientes')
                ->where('o.ActivoInactivo', 0)
                ->where('osd.IdCliente', $clienteId)
                ->where('osd.IdSucursal', $sucursalId)
                ->where('opc.IdCliente', $clienteId)
                ->where('opc.Ciudad', 1);

            if (strlen($buscar) >= 2) {
                $query->where(function ($q) use ($buscar) {
                    $q->where('i.Nombre', 'LIKE', "%{$buscar}%")
                      ->orWhere('i.CI_NIT', 'LIKE', "%{$buscar}%");
                });
            }

            $operadores = $query
                ->select('o.IdOperador', 'i.Nombre', 'i.CI_NIT')
                ->orderBy('i.Nombre')
                ->distinct()
                ->limit(200)
                ->get();

            if ($operadores->isEmpty()) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $idsOperadores = $operadores->pluck('IdOperador')->toArray();

            // 2. Buscar sus sucursales de entrega
            $sucursalesPorOperador = SucursalEntrega::porContexto()
                ->whereIn('IdOperador', $idsOperadores)
                ->orderBy('Nombre')
                ->get()
                ->groupBy('IdOperador');

            // 3. Armar resultado
            $resultado = $operadores->map(function ($op) use ($sucursalesPorOperador) {
                $sucursales = $sucursalesPorOperador[$op->IdOperador] ?? collect();

                return [
                    'IdOperador' => (int) $op->IdOperador,
                    'Nombre'     => $op->Nombre ?? 'Sin nombre',
                    'CI_NIT'     => $op->CI_NIT ?? '',
                    'Sucursales' => $sucursales->map(fn ($s) => [
                        'IdSucursalEntrega' => (int) $s->IdSucursalEntrega,
                        'IdOperador'        => (int) $s->IdOperador,
                        'Nombre'            => $s->Nombre,
                        'Direccion'         => $s->Direccion,
                        'Ubicacion'         => $s->Ubicacion,
                        'ActivoInactivo'    => (int) $s->ActivoInactivo,
                    ])->values(),
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $resultado,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al obtener operadores sucursales: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ============================================================
    // CREAR (recibe IdOperador del operador seleccionado)
    // ============================================================
    public function store(Request $request)
    {
        $request->validate([
            'IdOperador' => 'required|integer',
            'Nombre'     => 'required|string|max:100',
            'Direccion'  => 'required|string|max:255',
            'Ubicacion'  => 'nullable|string|max:500',
        ]);

        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        if (!$clienteId || !$sucursalId) {
            return response()->json(['success' => false, 'message' => 'Sesión inválida.'], 401);
        }

        try {
            // Validar que el operador destino sea Ciudad en este contexto
            $esCiudad = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('operacion_pedidos_operadores_clientes')
                ->where('IdOperador', $request->IdOperador)
                ->where('IdCliente', $clienteId)
                ->where('Ciudad', 1)
                ->exists();

            if (!$esCiudad) {
                return response()->json([
                    'success' => false,
                    'message' => 'El operador no es de Ciudad en este contexto.',
                ], 422);
            }

            $existe = SucursalEntrega::porContexto()
                ->where('IdOperador', $request->IdOperador)
                ->where('Nombre', trim($request->Nombre))
                ->exists();

            if ($existe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ese operador ya tiene una sucursal con ese nombre.',
                ], 422);
            }

            $sucursal = SucursalEntrega::create([
                'IdCliente'         => $clienteId,
                'IdSucursal'        => $sucursalId,
                'IdOperador'        => $request->IdOperador,
                'Nombre'            => trim($request->Nombre),
                'Direccion'         => trim($request->Direccion),
                'Ubicacion'         => $request->Ubicacion ? trim($request->Ubicacion) : null,
                'ActivoInactivo'    => 1,
                'IdOperadorInserta' => $operadorId,
                'FechaInserta'      => Carbon::now('America/La_Paz'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sucursal de entrega creada correctamente.',
                'data'    => $sucursal,
            ]);

        } catch (\Exception $e) {
            Log::error('Error crear sucursal entrega: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    // ============================================================
    // ACTUALIZAR
    // ============================================================
    public function update(Request $request, $id)
    {
        $request->validate([
            'Nombre'    => 'required|string|max:100',
            'Direccion' => 'required|string|max:255',
            'Ubicacion' => 'nullable|string|max:500',
        ]);

        $operadorId = session('operador_id');

        try {
            $sucursal = SucursalEntrega::porContexto()
                ->where('IdSucursalEntrega', $id)
                ->first();

            if (!$sucursal) {
                return response()->json(['success' => false, 'message' => 'Sucursal no encontrada.'], 404);
            }

            $existe = SucursalEntrega::porContexto()
                ->where('IdOperador', $sucursal->IdOperador)
                ->where('Nombre', trim($request->Nombre))
                ->where('IdSucursalEntrega', '!=', $id)
                ->exists();

            if ($existe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ese operador ya tiene otra sucursal con ese nombre.',
                ], 422);
            }

            $sucursal->update([
                'Nombre'              => trim($request->Nombre),
                'Direccion'           => trim($request->Direccion),
                'Ubicacion'           => $request->Ubicacion ? trim($request->Ubicacion) : null,
                'IdOperadorActualiza' => $operadorId,
                'FechaActualiza'      => Carbon::now('America/La_Paz'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sucursal actualizada.',
                'data'    => $sucursal->fresh(),
            ]);

        } catch (\Exception $e) {
            Log::error('Error actualizar sucursal entrega: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    // ============================================================
    // TOGGLE ACTIVO
    // ============================================================
    public function toggleActivo($id)
    {
        $operadorId = session('operador_id');

        try {
            $sucursal = SucursalEntrega::porContexto()
                ->where('IdSucursalEntrega', $id)
                ->first();

            if (!$sucursal) {
                return response()->json(['success' => false, 'message' => 'Sucursal no encontrada.'], 404);
            }

            $nuevoEstado = $sucursal->ActivoInactivo == 1 ? 0 : 1;

            $sucursal->update([
                'ActivoInactivo'      => $nuevoEstado,
                'IdOperadorActualiza' => $operadorId,
                'FechaActualiza'      => Carbon::now('America/La_Paz'),
            ]);

            return response()->json([
                'success' => true,
                'message' => $nuevoEstado == 1 ? 'Sucursal activada.' : 'Sucursal inactivada.',
                'data'    => $sucursal->fresh(),
            ]);

        } catch (\Exception $e) {
            Log::error('Error toggle sucursal entrega: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }
}