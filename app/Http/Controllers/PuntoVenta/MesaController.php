<?php
// app/Http/Controllers/PuntoVenta/MesaController.php

namespace App\Http\Controllers\PuntoVenta;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Impuestos\Mesa;
use App\Models\Gestion\Impuestos\MesaZona;
use App\Models\Gestion\Impuestos\Venta;
use App\Models\Gestion\Impuestos\Comisionista;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MesaController extends Controller
{
    protected $timezoneService;

    public function __construct(TimezoneService $timezoneService)
    {
        $this->timezoneService = $timezoneService;
    }

    /**
     * Grid de mesas
     */
    public function index()
    {
        $mesas = Mesa::porContexto()
            ->activas()
            ->orderBy('Orden')
            ->orderBy('Numero')
            ->get()
            ->map(function ($mesa) {
                $totalConsumido = 0;
                $tiempoAbierto = null;

                if ($mesa->IdVentaActiva) {
                    $totalConsumido = (float) DB::connection('mysql_gestion_comercial_alimentos')
                        ->table('impuestos_ventas_detalle')
                        ->where('idventas', $mesa->IdVentaActiva)
                        ->sum('totalbolivianos');

                    $fechaVenta = DB::connection('mysql_gestion_comercial_alimentos')
                        ->table('impuestos_ventas')
                        ->where('IdVentas', $mesa->IdVentaActiva)
                        ->where('IdCliente', session('cliente_id'))
                        ->where('IdClienteSucursal', session('cliente_sucursal_id'))
                        ->value('FechaVenta');

                    if ($fechaVenta) {
                        $tiempoAbierto = \Carbon\Carbon::parse($fechaVenta)->diffForHumans(now(), true);
                    }
                }

                return [
                    'id' => $mesa->IdMesa,
                    'numero' => $mesa->Numero,
                    'nombre' => $mesa->Nombre,
                    'capacidad' => $mesa->Capacidad,
                    'estado' => $mesa->Estado,
                    'id_venta_activa' => $mesa->IdVentaActiva,
                    'total_consumido' => $totalConsumido,
                    'tiempo_abierto' => $tiempoAbierto,
                ];
            });

        return Inertia::render('Gestion/Impuestos/Mesas/Index', [
            'mesas' => $mesas,
        ]);
    }

    /**
     * Vista de gestión (crear/editar mesas y zonas)
     */
    public function gestion()
    {
        $mesas = Mesa::porContexto()
            ->activas()
            ->with('zona')
            ->orderBy('Orden')
            ->orderBy('Numero')
            ->get()
            ->map(fn($m) => [
                'id' => $m->IdMesa,
                'numero' => $m->Numero,
                'nombre' => $m->Nombre,
                'capacidad' => $m->Capacidad,
                'estado' => $m->Estado,
                'id_zona' => $m->IdZona,
                'zona_nombre' => $m->zona->Nombre ?? null,
                'id_comisionista' => $m->IdComisionista,
            ]);

        $zonas = MesaZona::porContexto()
            ->activas()
            ->orderBy('Orden')
            ->get()
            ->map(fn($z) => [
                'id' => $z->IdZona,
                'nombre' => $z->Nombre,
                'color' => $z->Color,
            ]);

        $comisionistas = Comisionista::porContexto()
            ->with('identificador')
            ->orderBy('IdComisionista')
            ->get()
            ->map(fn($c) => [
                'id' => $c->IdComisionista,
                'nombre' => $c->identificador->Nombre ?? 'Sin nombre',
            ]);

        return Inertia::render('Gestion/Impuestos/Mesas/Gestion', [
            'mesas' => $mesas,
            'zonas' => $zonas,
            'comisionistas' => $comisionistas,
        ]);
    }

    /**
     * Abrir mesa (crear venta o reanudar)
     */
    public function abrir($id)
    {
        $mesa = Mesa::porContexto()->activas()->findOrFail($id);

        // Si ya tiene venta activa → reanudar
        if ($mesa->IdVentaActiva) {
            $venta = Venta::where('IdVentas', $mesa->IdVentaActiva)
                ->where('IdCliente', session('cliente_id'))
                ->where('IdClienteSucursal', session('cliente_sucursal_id'))
                ->first();

            if ($venta && $venta->ActivoInactivo == 0) {
                session([
                    'venta_tactil_id' => $venta->IdVentas,
                    'venta_tactil_lugar_id' => $mesa->IdMesa,
                    'venta_tactil_comisionista_id' => $venta->IdComisionista,
                    'venta_tactil_modo' => 'mesa',
                    'venta_tactil_mesa_id' => $mesa->IdMesa,
                ]);

                return redirect()->route('venta-tactil.index')
                    ->with('info', "Reanudando mesa {$mesa->Numero}");
            }
        }

        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');
        $fechaActual = $this->timezoneService->getFechaHoraActual();

        // 🔥 Comisionista de la mesa
        $comisionistaId = $mesa->IdComisionista ?? 0;

        // 🔥 NIT: buscar el identificador "SIN NOMBRE" (CI_NIT = 0)
        $idNIT = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_identificador')
            ->where('CI_NIT', 0)
            ->value('IdIdentificador') ?? 0;

        $ventaId = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas')
            ->insertGetId([
                'IdCliente' => $clienteId,
                'IdClienteSucursal' => $sucursalId,
                'IdOperadorIngresa' => $operadorId,
                'IdOperadorActualiza' => $operadorId,
                'FechaVenta' => $fechaActual,
                'FechaUltimaActualizcion' => $fechaActual,
                'LugarVenta' => $mesa->Nombre ?? ("Mesa " . $mesa->Numero),
                'IdComisionista' => $comisionistaId,
                'IdNIT' => $idNIT,
                'IdEstado' => 1,
                'ActivoInactivo' => 0,
                'NumeroFactura' => 0,
                'NumeroAutorizacion' => '0',
                'CodigoControl' => '0',
                'ImporteVenta' => 0,
                'ImporteExcento' => 0,
                'ImporteExportaciones' => 0,
                'ImporteTasaCero' => 0,
                'ImporteDescuentos' => 0,
                'TicketDia' => 0,
                'Entrega' => 0,
                'LiquidadoVendedor' => 0,
                'Observacion' => '',
            ]);

        $mesa->update([
            'Estado' => Mesa::ESTADO_OCUPADA,
            'IdVentaActiva' => $ventaId,
        ]);

        session([
            'venta_tactil_id' => $ventaId,
            'venta_tactil_lugar_id' => $mesa->IdMesa,
            'venta_tactil_comisionista_id' => $comisionistaId ?: null,
            'venta_tactil_modo' => 'mesa',
            'venta_tactil_mesa_id' => $mesa->IdMesa,
        ]);

        return redirect()->route('venta-tactil.index')
            ->with('success', "Mesa {$mesa->Numero} abierta");
    }

    /**
     * Ver consumo de la mesa
     */
    public function detalle($id)
    {
        $mesa = Mesa::porContexto()->activas()->findOrFail($id);

        if (!$mesa->IdVentaActiva) {
            return redirect()->route('mesas.index')
                ->with('warning', 'Esta mesa no tiene venta activa');
        }

        $venta = Venta::where('IdVentas', $mesa->IdVentaActiva)
            ->where('IdCliente', session('cliente_id'))
            ->where('IdClienteSucursal', session('cliente_sucursal_id'))
            ->firstOrFail();

        $productos = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_detalle as d')
            ->join('inventario_relacion_ventainventario as p', 'd.idrelacionventainventario', '=', 'p.IdDetalleProducto')
            ->where('d.idventas', $venta->IdVentas)
            ->select(
                'd.idventasdetalle as id',
                'p.Detalle as nombre',
                'd.unidades',
                'd.preciounidades',
                'd.totalbolivianos'
            )
            ->get();

        return Inertia::render('Gestion/Impuestos/Mesas/Detalle', [
            'mesa' => [
                'id' => $mesa->IdMesa,
                'numero' => $mesa->Numero,
                'nombre' => $mesa->Nombre,
            ],
            'venta_id' => $venta->IdVentas,
            'productos' => $productos,
            'total' => (float) $productos->sum('totalbolivianos'),
        ]);
    }

    /**
     * Liberar mesa manualmente
     */
    public function liberar($id)
    {
        $mesa = Mesa::porContexto()->activas()->findOrFail($id);
        $mesa->update([
            'Estado' => Mesa::ESTADO_LIBRE,
            'IdVentaActiva' => null,
        ]);

        return redirect()->route('mesas.index')
            ->with('success', 'Mesa liberada');
    }

    /**
     * Crear mesa
     */
    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'nullable|string|max:100',
            'id_zona' => 'nullable|integer',
            'capacidad' => 'nullable|integer|min:1',
            'id_comisionista' => 'nullable|integer',
        ]);

        $ultimoNumero = Mesa::porContexto()->activas()->max('Numero');
        $numero = ($ultimoNumero ?? 0) + 1;

        Mesa::create([
            'Numero' => $numero,
            'Nombre' => $request->nombre ?: "Mesa {$numero}",
            'IdZona' => $request->id_zona ?: null,
            'IdComisionista' => $request->id_comisionista ?: null,
            'Capacidad' => $request->capacidad ?? 4,
            'Estado' => Mesa::ESTADO_LIBRE,
            'IdVentaActiva' => null,
            'IdCliente' => session('cliente_id'),
            'IdSucursal' => session('cliente_sucursal_id'),
            'Activo' => 1,
            'Orden' => 0,
        ]);

        return back()->with('success', "Mesa {$numero} creada correctamente");
    }

    /**
     * Editar mesa
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'nombre' => 'nullable|string|max:100',
            'id_zona' => 'nullable|integer',
            'capacidad' => 'nullable|integer|min:1',
            'id_comisionista' => 'nullable|integer',
        ]);

        $mesa = Mesa::porContexto()->findOrFail($id);

        $mesa->update([
            'Nombre' => $request->nombre ?: $mesa->Nombre,
            'IdZona' => $request->id_zona ?: null,
            'IdComisionista' => $request->id_comisionista ?: null,
            'Capacidad' => $request->capacidad ?? $mesa->Capacidad,
        ]);

        return back()->with('success', 'Mesa actualizada');
    }

    /**
     * Eliminar mesa
     */
    public function destroy($id)
    {
        $mesa = Mesa::porContexto()->findOrFail($id);

        if ($mesa->Estado !== Mesa::ESTADO_LIBRE) {
            return back()->with('error', 'No puedes eliminar una mesa ocupada. Libérala primero.');
        }

        $mesa->update(['Activo' => 0]);

        return back()->with('success', 'Mesa eliminada');
    }

    /**
     * Crear zona
     */
    public function storeZona(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:100',
            'color' => 'nullable|string|max:20',
        ]);

        MesaZona::create([
            'Nombre' => $request->nombre,
            'Color' => $request->color,
            'Orden' => 0,
            'Activo' => 1,
            'IdCliente' => session('cliente_id'),
            'IdSucursal' => session('cliente_sucursal_id'),
        ]);

        return back()->with('success', 'Zona creada');
    }

    /**
     * Eliminar zona
     */
    public function destroyZona($id)
    {
        $zona = MesaZona::porContexto()->findOrFail($id);

        $tieneMesas = Mesa::porContexto()
            ->activas()
            ->where('IdZona', $id)
            ->exists();

        if ($tieneMesas) {
            return back()->with('error', 'No puedes eliminar una zona con mesas activas');
        }

        $zona->update(['Activo' => 0]);

        return back()->with('success', 'Zona eliminada');
    }
}