<?php

namespace App\Http\Controllers\Gestion\Inventario;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Inventario\ProductoHorneadoStock;
use App\Services\Inventario\HorneadoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class ProductoHorneadoController extends Controller
{
    protected HorneadoService $horneadoService;

    public function __construct(HorneadoService $horneadoService)
    {
        $this->horneadoService = $horneadoService;
    }

    /**
     * VISTA 1: listado de productos cocidos con stock disponible
     */
    public function index(Request $request)
    {
        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');

        $query = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_producto_horneado_stock as s')
            ->join('inventario_productodetalle as p', 's.IdProductoVendible', '=', 'p.IdProducto')
            ->where('s.IdCliente', $clienteId)
            ->where('s.IdSucursal', $sucursalId)
            ->where('p.ActivoInactivo', 0)
            ->select(
                's.IdStockHorneado',
                's.IdProductoVendible',
                'p.Codigo',
                'p.Descripcion as nombre',
                'p.Precio as precio',
                's.CantidadDisponible',
                's.FechaActualiza'
            );

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->where('p.Codigo', 'like', "%{$term}%")
                ->orWhere('p.Descripcion', 'like', "%{$term}%");
            });
        }

        $productos = $query->orderBy('p.Descripcion')->get();

        return Inertia::render('Gestion/Inventario/ProductoHorneado/Index', [
            'productos' => $productos,
            'filtros'   => ['search' => $request->search],
        ]);
    }

    /**
     * VISTA 2: formulario para cargar horneados + historial
     */
    public function cargar(Request $request)
    {
        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');

        // 🔥 Catálogo: productos de inventario_productodetalle (solo cliente, activos)
        // 🔥 Stock: solo el de la sucursal actual
        $productos = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_productodetalle as p')
            ->leftJoin('inventario_producto_horneado_stock as s', function ($j) use ($clienteId, $sucursalId) {
                $j->on('s.IdProductoVendible', '=', 'p.IdProducto')
                ->where('s.IdCliente', '=', $clienteId)
                ->where('s.IdSucursal', '=', $sucursalId);
            })
            ->where('p.IdCliente', $clienteId)
            ->where('p.ActivoInactivo', 0)
            ->orderBy('p.Descripcion')
            ->get([
                'p.IdProducto as id',
                'p.Codigo',
                'p.Descripcion as nombre',
                DB::raw('COALESCE(s.CantidadDisponible, 0) as stock_actual'),
            ]);

        // Historial: por cliente + sucursal actual
        $historial = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_producto_horneado_movimiento as m')
            ->join('inventario_productodetalle as p', 'm.IdProductoVendible', '=', 'p.IdProducto')
            ->where('m.IdCliente', $clienteId)
            ->where('m.IdSucursal', $sucursalId)
            ->orderByDesc('m.IdMovimiento')
            ->limit(200)
            ->get([
                'm.IdMovimiento', 'm.IdProductoVendible',
                'p.Descripcion as producto_nombre',
                'm.Tipo', 'm.Unidades', 'm.SaldoResultante',
                'm.Glosa', 'm.FechaHora', 'm.IdOperador',
            ]);

        \Log::info('🔎 cargar horneados', [
            'cliente_id'  => $clienteId,
            'sucursal_id' => $sucursalId,
            'productos'   => $productos->count(),
        ]);

        return Inertia::render('Gestion/Inventario/ProductoHorneado/Cargar', [
            'productosVendibles' => $productos,
            'historial'          => $historial,
        ]);
    }

    /**
     * API: POST sumar horneado
     */
    public function store(Request $request)
    {
        $request->validate([
            'id_producto_vendible' => 'required|integer|exists:inventario_productodetalle,IdProducto',
            'unidades' => 'required|numeric|min:0.001',
            'glosa' => 'nullable|string|max:200',
        ]);

        try {
            $resultado = $this->horneadoService->hornear(
                (int) session('cliente_id'),
                (int) session('cliente_sucursal_id'),
                (int) $request->id_producto_vendible,
                (float) $request->unidades,
                (int) session('operador_id'),
                $request->glosa ?: 'Producción de horneados'
            );

            return response()->json([
                'success' => true,
                'message' => 'Horneado registrado correctamente.',
                'saldo'   => $resultado['saldo'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * API: stock de un producto
     */
    public function getStock($idProductoVendible)
    {
        $stock = ProductoHorneadoStock::where('IdCliente', session('cliente_id'))
            ->where('IdSucursal', session('cliente_sucursal_id'))
            ->where('IdProductoVendible', $idProductoVendible)
            ->value('CantidadDisponible') ?? 0;

        return response()->json([
            'success' => true,
            'id_producto_vendible' => (int) $idProductoVendible,
            'cantidad_disponible' => (float) $stock,
        ]);
    }
    /**
     * API: lista de stock para polling (axios)
     */
    public function apiStock(Request $request)
    {
        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');

        $query = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_producto_horneado_stock as s')
            ->join('inventario_productodetalle as p', 's.IdProductoVendible', '=', 'p.IdProducto')
            ->where('s.IdCliente', $clienteId)
            ->where('s.IdSucursal', $sucursalId)
            ->where('p.ActivoInactivo', 0)
            ->select(
                's.IdStockHorneado',
                's.IdProductoVendible',
                'p.Codigo',
                'p.Descripcion as nombre',
                'p.Precio as precio',
                's.CantidadDisponible',
                's.FechaActualiza'
            );

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->where('p.Codigo', 'like', "%{$term}%")
                ->orWhere('p.Descripcion', 'like', "%{$term}%");
            });
        }

        return response()->json([
            'success'   => true,
            'productos' => $query->orderBy('p.Descripcion')->get(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * API: historial para polling (axios)
     */
    public function apiHistorial(Request $request)
    {
        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');

        $historial = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_producto_horneado_movimiento as m')
            ->join('inventario_productodetalle as p', 'm.IdProductoVendible', '=', 'p.IdProducto')
            ->where('m.IdCliente', $clienteId)
            ->where('m.IdSucursal', $sucursalId)
            ->orderByDesc('m.IdMovimiento')
            ->limit(200)
            ->get([
                'm.IdMovimiento', 'm.IdProductoVendible',
                'p.Descripcion as producto_nombre',
                'm.Tipo', 'm.Unidades', 'm.SaldoResultante',
                'm.Glosa', 'm.FechaHora', 'm.IdOperador',
            ]);

        return response()->json([
            'success'   => true,
            'historial' => $historial,
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}