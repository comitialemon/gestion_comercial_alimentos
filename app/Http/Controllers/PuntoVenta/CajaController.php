<?php
// app/Http/Controllers/PuntoVenta/CajaController.php

namespace App\Http\Controllers\PuntoVenta;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Impuestos\VentaFacturacionExterna;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CajaController extends Controller
{
    protected $timezoneService;

    public function __construct(TimezoneService $timezoneService)
    {
        $this->timezoneService = $timezoneService;
    }

    /**
     * 🔥 Lista de ventas de mesa pagadas pero no facturadas externamente
     */
    public function index()
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $fechaHoy = $this->timezoneService->getFechaActual();

        $ventas = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas as v')
            ->leftJoin('impuestos_ventas_facturacion_externa as fe', 'fe.IdVentas', '=', 'v.IdVentas')
            ->leftJoin('todos_identificador as i', 'i.IdIdentificador', '=', 'v.IdNIT')
            ->leftJoin('todos_operador as o', 'o.IdOperador', '=', 'v.IdOperadorIngresa')
            ->leftJoin('todos_identificador as oi', 'oi.IdIdentificador', '=', 'o.IdIdentificador')
            ->where('v.IdCliente', $clienteId)
            ->where('v.IdClienteSucursal', $sucursalId)
            ->where('v.ActivoInactivo', 1)                     // Ya pagada
            ->where('v.LugarVenta', 'LIKE', 'Mesa %')          // Solo mesas
            ->whereDate('v.FechaVenta', $fechaHoy)             // Solo hoy
            ->whereNull('fe.IdFacturacion')                    // Sin factura externa
            ->orderBy('v.FechaVenta', 'asc')
            ->select(
                'v.IdVentas as id',
                'v.TicketDia as ticket',
                'v.NumeroFactura as numero_factura_interno',
                'v.FechaVenta as fecha',
                'v.ImporteVenta as total',
                'v.LugarVenta as lugar',
                'i.CI_NIT as nit',
                'i.Nombre as cliente_nombre',
                'oi.Nombre as operador_nombre'
            )
            ->get()
            ->map(fn($v) => [
                'id' => $v->id,
                'ticket' => $v->ticket,
                'numero_factura_interno' => $v->numero_factura_interno,
                'fecha' => date('d/m/Y H:i', strtotime($v->fecha)),
                'hora' => date('H:i', strtotime($v->fecha)),
                'total' => (float) $v->total,
                'lugar' => $v->lugar,
                'nit' => $v->nit,
                'cliente_nombre' => $v->cliente_nombre,
                'operador_nombre' => $v->operador_nombre,
            ]);

        return Inertia::render('Gestion/Impuestos/Caja/Index', [
            'ventas' => $ventas,
            'fecha_hoy' => $fechaHoy,
        ]);
    }

    /**
     * 🔥 Guardar número de factura externa (la venta desaparece de la lista)
     */
    public function facturar(Request $request, $ventaId)
    {
        $request->validate([
            'numero_factura' => 'required|string|max:50',
        ]);

        try {
            $clienteId = session('cliente_id');
            $sucursalId = session('cliente_sucursal_id');
            $operadorId = session('operador_id');
            $fechaActual = $this->timezoneService->getFechaHoraActual();

            // Validar que la venta exista, esté pagada y sea de mesa
            $venta = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdVentas', $ventaId)
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->where('ActivoInactivo', 1)
                ->where('LugarVenta', 'LIKE', 'Mesa %')
                ->first();

            if (!$venta) {
                return response()->json([
                    'success' => false,
                    'message' => 'Venta no encontrada o no válida para facturar',
                ], 404);
            }

            // Verificar que no esté ya facturada
            $yaFacturada = VentaFacturacionExterna::porContexto()
                ->where('IdVentas', $ventaId)
                ->exists();

            if ($yaFacturada) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta venta ya fue facturada',
                ], 400);
            }

            VentaFacturacionExterna::create([
                'IdVentas' => $ventaId,
                'NumeroFactura' => $request->numero_factura,
                'IdOperadorFactura' => $operadorId,
                'FechaFactura' => $fechaActual,
                'IdCliente' => $clienteId,
                'IdSucursal' => $sucursalId,
            ]);

            Log::info('🧾 Venta facturada externamente', [
                'venta_id' => $ventaId,
                'numero_factura' => $request->numero_factura,
                'operador_id' => $operadorId,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Venta facturada correctamente',
            ]);

        } catch (\Exception $e) {
            Log::error('Error facturando venta: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
    /**
     * 🔥 Historial de ventas facturadas externamente
     */
    public function historial(Request $request)
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $filtroBusqueda = $request->get('q', '');
        $fechaDesde = $request->get('desde', null);
        $fechaHasta = $request->get('hasta', null);

        $query = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas as v')
            ->join('impuestos_ventas_facturacion_externa as fe', 'fe.IdVentas', '=', 'v.IdVentas')
            ->leftJoin('todos_identificador as i', 'i.IdIdentificador', '=', 'v.IdNIT')
            ->leftJoin('todos_operador as o', 'o.IdOperador', '=', 'v.IdOperadorIngresa')
            ->leftJoin('todos_identificador as oi', 'oi.IdIdentificador', '=', 'o.IdIdentificador')
            ->leftJoin('todos_operador as of', 'of.IdOperador', '=', 'fe.IdOperadorFactura')
            ->leftJoin('todos_identificador as ofi', 'ofi.IdIdentificador', '=', 'of.IdIdentificador')
            ->where('v.IdCliente', $clienteId)
            ->where('v.IdClienteSucursal', $sucursalId)
            ->where('v.ActivoInactivo', 1)
            ->where('v.LugarVenta', 'LIKE', 'Mesa %');

        // Filtros opcionales
        if ($fechaDesde) {
            $query->whereDate('v.FechaVenta', '>=', $fechaDesde);
        }
        if ($fechaHasta) {
            $query->whereDate('v.FechaVenta', '<=', $fechaHasta);
        }
        if ($filtroBusqueda) {
            $query->where(function ($q) use ($filtroBusqueda) {
                $q->where('v.TicketDia', 'LIKE', "%{$filtroBusqueda}%")
                ->orWhere('fe.NumeroFactura', 'LIKE', "%{$filtroBusqueda}%")
                ->orWhere('v.LugarVenta', 'LIKE', "%{$filtroBusqueda}%")
                ->orWhere('i.Nombre', 'LIKE', "%{$filtroBusqueda}%")
                ->orWhere('i.CI_NIT', 'LIKE', "%{$filtroBusqueda}%");
            });
        }

        $ventas = $query
            ->orderBy('fe.FechaFactura', 'desc')
            ->select(
                'v.IdVentas as id',
                'v.TicketDia as ticket',
                'v.FechaVenta as fecha',
                'v.ImporteVenta as total',
                'v.LugarVenta as lugar',
                'i.CI_NIT as nit',
                'i.Nombre as cliente_nombre',
                'oi.Nombre as operador_nombre',
                'fe.IdFacturacion as id_facturacion',
                'fe.NumeroFactura as numero_factura',
                'fe.FechaFactura as fecha_factura',
                'ofi.Nombre as facturado_por'
            )
            ->paginate(50)
            ->withQueryString();

        // Transformar para la vista
        $ventas->getCollection()->transform(function ($v) {
            return [
                'id' => $v->id,
                'ticket' => $v->ticket,
                'fecha' => $v->fecha ? date('d/m/Y H:i', strtotime($v->fecha)) : null,
                'total' => (float) $v->total,
                'lugar' => $v->lugar,
                'nit' => $v->nit,
                'cliente_nombre' => $v->cliente_nombre,
                'operador_nombre' => $v->operador_nombre,
                'id_facturacion' => $v->id_facturacion,
                'numero_factura' => $v->numero_factura,
                'fecha_factura' => $v->fecha_factura ? date('d/m/Y H:i', strtotime($v->fecha_factura)) : null,
                'facturado_por' => $v->facturado_por,
            ];
        });

        return Inertia::render('Gestion/Impuestos/Caja/Historial', [
            'ventas' => $ventas,
            'filtros' => [
                'q' => $filtroBusqueda,
                'desde' => $fechaDesde,
                'hasta' => $fechaHasta,
            ],
        ]);
    }
}