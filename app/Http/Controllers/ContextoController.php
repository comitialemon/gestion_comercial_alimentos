<?php
// app/Http/Controllers/ContextoController.php

namespace App\Http\Controllers;

use App\Models\Gestion\Todos\Turno;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ContextoController extends Controller
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }
    private function f() { return DB::connection('facturacion'); }

    public function index(Request $request)
    {
        $operadorId = (int) $request->session()->get('operador_id');

        // 🔥 ¿Venimos de un dominio específico?
        $dominioEmpresaId = $request->session()->get('dominio_empresa_id');

        $query = $this->g()
            ->table('todos_cliente as c')
            ->join('todos_operador_sucursaldb as os', 'os.IdCliente', '=', 'c.IdCliente')
            ->where('os.IdOperador', $operadorId)
            ->selectRaw('c.IdCliente as id, c.Nombre as nombre, c.NIT as nit, c.facturacion_habilitada')
            ->distinct()
            ->orderBy('c.Nombre');

        // 🔥 Si entró por dominio, filtrar SOLO esa empresa
        if ($dominioEmpresaId) {
            $query->where('c.IdCliente', $dominioEmpresaId);
        }

        $empresas = $query->get();

        return Inertia::render('Contexto/Index', [
            'empresas' => $empresas,
            'selected' => [
                'empresa_id'  => session('cliente_id'),
                'sucursal_id' => session('cliente_sucursal_id'),
            ],
            'isSuper' => (int) session('operador_tipo_id') === 1,
            'dominioEmpresaId' => $dominioEmpresaId,
        ]);
    }

    public function sucursales(Request $request, $empresaId)
    {
        $operadorId = (int) $request->session()->get('operador_id');

        $sucursales = $this->g()
            ->table('todos_cliente_sucursal as s')
            ->join('todos_operador_sucursaldb as os', function ($j) {
                $j->on('os.IdSucursal', '=', 's.IdClienteSucursal')
                  ->on('os.IdCliente', '=', 's.IdCliente');
            })
            ->where('os.IdOperador', $operadorId)
            ->where('os.IdCliente',  (int) $empresaId)
            ->selectRaw('s.IdClienteSucursal as id, s.Nombre as nombre, s.NumeroSucursal as numero, s.facturacion_habilitada')
            ->orderBy('s.Nombre')
            ->get();

        return response()->json($sucursales);
    }

    /**
     * 🔥 NUEVO: Turnos activos de una sucursal.
     * Devuelve los turnos + cuál se sugiere según la hora actual.
     */
    public function turnos(Request $request, $empresaId, $sucursalId)
    {
        $idCliente  = (int) $empresaId;
        $idSucursal = (int) $sucursalId;

        $turnos = Turno::activosDeSucursal($idCliente, $idSucursal)
            ->map(function ($t) {
                return [
                    'id'          => (int) $t->IdTurno,
                    'nombre'      => $t->Nombre,
                    'hora_inicio' => $t->HoraInicio,
                    'hora_fin'    => $t->HoraFin,
                    'etiqueta'    => $t->nombre_con_horario,
                ];
            })
            ->values();

        // Sugerir turno por hora actual
        $sugerido = Turno::sugeridoPorHora($idCliente, $idSucursal);

        return response()->json([
            'usa_turnos'      => $turnos->isNotEmpty(),
            'turnos'          => $turnos,
            'turno_sugerido'  => $sugerido ? (int) $sugerido->IdTurno : null,
        ]);
    }

    public function store(Request $request)
    {
        // 🔥 RECIBIR DATOS DE FORM DATA O JSON
        $empresaId  = $request->input('empresa_id');
        $sucursalId = $request->input('sucursal_id');

        if (!$empresaId || !$sucursalId) {
            return response()->json(['error' => 'Faltan datos'], 422);
        }

        $data = [
            'empresa_id'  => $empresaId,
            'sucursal_id' => $sucursalId,
        ];

        $operadorId = (int) $request->session()->get('operador_id');

        $asignada = $this->g()->table('todos_operador_sucursaldb')
            ->where('IdOperador', $operadorId)
            ->where('IdCliente',  $data['empresa_id'])
            ->where('IdSucursal', $data['sucursal_id'])
            ->exists();

        if (! $asignada) {
            return response()->json(['error' => 'No tienes asignada esa empresa/sucursal.'], 422);
        }

        $empresa = $this->g()->table('todos_cliente')
            ->where('IdCliente', $data['empresa_id'])
            ->select('IdCliente','Nombre','NIT', 'facturacion_habilitada')
            ->first();

        $sucursal = $this->g()->table('todos_cliente_sucursal')
            ->where('IdClienteSucursal', $data['sucursal_id'])
            ->select('IdClienteSucursal','Nombre','NumeroSucursal', 'facturacion_habilitada')
            ->first();

        // ====================================================
        // 🔥 TURNO: validar y guardar en sesión (si aplica)
        // ====================================================
        $idCliente  = (int) $empresa?->IdCliente;
        $idSucursal = (int) $sucursal?->IdClienteSucursal;

        $usaTurnos = Turno::sucursalUsaTurnos($idCliente, $idSucursal);

        if ($usaTurnos) {
            $turnoId = $request->input('turno_id');

            if (!$turnoId) {
                return response()->json([
                    'error' => 'Esta sucursal requiere seleccionar un turno.'
                ], 422);
            }

            // Validar que el turno pertenezca a esta sucursal y esté activo
            $turno = Turno::deSucursal($idCliente, $idSucursal)
                ->activo()
                ->where('IdTurno', (int) $turnoId)
                ->first();

            if (!$turno) {
                return response()->json([
                    'error' => 'El turno seleccionado no es válido para esta sucursal.'
                ], 422);
            }

            session([
                'turno_id'     => (int) $turno->IdTurno,
                'turno_nombre' => $turno->Nombre,
                'turno_hora_inicio' => $turno->HoraInicio,
                'turno_hora_fin'    => $turno->HoraFin,
            ]);
        } else {
            // Sucursal sin turnos → limpiar por si venía de una con turno
            session()->forget([
                'turno_id', 'turno_nombre',
                'turno_hora_inicio', 'turno_hora_fin',
            ]);
        }

        // ====================================================
        // Guardar contexto (empresa/sucursal) en sesión
        // ====================================================
        session([
            'cliente_id'             => (int)$empresa?->IdCliente,
            'cliente_nombre'         => $empresa?->Nombre,
            'cliente_nit'            => $empresa?->NIT,
            'cliente_sucursal_id'    => (int)$sucursal?->IdClienteSucursal,
            'cliente_sucursal_nombre'=> $sucursal?->Nombre,
            'cliente_sucursal_numero'=> $sucursal?->NumeroSucursal,
            'tiene_facturacion'      => (bool)$sucursal?->facturacion_habilitada,
            'global_empresa_nombre'  => $empresa?->Nombre,
            'global_sucursal_nombre' => $sucursal?->Nombre,
            'global_sucursal_numero' => $sucursal?->NumeroSucursal,
        ]);

        foreach (array_keys(session()->all()) as $k) {
            if (str_starts_with($k, 'menu_tree_')) session()->forget($k);
        }

        $tieneFacturacion = (bool)$sucursal?->facturacion_habilitada;

        if ($tieneFacturacion) {
            $mapEmp = $this->f()->table('map_cliente_empresa')
                ->where('idClienteGestion', (int)$empresa?->IdCliente)
                ->first();

            $mapSuc = $this->f()->table('map_sucursal_sucursal')
                ->where('idClienteSucursalGestion', (int)$sucursal?->IdClienteSucursal)
                ->first();

            if ($mapEmp && $mapSuc) {
                $empresaFact = $this->f()->table('empresa')
                    ->where('idEmpresa', $mapEmp->idEmpresa)
                    ->first();

                $sucursalFact = $this->f()->table('sucursal')
                    ->where('idSucursal', $mapSuc->idSucursal)
                    ->first();

                session([
                    'empresa_id_facturacion'  => (int)$mapEmp->idEmpresa,
                    'sucursal_id_facturacion' => (int)$mapSuc->idSucursal,
                    'sucursal_nombre'         => $sucursalFact?->nombre ?? $sucursal?->Nombre,
                    'sucursal_numero'         => $sucursalFact?->codigo ?? $sucursal?->NumeroSucursal,
                    'ambiente_facturacion'    => $empresaFact?->ambiente,
                    'modalidad_facturacion'   => $empresaFact?->modalidad,
                ]);

                session()->forget(['punto_venta_id', 'punto_venta_codigo', 'punto_venta_nombre']);

                return response()->json([
                    'success' => true,
                    'redirect' => route('contexto.pdv.index')
                ]);
            } else {
                session(['error_facturacion' => 'Facturación habilitada sin mapeo']);
                return response()->json([
                    'success' => true,
                    'redirect' => route('oficial.index'),
                    'warning' => 'Facturación no configurada'
                ]);
            }
        }

        session()->forget(['empresa_id_facturacion', 'sucursal_id_facturacion', 'punto_venta_id', 'punto_venta_codigo', 'punto_venta_nombre']);

        return response()->json([
            'success' => true,
            'redirect' => route('oficial.index')
        ]);
    }
}