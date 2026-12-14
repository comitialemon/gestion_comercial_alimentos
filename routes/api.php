<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\VentaTactilController;
use App\Http\Controllers\Api\PagoController;
use App\Http\Controllers\PuntoVenta\PagoVentaController;
use App\Models\Gestion\Inventario\ProductoAprobacionVoto;
use App\Models\Gestion\Contabilidad\ContaCuenta;
use App\Models\Gestion\Contabilidad\FactorCambio;
use App\Http\Controllers\Gestion\Inventario\ProductoVentaController;
use App\Http\Controllers\Operacion\Produccion\CronogramaController;
use App\Http\Controllers\Operacion\Pedidos\HoraLimiteController;
use App\Http\Controllers\Gestion\Banco\BancoGanaderoWebhookController;
use App\Http\Controllers\Gestion\Menu\Notificaciones\NotificacionController;
use App\Http\Controllers\Gestion\Inventario\ProductoHorneadoController;
use App\Http\Controllers\Gestion\Inventario\PreciosApiController;
use App\Http\Controllers\Gestion\Inventario\PreciosController;

// ============================================================
// APIS INTERNAS (con sesión)
// ============================================================
Route::middleware(['web', 'auth.operador'])->group(function () {
    
    // ==================== VENTA TÁCTIL - ENDPOINTS ====================
    Route::prefix('venta-tactil')->group(function () {
        Route::get('/precio/{idProducto}', [VentaTactilController::class, 'getPrecio']);
        Route::post('/agregar', [VentaTactilController::class, 'agregarProducto']);
        Route::get('/carrito', [VentaTactilController::class, 'getCarrito']);
        Route::put('/carrito/{itemId}', [VentaTactilController::class, 'actualizarCantidad']);
        Route::delete('/carrito/{itemId}', [VentaTactilController::class, 'eliminarProducto']);
        Route::delete('/cancelar', [VentaTactilController::class, 'cancelarVenta']);
    });
    
    // ==================== 🔥 PAGO - ENDPOINTS COMPARTIDOS ====================
    Route::prefix('pago')->group(function () {
        Route::get('/metodos-con-facturacion', [PagoController::class, 'getMetodosPagoConFacturacion']);
        Route::post('/procesar-con-facturacion', [PagoController::class, 'procesarPagoConFacturacion']);
        Route::get('/conceptos-sin-facturacion', [PagoController::class, 'getConceptosSinFacturacion']);
        Route::post('/procesar-sin-facturacion', [\App\Http\Controllers\PuntoVenta\PagoVentaController::class, 'procesarPagoSinFacturacion']);
        Route::post('/verificar-nit', [PagoController::class, 'verificarNit']);
        Route::get('/buscar-identificador', [PagoController::class, 'buscarIdentificador']);
    });
    Route::get('/venta/{ventaId}/nit-predefinido', [PagoVentaController::class, 'getNitPredefinido']);

    // ==================== INVENTARIO - ENDPOINTS API ====================
    Route::prefix('inventario')->group(function () {
        Route::get('/stock/{idProducto}', [App\Http\Controllers\Gestion\Inventario\InventarioActualController::class, 'getStockProducto']);
        Route::get('/movimientos/{idProducto}', [App\Http\Controllers\Gestion\Inventario\InventarioActualController::class, 'getMovimientosProducto']);
    });

    // ==================== PRODUCTOS HORNEADOS ====================
    Route::get('/productos-horneados/stock/{idProductoVendible}', [ProductoHorneadoController::class, 'getStock']);
    Route::get('/productos-horneados/buscar', [ProductoHorneadoController::class, 'buscarProductos']);
    Route::get('/productos-horneados/stock-lista', [ProductoHorneadoController::class, 'apiStock']);
    Route::get('/productos-horneados/historial-lista', [ProductoHorneadoController::class, 'apiHistorial']);
    // ==================== REPORTE INVENTARIO ====================
    Route::get('/inventario/reporte-movimientos', [App\Http\Controllers\Gestion\Inventario\ReporteInventarioController::class, 'getMovimientos']);
    
    // ==================== CRONOGRAMA DE PRODUCCIÓN - API ====================
    Route::prefix('operacion/produccion/cronograma')->group(function () {
        Route::get('/api', [CronogramaController::class, 'apiGet'])->name('api.operacion.produccion.cronograma.get');
        Route::get('/fecha/{fecha}', [CronogramaController::class, 'apiGetByDate'])->name('api.operacion.produccion.cronograma.by-date');
        Route::get('/dia/{dia}', [CronogramaController::class, 'apiGetByDay'])->name('api.operacion.produccion.cronograma.by-day');
    });
    
    // ==================== NOTIFICACIONES DE APROBACIÓN DE PRODUCTOS ====================
    Route::get('/notificaciones/pendientes', function () {
        $operadorId = session('operador_id');
        
        if (!$operadorId) {
            return response()->json([]);
        }
        
        $pendientes = ProductoAprobacionVoto::where('IdOperadorAprobador', $operadorId)
            ->where('Estado', 'pendiente')
            ->with(['solicitud.producto', 'solicitud.solicitante.identificador'])
            ->get()
            ->map(function($voto) {
                return [
                    'IdProductoAprobacionSolicitud' => $voto->IdProductoAprobacionSolicitud,
                    'IdProductoAprobacionVoto' => $voto->IdProductoAprobacionVoto,
                    'producto' => $voto->solicitud->producto,
                    'solicitante' => $voto->solicitud->solicitante,
                    'FechaSolicitud' => $voto->solicitud->FechaSolicitud,
                    'voto' => $voto,
                ];
            });
        
        return response()->json($pendientes);
    })->name('api.notificaciones.pendientes');
    // ==================== NOTIFICACIONES POR ROL (CALIDAD, TESORERIA, ETC) ====================
    Route::get('/mis-notificaciones', [\App\Http\Controllers\Gestion\Menu\Notificaciones\NotificacionController::class, 'index'])
        ->name('api.mis-notificaciones');
    // ==================== CONCEPTOS DE LIQUIDACIÓN (SIN FACTURACIÓN) ====================
    Route::get('/conceptos-liquidacion', [App\Http\Controllers\Gestion\Impuestos\LiquidacionConceptoController::class, 'getConceptosPorCliente'])
        ->name('api.conceptos-liquidacion');
    
    // ==================== FACTOR DE CAMBIO PARA DIARIOS ====================
    Route::get('/factor-cambio/{fechaId}/{cuentaId}', function ($fechaId, $cuentaId) {
        try {
            $cuenta = ContaCuenta::find($cuentaId);
            
            if (!$cuenta) {
                return response()->json([
                    'success' => true,
                    'tipoCambio' => 1,
                    'montoOtraMoneda' => 0,
                    'idMoneda' => 1
                ]);
            }
            
            if (!$cuenta->IdMoneda || $cuenta->IdMoneda == 1) {
                return response()->json([
                    'success' => true,
                    'tipoCambio' => 1,
                    'montoOtraMoneda' => 0,
                    'idMoneda' => 1
                ]);
            }
            
            $factor = FactorCambio::where('IdFecha', $fechaId)
                ->where('IdMoneda', $cuenta->IdMoneda)
                ->first();
            
            $tipoCambio = $factor ? (float) $factor->FactorCambio : 1;
            
            return response()->json([
                'success' => true,
                'tipoCambio' => $tipoCambio,
                'montoOtraMoneda' => 0,
                'idMoneda' => (int) $cuenta->IdMoneda
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error en factor-cambio: ' . $e->getMessage());
            return response()->json([
                'success' => true,
                'tipoCambio' => 1,
                'montoOtraMoneda' => 0,
                'idMoneda' => 1
            ]);
        }
    })->name('api.factor-cambio');
    
    // ==================== IDENTIFICADORES (para selects) ====================
    Route::get('/identificadores', function () {
        $identificadores = App\Models\Gestion\Todos\Identificador::orderBy('Nombre')
            ->get(['IdIdentificador as id', 'CI_NIT as ci', 'Nombre as nombre']);
        
        return response()->json($identificadores);
    })->name('api.identificadores');
    
    // ==================== CUENTAS CONTABLES (para selects) ====================
    Route::get('/cuentas-contables', function () {
        $clienteId = session('cliente_id');
        
        $cuentas = App\Models\Gestion\Contabilidad\ContaCuenta::where('AbiertoCerrado', 0)
            ->where('IdCliente', $clienteId)
            ->orderBy('Cuenta')
            ->get(['IdCuenta as id', 'Cuenta', 'Descripcion', 'TipoDeCuenta', 'IdMoneda', 'ActivoFijo']);
        
        return response()->json($cuentas);
    })->name('api.cuentas-contables');
    
    // ==================== ACTIVIDADES (para selects) ====================
    Route::get('/actividades', function () {
        $clienteId = session('cliente_id');
        
        $actividades = App\Models\Gestion\Todos\ClienteActividad::where('IdCliente', $clienteId)
            ->orderBy('Actividad')
            ->get(['IdActividad as id', 'Actividad as nombre']);
        
        return response()->json($actividades);
    })->name('api.actividades');

    // ==================== VERIFICAR COMPOSICIÓN DE PRODUCTO ====================
    Route::post('/productos-venta/verificar-composicion', [ProductoVentaController::class, 'verificarComposicion']);
    
    // ==================== NIT PREDEFINIDO PARA VENTA ====================
    Route::get('/venta/{ventaId}/nit-predefinido', function ($ventaId) {
        try {
            $venta = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdVentas', $ventaId)
                ->first();
            
            if (!$venta) {
                return response()->json(['success' => false, 'message' => 'Venta no encontrada']);
            }
            
            $identificador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_identificador')
                ->where('IdIdentificador', $venta->IdNIT)
                ->first();
            
            return response()->json([
                'success' => true,
                'nit' => $identificador ? $identificador->CI_NIT : 0,
                'nombre' => $identificador ? $identificador->Nombre : '',
                'id_identificador' => $identificador ? $identificador->IdIdentificador : null
            ]);
        } catch (\Exception $e) {
            \Log::error('Error en nit-predefinido: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    })->name('api.venta.nit-predefinido');
    
    // ==================== ID DEL COMISIONISTA PARA VENTA ====================
    Route::get('/venta/{ventaId}/comisionista-id', function ($ventaId) {
        try {
            $venta = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdVentas', $ventaId)
                ->first();
            
            if (!$venta) {
                return response()->json(['success' => false, 'message' => 'Venta no encontrada']);
            }
            
            $idComisionista = null;
            
            if ($venta->IdComisionista && $venta->IdComisionista > 0) {
                $comisionista = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas_comisionitas')
                    ->where('IdComisionista', $venta->IdComisionista)
                    ->first();
                
                if ($comisionista) {
                    $idComisionista = $comisionista->IdIdentificador;
                }
            }
            
            if (!$idComisionista && $venta->IdNIT && $venta->IdNIT > 0) {
                $idComisionista = $venta->IdNIT;
            }
            
            return response()->json([
                'success' => true,
                'id_comisionista' => $idComisionista
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error en comisionista-id: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
        })->name('api.venta.comisionista-id');
        
    });
    // ==================== PRECIOS - API ====================
    Route::prefix('precios')->group(function () {
        Route::get('/producto/{idProducto}', [PreciosApiController::class, 'getPrecios']);
        Route::get('/pendientes-aprobador', [PreciosApiController::class, 'pendientesAprobador']);
        Route::get('/reporte', [PreciosController::class, 'reportePdf']);
        Route::get('/reporte-solicitud', [PreciosController::class, 'reportePdfPorSolicitud']);
        Route::get('/buscar-comisionistas', [PreciosApiController::class, 'buscarComisionistas']);
    });
    
    // ============================================================
    // WEBHOOK BANCO GANADERO
    // Endpoints públicos para que el banco notifique pagos
    // ⚠️ NO lleva middleware de auth (el banco se autentica con sus propias credenciales)
    // ⚠️ NO lleva CSRF (excluido en bootstrap/app.php)
    // ============================================================
    Route::prefix('banco-ganadero')->group(function () {
        Route::post('/login', [BancoGanaderoWebhookController::class, 'login'])->name('banco-ganadero.webhook.login');
        Route::post('/payments', [BancoGanaderoWebhookController::class, 'payments'])->name('banco-ganadero.webhook.payments');
    });