<?php
// app/Http/Controllers/PuntoVenta/ComandaController.php

namespace App\Http\Controllers\PuntoVenta;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Impuestos\VentaComanda;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ComandaController extends Controller
{
    protected $timezoneService;

    public function __construct(TimezoneService $timezoneService)
    {
        $this->timezoneService = $timezoneService;
    }

    /**
     * Enviar a cocina solo los ítems nuevos
     */
    public function enviarACocina(Request $request)
    {
        $request->validate([
            'venta_id' => 'required|integer',
            'notas' => 'nullable|string|max:255',
        ]);

        try {
            $ventaId = $request->venta_id;
            $clienteId = session('cliente_id');
            $sucursalId = session('cliente_sucursal_id');
            $operadorId = session('operador_id');
            $fechaActual = $this->timezoneService->getFechaHoraActual();

            $mesaId = session('venta_tactil_mesa_id');
            if (!$mesaId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta venta no es de mesa, no se envía a cocina',
                ], 400);
            }

            // 🔥 Validar que la venta pertenezca a esta empresa
            $venta = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdVentas', $ventaId)
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->where('ActivoInactivo', 0)
                ->first();

            if (!$venta) {
                return response()->json([
                    'success' => false,
                    'message' => 'Venta no encontrada o ya finalizada',
                ], 400);
            }

            // 🔥 Solo ítems NO enviados, filtrados por contexto
            $itemsPendientes = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_detalle as d')
                ->join('inventario_relacion_ventainventario as p', 'd.idrelacionventainventario', '=', 'p.IdDetalleProducto')
                ->leftJoin('impuestos_ventas_items_enviados as e', 'e.IdDetalleVenta', '=', 'd.idventasdetalle')
                ->where('d.idventas', $ventaId)
                ->whereNull('e.IdItemEnviado')
                ->select(
                    'd.idventasdetalle as id_detalle',
                    'd.idrelacionventainventario as id_producto',
                    'p.Detalle as nombre_producto',
                    'd.unidades',
                    'd.preciounidades as precio',
                    'd.personalizacion'
                )
                ->get();

            if ($itemsPendientes->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No hay productos nuevos para enviar',
                ], 400);
            }

            $numeroMesa = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_mesas')
                ->where('IdMesa', $mesaId)
                ->where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->value('Numero');

            DB::connection('mysql_gestion_comercial_alimentos')->beginTransaction();

            $comandaId = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_comandas')
                ->insertGetId([
                    'IdVentas' => $ventaId,
                    'IdMesa' => $mesaId,
                    'NumeroMesa' => $numeroMesa,
                    'IdMesero' => $operadorId,
                    'Estado' => VentaComanda::ESTADO_PENDIENTE,
                    'Notas' => $request->notas,
                    'FechaPedido' => $fechaActual,
                    'IdCliente' => $clienteId,
                    'IdSucursal' => $sucursalId,
                ]);

            foreach ($itemsPendientes as $item) {
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas_comandas_detalle')
                    ->insert([
                        'IdComanda' => $comandaId,
                        'IdDetalleVenta' => $item->id_detalle,
                        'IdProducto' => $item->id_producto,
                        'NombreProducto' => $item->nombre_producto,
                        'Unidades' => $item->unidades,
                        'PrecioUnitario' => $item->precio,
                        'Personalizacion' => $item->personalizacion,
                        'Notas' => null,
                    ]);

                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas_items_enviados')
                    ->insert([
                        'IdDetalleVenta' => $item->id_detalle,
                        'IdComanda' => $comandaId,
                    ]);
            }

            DB::connection('mysql_gestion_comercial_alimentos')->commit();

            Log::info('🍳 Comanda enviada a cocina', [
                'comanda_id' => $comandaId,
                'venta_id' => $ventaId,
                'mesa_id' => $mesaId,
                'items' => $itemsPendientes->count(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Comanda enviada a cocina',
                'comanda_id' => $comandaId,
                'items_enviados' => $itemsPendientes->count(),
            ]);

        } catch (\Exception $e) {
            DB::connection('mysql_gestion_comercial_alimentos')->rollBack();
            Log::error('❌ Error enviando a cocina: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Comandas activas (para pantalla de cocina)
     */
    public function pendientes()
    {
        $comandas = VentaComanda::porContexto()
            ->whereIn('Estado', ['pendiente', 'preparando', 'listo'])
            ->with(['detalles', 'mesa'])
            ->orderBy('FechaPedido', 'asc')
            ->limit(100) // 🔥 límite de seguridad
            ->get()
            ->map(function ($c) {
                return [
                    'id' => $c->IdComanda,
                    'venta_id' => $c->IdVentas,
                    'numero_mesa' => $c->NumeroMesa,
                    'estado' => $c->Estado,
                    'notas' => $c->Notas,
                    'fecha_pedido' => $c->FechaPedido?->format('H:i'),
                    'minutos_transcurridos' => $c->FechaPedido
                        ? (int) $c->FechaPedido->diffInMinutes(now())
                        : 0,
                    'items' => $c->detalles->map(fn($d) => [
                        'id' => $d->IdComandaDetalle,
                        'producto' => $d->NombreProducto,
                        'unidades' => (float) $d->Unidades,
                        'notas' => $d->Notas,
                    ]),
                ];
            });

        return response()->json([
            'success' => true,
            'comandas' => $comandas,
            'total' => $comandas->count(),
        ]);
    }

    /**
     * Cambiar estado de una comanda
     */
    public function cambiarEstado(Request $request, $id)
    {
        $request->validate([
            'estado' => 'required|in:pendiente,preparando,listo,entregado,cancelado',
        ]);

        try {
            $comanda = VentaComanda::porContexto()->findOrFail($id);
            $fechaActual = $this->timezoneService->getFechaHoraActual();

            $data = ['Estado' => $request->estado];

            if ($request->estado === VentaComanda::ESTADO_LISTO) {
                $data['FechaListo'] = $fechaActual;
            } elseif ($request->estado === VentaComanda::ESTADO_ENTREGADO) {
                $data['FechaEntrega'] = $fechaActual;
            }

            $comanda->update($data);

            return response()->json([
                'success' => true,
                'message' => "Comanda marcada como {$request->estado}",
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Vista de cocina
     */
    public function index()
    {
        return Inertia::render('Gestion/Impuestos/Comandas/Index');
    }
}