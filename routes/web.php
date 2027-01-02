<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\Gestion\Todos\Operador\LoginController;
use App\Http\Controllers\ContextoController;
use App\Http\Controllers\ContextoPdvController;
use App\Http\Controllers\OficialController;
use App\Http\Controllers\Menu\MenuController;
use App\Http\Controllers\Gestion\Menu\AsignarMenuController;
use App\Http\Controllers\Gestion\Todos\IdentificadorController;
use App\Http\Controllers\Gestion\Impuestos\LugarVentaController;
use App\Http\Controllers\Gestion\Impuestos\ComisionistaController;
use App\Http\Controllers\Gestion\Impuestos\LiquidacionConceptoController;
use App\Http\Controllers\Gestion\Impuestos\CompraController;
use App\Http\Controllers\Gestion\Contabilidad\EgresoController;
use App\Http\Controllers\Gestion\Inventario\ProductoEstadoController;
use App\Http\Controllers\Gestion\Inventario\ProductoLineaController;
use App\Http\Controllers\Gestion\Inventario\ProductoGrupoAnalisisController;
use App\Http\Controllers\Gestion\Inventario\TipoOperacionController;
use App\Http\Controllers\Gestion\Inventario\UnidadMedidaController;
use App\Http\Controllers\Gestion\Inventario\AlmacenController;
use App\Http\Controllers\Gestion\Inventario\CategoriaProductoController;
use App\Http\Controllers\Gestion\Inventario\AsignarProductoCategoriaController;
use App\Http\Controllers\Gestion\Inventario\InventarioActualController;
use App\Http\Controllers\Gestion\Inventario\ReporteInventarioController;
use App\Http\Controllers\Gestion\Inventario\AjusteInventarioController;
use App\Http\Controllers\PuntoVenta\NuevaVentaController;
use App\Http\Controllers\PuntoVenta\FormularioVentaController;
use App\Http\Controllers\PuntoVenta\PagoVentaController;
use App\Http\Controllers\PuntoVenta\MenuTactilController;
use App\Http\Controllers\PuntoVenta\NuevaVentaTactilController;
use App\Http\Controllers\PuntoVenta\CarritoTactilController;
use App\Http\Controllers\Facturacion\MetodoPagoMapeoController;
use App\Http\Controllers\Facturacion\EmpresasHomeController;
use App\Http\Controllers\Facturacion\EmpresaController;
use App\Http\Controllers\Facturacion\ImportarEmpresaController;
use App\Http\Controllers\Facturacion\SucursalesHomeController;
use App\Http\Controllers\Facturacion\SucursalController;
use App\Http\Controllers\Facturacion\ImportarSucursalController;
use App\Http\Controllers\Facturacion\PuntoVentaHomeController;
use App\Http\Controllers\Facturacion\PuntoVentaController;
use App\Http\Controllers\Facturacion\SiatCuisController;
use App\Http\Controllers\Facturacion\SiatCufdController;
use App\Http\Controllers\Facturacion\SiatCatalogoController;
use App\Http\Controllers\Facturacion\SiatOperacionesController;
use App\Http\Controllers\Gestion\Contabilidad\IngresoController;
use App\Http\Controllers\Gestion\Todos\SucursalGestionController;
use App\Http\Controllers\Gestion\Menu\ReporteMenuController;
use App\Http\Controllers\Gestion\Todos\OperadorController;
use App\Http\Controllers\Gestion\Todos\OperadorSucursalController;
use App\Http\Controllers\Gestion\Todos\PerfilController;
use App\Http\Controllers\Gestion\Todos\FechaController;
use App\Http\Controllers\Gestion\Todos\CierreFechaController;
use App\Http\Controllers\Gestion\Inventario\ProductoVentaController;
use App\Http\Controllers\Gestion\Inventario\ProductoAprobacionConfigController;
use App\Http\Controllers\Gestion\Impuestos\LiquidacionVendedorController;
use App\Http\Controllers\Gestion\Reportes\ReporteVentasVendedorController;
use App\Http\Controllers\Gestion\Reportes\ReporteVentasSucursalController;
use App\Http\Controllers\Gestion\Reportes\ReporteListadoFacturasController;
use App\Http\Controllers\Gestion\Impuestos\AnularFacturaController;
use App\Http\Controllers\Gestion\Impuestos\MantenimientoMetodosPagoController;
use App\Http\Controllers\Gestion\Contabilidad\DiarioIngresoController;
use App\Http\Controllers\Gestion\Contabilidad\AdministradorDiarioController;
use App\Http\Controllers\Gestion\Contabilidad\ContaCuentaSucursalController;
use App\Http\Controllers\Gestion\Contabilidad\BalanceGeneralA3Controller;
use App\Http\Controllers\Gestion\Contabilidad\EstadoResultadosA3Controller;
use App\Http\Controllers\Gestion\Contabilidad\AnalisisCuentaController;
use App\Http\Controllers\Gestion\Contabilidad\ImprimirDiarioController;
use App\Http\Controllers\Gestion\Impuestos\AnularFacturaAdminController;
use App\Http\Controllers\Menu\MenuAdministradorController;
use App\Http\Controllers\Gestion\Configuracion\TemaClienteController;
use App\Http\Controllers\Gestion\Reportes\ListaPreciosController;
use App\Http\Controllers\Gestion\Reportes\MayorCuentaController;
use App\Http\Controllers\Operacion\Produccion\CronogramaController;
use App\Http\Controllers\Gestion\Reportes\ResultadosComparativoController;
use App\Http\Controllers\Gestion\Reportes\ReporteUnidadesVentasController;
use App\Http\Controllers\Gestion\Reportes\ReporteVentasSupervisorPorOperadorController;
use App\Http\Controllers\Operacion\Pedidos\PedidoController;
use App\Http\Controllers\Operacion\Pedidos\HoraLimiteController;
use App\Http\Controllers\Api\VentaTactilController;
use App\Http\Controllers\Gestion\Inventario\ProductoPrecioCostoController;
use App\Http\Controllers\Gestion\Inventario\InventarioPropiamenteController;
use App\Http\Controllers\Gestion\Inventario\InventarioFisicoController;
use App\Http\Controllers\Gestion\Inventario\AjusteInventarioFisicoController;
use App\Http\Controllers\Gestion\Impuestos\LiquidacionComisionistaController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\InformeSucursalController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\InformeSucursalEntreFechasController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\InformeSucursalOperadorComisionistasController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\ArqueoCajaBolivianosController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\ArqueoCajaBolivianosCIOperadorController;
use App\Http\Controllers\Gestion\Contabilidad\CuentaController;
use App\Http\Controllers\Gestion\Todos\FechaAuxiliarSucursalController;
use App\Http\Controllers\Gestion\Inventario\InventarioFisicoMantenimientoController;
use App\Http\Controllers\PuntoVenta\PdvBorrarLiquidacionController;
use App\Http\Controllers\Gestion\Inventario\ComboOpcionController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\ArqueoCajaChicaCIController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\InventarioDetalleController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\InventarioFisicoReimprimeController;
use App\Http\Controllers\Gestion\Inventario\ProductoDetalleController;
use App\Http\Controllers\Gestion\Reportes\Operacion\ArqueoCajaBolivianosAutomaticoController;
use App\Http\Controllers\Gestion\Reportes\Operacion\ArqueoCajaChicaAutomaticoController;
use App\Http\Controllers\Gestion\Reportes\Operacion\InventarioRelacionVentaController;
use App\Http\Controllers\Gestion\Reportes\Operacion\InventarioTipoOperacionController;
use App\Http\Controllers\Gestion\Impuestos\VentaEditarController;
use App\Http\Controllers\Gestion\Impuestos\VentaReprocesarRangoController;
use App\Http\Controllers\Gestion\Reportes\InformeVentasController;
use App\Http\Controllers\Gestion\Reportes\Operacion\InventarioTipoOperacionSucursalController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\InventarioFisicoListaProductosController;
use App\Http\Controllers\Gestion\Reportes\ControlInterno\InventarioFisicoListaProductosSucursalController;
use App\Http\Controllers\Gestion\Todos\ParametrosCuentaController;
use App\Http\Controllers\Operacion\Pedidos\PedidoExtraordinarioController;
use App\Http\Controllers\Operacion\Pedidos\PedidoExtraordinarioSucursalController;
use App\Http\Controllers\Operacion\Pedidos\Reportes\InformePedidosSupervisorController;
use App\Http\Controllers\Operacion\Pedidos\Reportes\InformePedidosGerenteController;
use App\Http\Controllers\Operacion\Pedidos\Reportes\InformePedidosController;
use App\Http\Controllers\Operacion\Pedidos\Reportes\InformePedidosSucursalMayoristaController;
use App\Http\Controllers\Operacion\FichaTecnicaController;
use App\Http\Controllers\Gestion\Impuestos\VentaController;
use App\Http\Controllers\Gestion\Impuestos\VentaReprocesarController;
use App\Http\Controllers\Gestion\Inventario\InventarioFisicoDiarioConfigController;
use App\Http\Controllers\Gestion\Inventario\InventarioFisicoDiarioController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\ContenedorController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\ContenedorDetalleController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\PedidoClienteController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\PedidoClienteDetalleController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\ContenedorTipoController;
use App\Http\Controllers\Operacion\Pedidos\Reportes\InformePedidosClientesMayoristasController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\ContenedorClienteController;
use App\Http\Controllers\Gestion\Inventario\ReporteProductosBaseController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\OperadorPedidoClientesController;
use App\Http\Controllers\Operacion\Pedidos\Reportes\InformePreciosMinimosController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\GrupoClienteController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\ContenedorGrupoClienteController;
use App\Http\Controllers\Operacion\Pedidos\Reportes\GrupoClienteReporteController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\SubClienteOperadorController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\SucursalEntregaController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\MinimoGlobalController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\ProductoMinimoController;
use App\Http\Controllers\Gestion\Banco\BancoCredencialController;
use App\Http\Controllers\Gestion\Banco\HistorialPagosQRController;
use App\Http\Controllers\Gestion\Banco\HistorialPagosQRDetalleController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController;
use App\Http\Controllers\Gestion\Inventario\ReporteProductoBasePorComboController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\EnvioGratisController;
use App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\EnvioController;  
use App\Http\Controllers\PuntoVenta\MesaController;
use App\Http\Controllers\PuntoVenta\ComandaController;
use App\Http\Controllers\PuntoVenta\PedidoMesaController;
use App\Http\Controllers\PuntoVenta\CajaController;
use App\Http\Controllers\Gestion\Inventario\ProductoHorneadoController;
use App\Http\Controllers\Gestion\Inventario\PreciosController;
use App\Http\Controllers\Gestion\Inventario\PreciosApiController;
use App\Http\Controllers\Gestion\Impuestos\VentaExternaImportacionController;
use App\Http\Controllers\Gestion\Impuestos\InformeProductosSeleccionadosController;
use App\Http\Controllers\Gestion\Impuestos\InformeVentasExternasPorSucursalController;
use App\Http\Controllers\Gestion\Impuestos\MisImportacionesExternasController;
use App\Http\Controllers\Gestion\Menu\Notificaciones\NotificacionPersonalizadaController;
use App\Http\Controllers\Gestion\Menu\Notificaciones\NotificacionPersonalizadaTipoController;
use App\Http\Controllers\Gestion\Menu\Notificaciones\NotificacionPersonalizadaAsignacionController;
use App\Http\Controllers\Gestion\Menu\Notificaciones\MiNotificacionPersonalizadaController;
// ============================================
// RUTAS PÚBLICAS (Sin autenticación)
// ============================================
/*
// 🔥 Página visual de inicio (pública, sin login)
Route::get('/', function () {
    // Si ya está logueado, ir al sistema
    if (session('operador_id')) {
        if (session('cliente_id') && session('cliente_sucursal_id')) {
            return redirect()->route('oficial.index');
        }
        return redirect()->route('contexto.index');
    }

    // Si no está logueado, mostrar la página visual
    return \Inertia\Inertia::render('Inicio/Index');
})->name('inicio');*/

// Login (solo para invitados)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login.show');
    Route::post('/login', [LoginController::class, 'do'])->middleware('throttle:login')->name('login.do');
});

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// ============================================
// RUTAS PROTEGIDAS (Con autenticación)
// ============================================
Route::middleware(['auth.operador','verificar.fecha'])->group(function () {

    // ==================== HOME / REDIRECCIONES ====================
    Route::get('/', function () {
        if (session('cliente_id') && session('cliente_sucursal_id')) {
            return redirect()->route('oficial.index');
        }
        return redirect()->route('contexto.index');
    })->name('home');

    Route::get('/oficial', [OficialController::class, 'index'])->name('oficial.index');

    // ============================================================
    // 1. PREFIJO: CONTEXTO
    // ============================================================
    Route::prefix('contexto')->middleware(['evitar.contexto.duplicado'])->group(function () {
        Route::get('/', [ContextoController::class, 'index'])->name('contexto.index');
        Route::get('/sucursales/{empresa}', [ContextoController::class, 'sucursales'])->name('contexto.sucursales');
        Route::post('/', [ContextoController::class, 'store'])->name('contexto.store');
        // 🔥 NUEVO: turnos de una sucursal (para el dropdown de Contexto)
        Route::get('/turnos/{empresaId}/{sucursalId}', [ContextoController::class, 'turnos'])
            ->name('contexto.turnos');
    });

    // ============================================================
    // 2. PREFIJO: CONTEXTO PDV
    // ============================================================
    Route::prefix('contexto/pdv')->middleware(['evitar.contexto.duplicado'])->group(function () {
        Route::get('/', [ContextoPdvController::class, 'index'])->name('contexto.pdv.index');
        Route::post('/', [ContextoPdvController::class, 'store'])->name('contexto.pdv.store');
        Route::get('/lista', [ContextoPdvController::class, 'lista'])->name('contexto.pdv.lista');
    });

    // ============================================================
    // 3. PREFIJO: GESTIÓN
    // ============================================================
    Route::prefix('gestion')->group(function () {

        // ---------- 3.1 CONFIGURACIÓN - TEMA ----------
        Route::prefix('configuracion/tema')->group(function () {
            Route::get('/', [TemaClienteController::class, 'index'])->name('gestion.configuracion.tema.index');
            Route::post('/{clienteId}', [TemaClienteController::class, 'store'])->name('gestion.configuracion.tema.store');
            Route::delete('/{clienteId}/reset', [TemaClienteController::class, 'reset'])->name('gestion.configuracion.tema.reset');
        });

        // ---------- 3.2 MENÚ ADMINISTRADOR ----------
        Route::prefix('menu-administrador')->group(function () {
            Route::get('/', [MenuAdministradorController::class, 'index'])->name('gestion.menu-administrador.index');
            Route::post('/', [MenuAdministradorController::class, 'store'])->name('gestion.menu-administrador.store');
            Route::put('/{id}', [MenuAdministradorController::class, 'update'])->name('gestion.menu-administrador.update');
            Route::delete('/{id}', [MenuAdministradorController::class, 'destroy'])->name('gestion.menu-administrador.destroy');
        });

        // ---------- 3.3 MENÚ ----------
        Route::prefix('menu')->group(function () {
            Route::prefix('asignar')->group(function () {
                Route::get('/', [AsignarMenuController::class, 'index'])->name('gestion.menu.asignar');
                Route::get('/{operadorId}', [AsignarMenuController::class, 'getAsignados'])->name('gestion.menu.asignar.get');
                Route::post('/', [AsignarMenuController::class, 'store'])->name('gestion.menu.asignar.store');
            });
            
            Route::prefix('reporte')->group(function () {
                Route::get('/', [ReporteMenuController::class, 'index'])->name('gestion.menu.reporte');
                Route::get('/arbol/{operadorId}', [ReporteMenuController::class, 'getArbol'])->name('gestion.menu.reporte.arbol');
            });
            Route::get('/notificaciones/{operadorId}', [AsignarMenuController::class, 'getNotificaciones'])->name('gestion.menu.asignar.notificaciones');
        
            // ============================================================
            // NOTIFICACIONES PERSONALIZADAS
            // ============================================================
            Route::prefix('notificaciones-personalizadas')->group(function () {
                // Vista principal (catálogo + asignaciones)
                Route::get('/', [NotificacionPersonalizadaController::class, 'index'])
                    ->name('gestion.menu.notificaciones-personalizadas');

                // ---- Tipos (catálogo) ----
                Route::prefix('tipos')->group(function () {
                    Route::get('/', [NotificacionPersonalizadaTipoController::class, 'list'])
                        ->name('gestion.menu.notificaciones-personalizadas.tipos.list');
                    Route::post('/', [NotificacionPersonalizadaTipoController::class, 'store'])
                        ->name('gestion.menu.notificaciones-personalizadas.tipos.store');
                    Route::put('/{id}', [NotificacionPersonalizadaTipoController::class, 'update'])
                        ->name('gestion.menu.notificaciones-personalizadas.tipos.update');
                    Route::delete('/{id}', [NotificacionPersonalizadaTipoController::class, 'destroy'])
                        ->name('gestion.menu.notificaciones-personalizadas.tipos.destroy');
                    Route::post('/{id}/toggle', [NotificacionPersonalizadaTipoController::class, 'toggle'])
                        ->name('gestion.menu.notificaciones-personalizadas.tipos.toggle');
                });

                // ---- Asignaciones (tipo -> operadores) ----
                Route::prefix('asignaciones')->group(function () {
                    Route::get('/{tipoId}', [NotificacionPersonalizadaAsignacionController::class, 'getByTipo'])
                        ->name('gestion.menu.notificaciones-personalizadas.asignaciones.get');
                    Route::post('/', [NotificacionPersonalizadaAsignacionController::class, 'store'])
                        ->name('gestion.menu.notificaciones-personalizadas.asignaciones.store');
                    Route::delete('/{id}', [NotificacionPersonalizadaAsignacionController::class, 'destroy'])
                        ->name('gestion.menu.notificaciones-personalizadas.asignaciones.destroy');
                    Route::post('/{id}/toggle', [NotificacionPersonalizadaAsignacionController::class, 'toggle'])
                        ->name('gestion.menu.notificaciones-personalizadas.asignaciones.toggle');
                });

                // ---- Operadores disponibles (para el selector) ----
                Route::get('/operadores', [NotificacionPersonalizadaController::class, 'operadores'])
                    ->name('gestion.menu.notificaciones-personalizadas.operadores');
            });

            // ============================================================
            // CAMPANITA (consumo del operador logueado)
            // ============================================================
            Route::prefix('mis-notificaciones')->group(function () {
                Route::get('/', [MiNotificacionPersonalizadaController::class, 'index'])
                    ->name('gestion.menu.mis-notificaciones.index');
                Route::get('/no-leidas', [MiNotificacionPersonalizadaController::class, 'noLeidas'])
                    ->name('gestion.menu.mis-notificaciones.no-leidas');
                Route::post('/{id}/leer', [MiNotificacionPersonalizadaController::class, 'marcarLeida'])
                    ->name('gestion.menu.mis-notificaciones.leer');
                Route::post('/leer-todas', [MiNotificacionPersonalizadaController::class, 'marcarTodasLeidas'])
                    ->name('gestion.menu.mis-notificaciones.leer-todas');
            });
        });

        // ---------- 3.4 SUCURSALES ----------
        Route::prefix('sucursales')->group(function () {
            Route::get('/', [SucursalGestionController::class, 'index'])->name('sucursales-gestion.index');
            Route::get('/create', [SucursalGestionController::class, 'create'])->name('sucursales-gestion.create');
            Route::post('/', [SucursalGestionController::class, 'store'])->name('sucursales-gestion.store');
            // ❌ ESTA RUTA ESTÁ MAL - tiene /gestion/sucursales/ adicional
            // Route::get('/gestion/sucursales/siguiente-numero', [SucursalGestionController::class, 'obtenerSiguienteNumero'])->name('sucursales.siguiente-numero');
            
            // ✅ CORREGIR ASÍ:
            Route::get('/siguiente-numero', [SucursalGestionController::class, 'obtenerSiguienteNumero'])->name('sucursales.siguiente-numero');
            Route::get('/{id}/edit', [SucursalGestionController::class, 'edit'])->name('sucursales-gestion.edit');
            Route::put('/{id}', [SucursalGestionController::class, 'update'])->name('sucursales-gestion.update');    
        });

        // ---------- 3.5 TODOS ----------
        Route::prefix('todos')->group(function () {
            Route::prefix('/turno')->name('turno.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Gestion\Todos\TurnoController::class, 'index'])->name('index');
                Route::post('/', [\App\Http\Controllers\Gestion\Todos\TurnoController::class, 'store'])->name('store');
                Route::put('/{id}', [\App\Http\Controllers\Gestion\Todos\TurnoController::class, 'update'])->name('update');
                Route::delete('/{id}', [\App\Http\Controllers\Gestion\Todos\TurnoController::class, 'destroy'])->name('destroy');
            });
            Route::prefix('identificador')->group(function () {
                Route::get('/', [IdentificadorController::class, 'index'])->name('gestion.todos.identificador.index');
                Route::get('/listar', [IdentificadorController::class, 'listar'])->name('gestion.todos.identificador.listar'); // ← NUEVA
                Route::post('/', [IdentificadorController::class, 'store'])->name('gestion.todos.identificador.store');
                Route::put('/{id}', [IdentificadorController::class, 'update'])->name('gestion.todos.identificador.update');
                Route::delete('/{id}', [IdentificadorController::class, 'destroy'])->name('gestion.todos.identificador.destroy');
            });

            Route::prefix('fecha-auxiliar-sucursal')->group(function () {
                Route::get('/', [FechaAuxiliarSucursalController::class, 'index'])->name('gestion.fecha-auxiliar-sucursal.index');
                Route::post('/', [FechaAuxiliarSucursalController::class, 'store'])->name('gestion.fecha-auxiliar-sucursal.store');
                Route::delete('/{id}', [FechaAuxiliarSucursalController::class, 'destroy'])->name('gestion.fecha-auxiliar-sucursal.destroy');
                Route::get('/fecha/{id}', [FechaAuxiliarSucursalController::class, 'getFecha'])->name('gestion.fecha-auxiliar-sucursal.get-fecha');
                Route::get('/sucursal/{id}', [FechaAuxiliarSucursalController::class, 'getSucursal'])->name('gestion.fecha-auxiliar-sucursal.get-sucursal');
            });
            Route::prefix('parametros-cuentas')->group(function () {
                Route::get('/', [ParametrosCuentaController::class, 'index'])->name('gestion.todos.parametros-cuentas.index');
                Route::post('/', [ParametrosCuentaController::class, 'store'])->name('gestion.todos.parametros-cuentas.store');
                Route::get('/cuentas', [ParametrosCuentaController::class, 'getCuentas'])->name('gestion.todos.parametros-cuentas.cuentas');
            });
        });

        // ---------- 3.6 OPERADORES ----------
        Route::prefix('operadores')->group(function () {
            Route::get('/', [OperadorController::class, 'index'])->name('gestion.operadores.index');
            Route::post('/', [OperadorController::class, 'store'])->name('gestion.operadores.store');
            Route::put('/{id}', [OperadorController::class, 'update'])->name('gestion.operadores.update');
            Route::delete('/{id}', [OperadorController::class, 'destroy'])->name('gestion.operadores.destroy');
            Route::post('/{id}/activar', [OperadorController::class, 'activar'])->name('gestion.operadores.activar');
        });

        // ---------- 3.7 PERFIL ----------
        Route::prefix('perfil')->group(function () {
            Route::get('/', [PerfilController::class, 'edit'])->name('gestion.perfil.edit');
            Route::put('/', [PerfilController::class, 'update'])->name('gestion.perfil.update');
        });

        // ---------- 3.8 OPERADOR - SUCURSAL ----------
        Route::prefix('operador-sucursal')->group(function () {
            Route::get('/', [OperadorSucursalController::class, 'index'])->name('gestion.operador-sucursal.index');
            Route::post('/', [OperadorSucursalController::class, 'store'])->name('gestion.operador-sucursal.store');
            Route::put('/{id}', [OperadorSucursalController::class, 'update'])->name('gestion.operador-sucursal.update');
            Route::delete('/{id}', [OperadorSucursalController::class, 'destroy'])->name('gestion.operador-sucursal.destroy');
        });

        // ---------- 3.9 FECHAS ----------
        Route::prefix('fechas')->group(function () {
            Route::get('/', [FechaController::class, 'index'])->name('gestion.fechas.index');
            Route::post('/', [FechaController::class, 'store'])->name('gestion.fechas.store');
            Route::put('/{id}', [FechaController::class, 'update'])->name('gestion.fechas.update');
            Route::delete('/{id}', [FechaController::class, 'destroy'])->name('gestion.fechas.destroy');
        });

        // ---------- 3.10 CIERRE DE FECHAS ----------
        Route::prefix('cierre-fechas')->group(function () {
            Route::get('/', [CierreFechaController::class, 'index'])->name('gestion.cierre-fechas.index');
            Route::put('/{id}', [CierreFechaController::class, 'update'])->name('gestion.cierre-fechas.update');
            Route::post('/update-multiple', [CierreFechaController::class, 'updateMultiple'])->name('gestion.cierre-fechas.update-multiple');
        });

        // ============================================================
        // 3.11 CONTABILIDAD (TODOS LOS CONTROLLERS DE LA CARPETA Contabilidad)
        // ============================================================
        Route::prefix('contabilidad')->group(function () {
            
            // ===== CUENTAS =====
            Route::prefix('cuentas')->group(function () {
                // ⚠️ IMPORTANTE: Las rutas específicas VAN ANTES que las rutas con {id}
                
                // Vista de solo lectura (Index - la que ya tenías)
                Route::get('/', [CuentaController::class, 'index'])->name('gestion.contabilidad.cuentas.index');
                
                // Vista de administración (CRUD completo)
                Route::get('/admin', [CuentaController::class, 'admin'])->name('gestion.contabilidad.cuentas.admin');
                
                // Operaciones CRUD (estas van DESPUÉS de las rutas específicas)
                Route::post('/', [CuentaController::class, 'store'])->name('gestion.contabilidad.cuentas.store');
                Route::put('/{id}', [CuentaController::class, 'update'])->name('gestion.contabilidad.cuentas.update');
                Route::delete('/{id}', [CuentaController::class, 'destroy'])->name('gestion.contabilidad.cuentas.destroy');
                Route::post('/{id}/toggle-estado', [CuentaController::class, 'toggleEstado'])->name('gestion.contabilidad.cuentas.toggle-estado');
            });


            // Balance General A3
            Route::prefix('balance-general-a3')->group(function () {
                Route::get('/', [BalanceGeneralA3Controller::class, 'index'])->name('gestion.balance-general-a3.index');
                Route::get('/generar', [BalanceGeneralA3Controller::class, 'generar'])->name('gestion.balance-general-a3.generar');
            });

            // Estado de Resultados A3
            Route::prefix('estado-resultados-a3')->group(function () {
                Route::get('/', [EstadoResultadosA3Controller::class, 'index'])->name('gestion.estado-resultados-a3.index');
                Route::get('/generar', [EstadoResultadosA3Controller::class, 'generar'])->name('gestion.estado-resultados-a3.generar');
            });

            // Administrador de Diarios
            Route::prefix('administrador-diario')->group(function () {
                Route::get('/', [AdministradorDiarioController::class, 'index'])->name('gestion.administrador-diario.index');
                Route::post('/{id}/reabrir', [AdministradorDiarioController::class, 'reabrir'])->name('gestion.administrador-diario.reabrir');
            });

            // Análisis de Cuenta
            Route::prefix('analisis-cuenta')->group(function () {
                Route::get('/', [AnalisisCuentaController::class, 'index'])->name('gestion.analisis-cuenta.index');
                Route::post('/excel', [AnalisisCuentaController::class, 'generarExcel'])->name('gestion.analisis-cuenta.excel');
            });

            // Cuentas por Sucursal
            Route::prefix('conta-cuenta-sucursal')->group(function () {
                Route::get('/', [ContaCuentaSucursalController::class, 'index'])->name('gestion.conta-cuenta-sucursal.index');
                Route::post('/', [ContaCuentaSucursalController::class, 'store'])->name('gestion.conta-cuenta-sucursal.store');
                Route::put('/{id}', [ContaCuentaSucursalController::class, 'update'])->name('gestion.conta-cuenta-sucursal.update');
                Route::delete('/{id}', [ContaCuentaSucursalController::class, 'destroy'])->name('gestion.conta-cuenta-sucursal.destroy');
            });
            // Imprimir Diario
            Route::prefix('imprimir-diario')->group(function () {
                Route::get('/', [ImprimirDiarioController::class, 'index'])->name('gestion.imprimir-diario.index');
                Route::get('/buscar', [ImprimirDiarioController::class, 'buscar'])->name('gestion.imprimir-diario.buscar');
                Route::get('/operadores/{sucursalId}', [ImprimirDiarioController::class, 'getOperadoresPorSucursal'])->name('gestion.imprimir-diario.operadores');
                Route::get('/pdf/{id}', [ImprimirDiarioController::class, 'pdf'])->name('gestion.imprimir-diario.pdf');
                Route::get('/por-sucursal', [ImprimirDiarioController::class, 'porSucursal'])->name('gestion.imprimir-diario.por-sucursal');
                // ✅ RUTA QUE FALTA
                Route::get('/diarios-por-sucursal', [ImprimirDiarioController::class, 'getDiariosPorSucursal'])->name('gestion.imprimir-diario.diarios-por-sucursal');
            });

            // Diario de Ingresos
            Route::prefix('diario-ingreso')->group(function () {
                Route::get('/', [DiarioIngresoController::class, 'index'])->name('contabilidad.diario-ingreso.index');
                Route::get('/create', [DiarioIngresoController::class, 'create'])->name('contabilidad.diario-ingreso.create');
                Route::post('/', [DiarioIngresoController::class, 'store'])->name('contabilidad.diario-ingreso.store');
                Route::get('/{id}/edit', [DiarioIngresoController::class, 'edit'])->name('contabilidad.diario-ingreso.edit');
                Route::put('/{id}', [DiarioIngresoController::class, 'update'])->name('contabilidad.diario-ingreso.update');
                Route::post('/asiento', [DiarioIngresoController::class, 'storeAsiento'])->name('contabilidad.diario-ingreso.asiento.store');
                Route::put('/asiento/{id}', [DiarioIngresoController::class, 'updateAsiento'])->name('contabilidad.diario-ingreso.asiento.update');
                Route::delete('/asiento/{id}', [DiarioIngresoController::class, 'destroyAsiento'])->name('contabilidad.diario-ingreso.asiento.destroy');
                Route::post('/{id}/contabilizar', [DiarioIngresoController::class, 'contabilizar'])->name('contabilidad.diario-ingreso.contabilizar');
                Route::get('/{id}/pdf', [DiarioIngresoController::class, 'pdf'])->name('contabilidad.diario-ingreso.pdf');
            });
        });

        // ============================================================
        // 3.12 IMPUESTOS (TODOS LOS CONTROLLERS DE LA CARPETA Impuestos)
        // ============================================================
        Route::prefix('impuestos')->group(function () {
            
            // Lugar de Venta
            Route::prefix('lugar-venta')->group(function () {
                Route::get('/', [LugarVentaController::class, 'index'])->name('gestion.lugar-venta.index');
                Route::get('/create', [LugarVentaController::class, 'create'])->name('gestion.lugar-venta.create');
                Route::post('/', [LugarVentaController::class, 'store'])->name('gestion.lugar-venta.store');
                Route::get('/{id}/edit', [LugarVentaController::class, 'edit'])->name('gestion.lugar-venta.edit');
                Route::put('/{id}', [LugarVentaController::class, 'update'])->name('gestion.lugar-venta.update');
                Route::delete('/{id}', [LugarVentaController::class, 'destroy'])->name('gestion.lugar-venta.destroy');
                Route::get('/sucursales/{clienteId}', [LugarVentaController::class, 'getSucursales'])->name('gestion.lugar-venta.sucursales');
            });

            // Comisionista
            Route::prefix('comisionista')->group(function () {
                Route::get('/', [ComisionistaController::class, 'index'])->name('gestion.comisionista.index');
                Route::get('/create', [ComisionistaController::class, 'create'])->name('gestion.comisionista.create');
                Route::post('/', [ComisionistaController::class, 'store'])->name('gestion.comisionista.store');
                Route::get('/{id}/edit', [ComisionistaController::class, 'edit'])->name('gestion.comisionista.edit');
                Route::put('/{id}', [ComisionistaController::class, 'update'])->name('gestion.comisionista.update');
                Route::delete('/{id}', [ComisionistaController::class, 'destroy'])->name('gestion.comisionista.destroy');
                Route::get('/buscar-identificador', [ComisionistaController::class, 'buscarIdentificador'])->name('gestion.comisionista.buscar-identificador');
            });

            // Liquidación Concepto
            Route::prefix('liquidacion-concepto')->group(function () {
                Route::get('/', [LiquidacionConceptoController::class, 'index'])->name('gestion.impuestos.liquidacion-concepto.index');
                Route::post('/', [LiquidacionConceptoController::class, 'store'])->name('gestion.impuestos.liquidacion-concepto.store');
                Route::put('/{id}', [LiquidacionConceptoController::class, 'update'])->name('gestion.impuestos.liquidacion-concepto.update');
                Route::delete('/{id}', [LiquidacionConceptoController::class, 'destroy'])->name('gestion.impuestos.liquidacion-concepto.destroy');
                Route::post('/{id}/eliminar', [LiquidacionConceptoController::class, 'destroy'])->name('gestion.impuestos.liquidacion-concepto.eliminar');
            });

            // Liquidación Vendedor
            Route::prefix('liquidacion-vendedor')->group(function () {
                Route::get('/', [LiquidacionVendedorController::class, 'index'])->name('liquidacion-vendedor.index');
                Route::get('/datos/{fechaId}', [LiquidacionVendedorController::class, 'getDatos'])->name('liquidacion-vendedor.datos');
                Route::post('/guardar', [LiquidacionVendedorController::class, 'guardar'])->name('liquidacion-vendedor.guardar');
                Route::get('/mis-liquidaciones', [LiquidacionVendedorController::class, 'liquidacionesPorOperador'])->name('liquidacion-vendedor.mis-liquidaciones');
                // Vista del formulario
                Route::get('/informe-excel',[LiquidacionVendedorController::class, 'indexInformeExcel'])
                    ->name('liquidacion-vendedor.informe-excel');
                Route::get('/verificar-sucursal',[LiquidacionVendedorController::class, 'verificarLiquidacionesSucursal'])
                    ->name('liquidacion-vendedor.verificar-sucursal');
                // Generar Excel
                Route::get('/exportar-sucursal-excel',[LiquidacionVendedorController::class, 'exportarLiquidacionesSucursalExcel'])
                    ->name('liquidacion-vendedor.exportar-sucursal-excel');
                Route::get('/reimprimir/{id}', [LiquidacionVendedorController::class, 'reimprimir'])->name('liquidacion-vendedor.reimprimir');
                Route::get('/pdf/{id}', [LiquidacionVendedorController::class, 'pdf'])->name('liquidacion-vendedor.pdf');
                    // NUEVA RUTA - Liquidaciones por Sucursal
                Route::get('/sucursal', [LiquidacionVendedorController::class, 'liquidacionesPorSucursal'])
                    ->name('liquidacion-vendedor.sucursal'); 
                // 🔥 NUEVA RUTA - Supervisor (puede ver todas las sucursales)
                Route::get('/supervisor', [LiquidacionVendedorController::class, 'liquidacionesPorSucursalSupervisor'])->name('liquidacion-vendedor.supervisor');   
            });

            // Mantenimiento Métodos de Pago
            Route::prefix('mantenimiento-metodos-pago')->group(function () {
                Route::get('/', [MantenimientoMetodosPagoController::class, 'index'])->name('gestion.mantenimiento-metodos-pago.index');
                Route::get('/{idVenta}/metodos-pago', [MantenimientoMetodosPagoController::class, 'getMetodosPago'])->name('gestion.mantenimiento-metodos-pago.get');
                Route::put('/{idVenta}/metodos-pago', [MantenimientoMetodosPagoController::class, 'updateMetodosPago'])->name('gestion.mantenimiento-metodos-pago.update');
            });

            // Anular Factura (Normal)
            Route::prefix('anular-factura')->group(function () {
                Route::get('/', [AnularFacturaController::class, 'index'])->name('gestion.anular-factura.index');
                Route::post('/anular', [AnularFacturaController::class, 'anular'])->name('gestion.anular-factura.anular');
                // ✅ AGREGAR ESTA LÍNEA PARA EL PDF
                Route::get('/pdf/{id}', [AnularFacturaController::class, 'pdf'])->name('gestion.anular-factura.pdf');
            });

            // Anular Factura (Admin)
            Route::prefix('anular-factura/admin')->group(function () {
                Route::get('/', [AnularFacturaAdminController::class, 'index'])->name('gestion.anular-factura.admin');
                Route::get('/operadores/{sucursalId}', [AnularFacturaAdminController::class, 'getOperadoresBySucursal'])->name('gestion.anular-factura.operadores');
                Route::get('/pdf/{id}', [AnularFacturaAdminController::class, 'pdf'])->name('gestion.anular-factura.pdf');
                // ✅ AGREGAR ESTA LÍNEA
                Route::post('/anular', [AnularFacturaAdminController::class, 'anular'])->name('gestion.anular-factura.admin.anular');
            });
            // Venta Externa Importación
            Route::prefix('ventas-externas-importacion')->group(function () {
                Route::get('/', [VentaExternaImportacionController::class, 'index'])->name('gestion.ventas-externas-importacion.index');
                Route::post('/importar', [VentaExternaImportacionController::class, 'importar'])->name('gestion.ventas-externas-importacion.importar');
                Route::get('/descargar-revision', [VentaExternaImportacionController::class, 'descargarRevision'])->name('gestion.ventas-externas-importacion.descargar-revision');
                Route::get('/recibo', [VentaExternaImportacionController::class, 'descargarReciboPdf'])
                    ->name('gestion.ventas-externas-importacion.recibo');  
            });
            Route::prefix('informe-ventas-externas-por-sucursal')->group(function () {
                Route::get('/', [InformeVentasExternasPorSucursalController::class, 'index'])
                    ->name('gestion.informe-ventas-externas-por-sucursal.index');
                Route::post('/exportar', [InformeVentasExternasPorSucursalController::class, 'exportarExcel'])
                    ->name('gestion.informe-ventas-externas-por-sucursal.exportar');
            });
            // dentro de tu grupo de impuestos:
            Route::prefix('informe-productos-seleccionados')->group(function () {
                Route::get('/', [InformeProductosSeleccionadosController::class, 'index'])
                    ->name('gestion.informe-productos-seleccionados.index');
                Route::post('/guardar-seleccion', [InformeProductosSeleccionadosController::class, 'guardarSeleccion'])
                    ->name('gestion.informe-productos-seleccionados.guardar');
                Route::post('/exportar', [InformeProductosSeleccionadosController::class, 'exportarExcel'])
                    ->name('gestion.informe-productos-seleccionados.exportar');

            });
            Route::prefix('mis-importaciones-externas')->name('gestion.mis-importaciones-externas.')->group(function () {
                Route::get('/', [MisImportacionesExternasController::class, 'index'])->name('index');
                Route::get('/recibo-pdf', [MisImportacionesExternasController::class, 'descargarReciboPdf'])->name('recibo-pdf');
                Route::get('/revision-excel', [MisImportacionesExternasController::class, 'descargarRevisionExcel'])->name('revision-excel');
            });
        });

        // ============================================================
        // 3.13 INVENTARIO (TODOS LOS CONTROLLERS DE LA CARPETA Inventario)
        // ============================================================
        Route::prefix('inventario')->group(function () {
            //PRECIOS DE VENTA BITACORA---
            Route::prefix('/precios')->group(function () {
                Route::get('/', [PreciosController::class, 'index'])->name('precios.index');
                Route::get('/pendientes', [PreciosController::class, 'pendientes'])->name('precios.pendientes');
                Route::get('/mis-solicitudes', [PreciosController::class, 'misSolicitudes'])->name('precios.mis-solicitudes');
                Route::get('/{idProducto}/editar', [PreciosController::class, 'editar'])->name('precios.editar');
                Route::post('/{idProducto}/solicitar', [PreciosController::class, 'solicitar'])->name('precios.solicitar');
                Route::get('/{idProducto}/historial', [PreciosController::class, 'historial'])->name('precios.historial');
                Route::post('/votar/{idVoto}', [PreciosController::class, 'votar'])->name('precios.votar');
                Route::post('/cancelar/{idSolicitud}', [PreciosController::class, 'cancelar'])->name('precios.cancelar');
            });
            //-----INVENTARIO PRODUCTOS HORNEADOS
            Route::prefix('/productos-horneados')->group(function () {
                Route::get('/', [ProductoHorneadoController::class, 'index'])->name('productos-horneados.index');
                Route::get('/cargar', [ProductoHorneadoController::class, 'cargar'])->name('productos-horneados.cargar');
                Route::post('/cargar', [ProductoHorneadoController::class, 'store'])->name('productos-horneados.store');
            });
            // Catálogos (resource)
            Route::resource('producto-estado', ProductoEstadoController::class)->except(['show', 'create', 'edit']);
            Route::resource('producto-linea', ProductoLineaController::class)->except(['show', 'create', 'edit']);
            Route::resource('producto-grupo-analisis', ProductoGrupoAnalisisController::class)->except(['show', 'create', 'edit']);
            Route::resource('tipo-operacion', TipoOperacionController::class)->except(['show', 'create', 'edit']);
            Route::resource('unidad-medida', UnidadMedidaController::class)->except(['show', 'create', 'edit']);

            // Almacén
            Route::prefix('almacen')->group(function () {
                Route::get('/', [AlmacenController::class, 'index'])->name('gestion.inventario.almacen.index');
                Route::post('/', [AlmacenController::class, 'store'])->name('gestion.inventario.almacen.store');
                Route::put('/{id}', [AlmacenController::class, 'update'])->name('gestion.inventario.almacen.update');
                Route::delete('/{id}', [AlmacenController::class, 'destroy'])->name('gestion.inventario.almacen.destroy');
            });

            // Categorías Producto
            Route::prefix('categorias-producto')->group(function () {
                Route::get('/', [CategoriaProductoController::class, 'index'])->name('gestion.inventario.categorias-producto.index');
                Route::post('/', [CategoriaProductoController::class, 'store'])->name('gestion.inventario.categorias-producto.store');
                Route::put('/{id}', [CategoriaProductoController::class, 'update'])->name('gestion.inventario.categorias-producto.update');
                Route::delete('/{id}', [CategoriaProductoController::class, 'destroy'])->name('gestion.inventario.categorias-producto.destroy');
                Route::post('/reordenar', [CategoriaProductoController::class, 'reordenarTodo'])->name('gestion.inventario.categorias-producto.reordenar');
            });

            // Asignar Productos a Categorías
            Route::prefix('asignar-productos-categoria')->group(function () {
                Route::get('/', [AsignarProductoCategoriaController::class, 'index'])->name('gestion.inventario.asignar-productos-categoria.index');
                Route::post('/', [AsignarProductoCategoriaController::class, 'store'])->name('gestion.inventario.asignar-productos-categoria.store');
            });

            // 🔥 AGREGAR ESTAS RUTAS:
            Route::prefix('productos-detalle')->group(function () {
                // ============================================================
                // 🔥 RUTAS ESTÁTICAS (SIN PARÁMETROS) - DEBEN IR PRIMERO
                // ============================================================
                Route::get('/', [ProductoDetalleController::class, 'index'])->name('gestion.inventario.productos-detalle.index');
                Route::post('/', [ProductoDetalleController::class, 'store'])->name('gestion.inventario.productos-detalle.store');
                
                Route::get('/api/productos', [ProductoDetalleController::class, 'getProductos'])->name('gestion.inventario.productos-detalle.api');
                Route::get('/validar-codigo', [ProductoDetalleController::class, 'validarCodigo'])->name('gestion.inventario.productos-detalle.validar-codigo');
                Route::get('/validar-descripcion', [ProductoDetalleController::class, 'validarDescripcion'])->name('gestion.inventario.productos-detalle.validar-descripcion');
                Route::get('/exportar-pdf', [ProductoDetalleController::class, 'exportarPdf'])->name('productos-detalle.exportar-pdf');
                // ============================================================
                // 🔥 RUTAS CON PARÁMETROS {id} - DEBEN IR AL FINAL
                // ============================================================
                Route::get('/{id}/edit', [ProductoDetalleController::class, 'edit'])->name('gestion.inventario.productos-detalle.edit');
                Route::put('/{id}', [ProductoDetalleController::class, 'update'])->name('gestion.inventario.productos-detalle.update');
                Route::delete('/{id}', [ProductoDetalleController::class, 'destroy'])->name('gestion.inventario.productos-detalle.destroy');
                Route::post('/{id}/toggle', [ProductoDetalleController::class, 'toggleEstado'])->name('gestion.inventario.productos-detalle.toggle');
            });
            
            // Reporte de Inventario
            Route::prefix('reporte-inventario')->group(function () {
                Route::get('/', [ReporteInventarioController::class, 'index'])->name('gestion.inventario.reporte-inventario.index');
                Route::get('/sucursal-actual', [ReporteInventarioController::class, 'porSucursal'])->name('gestion.inventario.reporte-inventario.sucursal-actual');
                
                // 🔥 IMPORTANTE: Agregar esta ruta para ver detalle de movimiento
                Route::get('/movimiento/{id}', [ReporteInventarioController::class, 'showMovimiento'])->name('gestion.inventario.reporte-inventario.movimiento.show');
            });
            // REPORTE INVENTARIO BASE - CON MODAL PARA REPORTE DE LAS VENTAS   
            Route::get('reporte-productos-base', [ReporteProductosBaseController::class, 'index'])->name('gestion.inventario.reporte-productos-base');
             // REPORTE INVENTARIO BASE por combo
            Route::prefix('reporte-productos-base-por-combo')
                ->name('gestion.inventario.reporte-productos-base-por-combo.')
                ->group(function () {
                    Route::get('/', [ReporteProductoBasePorComboController::class, 'index'])
                        ->name('index');

                    Route::get('/exportar', [ReporteProductoBasePorComboController::class, 'exportarExcel'])
                        ->name('exportar');
                });
            // Ajustes de Inventario
            Route::prefix('ajustes')->group(function () {
                // === LISTADO Y GESTIÓN ===
                Route::get('/', [AjusteInventarioController::class, 'index'])->name('ajustes-inventario.index');
                Route::get('/gestion-estado', [AjusteInventarioController::class, 'gestionEstado'])->name('ajustes-inventario.gestion-estado');
                
                // === CREACIÓN Y EDICIÓN ===
                Route::get('/create', [AjusteInventarioController::class, 'create'])->name('ajustes-inventario.create');
                Route::post('/crear', [AjusteInventarioController::class, 'crearAjuste'])->name('ajustes-inventario.crear');
                Route::get('/{id}/edit', [AjusteInventarioController::class, 'edit'])->name('ajustes-inventario.edit');
                Route::put('/{id}', [AjusteInventarioController::class, 'update'])->name('ajustes-inventario.update');
                
                // === CABECERA Y DETALLES ===
                Route::put('/cabecera/{id}', [AjusteInventarioController::class, 'guardarCabecera'])->name('ajustes-inventario.cabecera');
                Route::post('/detalle', [AjusteInventarioController::class, 'agregarDetalle'])->name('ajustes-inventario.agregar-detalle');
                Route::put('/detalle/{id}', [AjusteInventarioController::class, 'actualizarDetalle'])->name('ajustes-inventario.detalle.update');
                Route::delete('/detalle/{id}', [AjusteInventarioController::class, 'eliminarDetalle'])->name('ajustes-inventario.eliminar-detalle');
                
                // === CONTABILIZACIÓN Y ESTADOS ===
                Route::post('/contabilizar/{id}', [AjusteInventarioController::class, 'contabilizar'])->name('ajustes-inventario.contabilizar');
                Route::post('/{id}/cambiar-estado', [AjusteInventarioController::class, 'cambiarEstado'])->name('ajustes-inventario.cambiar-estado');
                
                // === VISUALIZACIÓN ===
                Route::get('/{id}', [AjusteInventarioController::class, 'show'])->name('ajustes-inventario.show');
                Route::get('/{id}/pdf', [AjusteInventarioController::class, 'pdf'])->name('ajustes-inventario.pdf');
                
                // 🔥 NUEVA RUTA: Obtener JSON para el modal
                Route::get('/{id}/json', [AjusteInventarioController::class, 'getJson'])->name('ajustes-inventario.json');
            });

            // Precio Costo
            Route::prefix('precio-costo')->group(function () {
                Route::get('/', [ProductoPrecioCostoController::class, 'index'])->name('gestion.inventario.precio-costo.index');
                Route::get('/{id}/historial', [ProductoPrecioCostoController::class, 'historial'])->name('gestion.inventario.precio-costo.historial');
            });

            // Inventario Físico
            Route::prefix('inventario-fisico')->group(function () {
                // ========== RUTAS PRINCIPALES ==========
                Route::get('/', [InventarioFisicoController::class, 'create'])->name('gestion.inventario-fisico.index');
                Route::get('/{id}/edit', [InventarioFisicoController::class, 'edit'])->name('gestion.inventario-fisico.edit');
                Route::delete('/{id}', [InventarioFisicoController::class, 'destroy'])->name('gestion.inventario-fisico.destroy');
                
                // ========== RUTAS DE CABECERA ==========
                // 🔥 NUEVA: POST para crear o actualizar (unificada)
                Route::post('/cabecera', [InventarioFisicoController::class, 'storeCabecera']);
                // Mantener PUT para compatibilidad
                Route::put('/{id}/cabecera', [InventarioFisicoController::class, 'updateCabecera']);
                
                // ========== RUTAS DE PRODUCTOS ==========
                Route::post('/{id}/sincronizar', [InventarioFisicoController::class, 'sincronizarProductos']);
                Route::post('/{id}/reprocesar', [InventarioFisicoController::class, 'reprocesar']);
                Route::put('/{id}/detalle/{detalleId}/unidades', [InventarioFisicoController::class, 'actualizarUnidades']);
                
                // ========== RUTAS DE CONTABILIZACIÓN ==========
                Route::post('/{id}/contabilizar', [InventarioFisicoController::class, 'contabilizar']);
                Route::get('/{id}/detalles', [InventarioFisicoController::class, 'getDetalles']);
                Route::get('/{id}/pdf', [InventarioFisicoController::class, 'pdf'])->name('gestion.inventario-fisico.pdf');
                
                // ========== RUTA GENÉRICA (compatibilidad) ==========
                Route::put('/{id}', [InventarioFisicoController::class, 'update']);
            });

            // Inventario Físico Mantenimiento
            Route::prefix('inventario-fisico-mantenimiento')->group(function () {
                Route::get('/', [InventarioFisicoMantenimientoController::class, 'index'])->name('gestion.inventario-fisico-mantenimiento.index');
                Route::put('/{id}/estado', [InventarioFisicoMantenimientoController::class, 'updateEstado'])->name('gestion.inventario-fisico-mantenimiento.estado');
            });

            // ============================================================
            // INVENTARIO FÍSICO DIARIO
            // ============================================================
            Route::prefix('inventario-fisico-diario')->group(function () {
                
                // 📋 LISTADO PRINCIPAL
                Route::get('/', [InventarioFisicoDiarioController::class, 'index'])
                    ->name('gestion.inventario.inventario-fisico-diario.index');
                
                // 📋 CONFIGURACIÓN - CRUD
                Route::get('/config', [InventarioFisicoDiarioConfigController::class, 'index'])
                    ->name('gestion.inventario.inventario-fisico-diario.config.index');
                
                Route::get('/config/create', [InventarioFisicoDiarioConfigController::class, 'create'])
                    ->name('gestion.inventario.inventario-fisico-diario.config.create');

                Route::post('/config', [InventarioFisicoDiarioConfigController::class, 'store'])
                    ->name('gestion.inventario.inventario-fisico-diario.config.store');
                // 📋 LISTADO ADMINISTRATIVO
                Route::get('/admin', [InventarioFisicoDiarioController::class, 'indexAdmin'])
                    ->name('gestion.inventario.inventario-fisico-diario.admin');
                                    
                Route::post('/guardar-progreso', [InventarioFisicoDiarioController::class, 'guardarProgreso'])
                    ->name('gestion.inventario.inventario-fisico-diario.guardar-progreso');
                
                Route::post('/guardar-mini-inventario', [InventarioFisicoDiarioController::class, 'guardarMiniInventario'])
                    ->name('gestion.inventario.inventario-fisico-diario.guardar-mini-inventario');
                    
                Route::get('/config/{id}/edit', [InventarioFisicoDiarioConfigController::class, 'edit'])
                    ->name('gestion.inventario.inventario-fisico-diario.config.edit');
                
                Route::put('/config/{id}', [InventarioFisicoDiarioConfigController::class, 'update'])
                    ->name('gestion.inventario.inventario-fisico-diario.config.update');
                
                Route::delete('/config/{id}', [InventarioFisicoDiarioConfigController::class, 'destroy'])
                    ->name('gestion.inventario.inventario-fisico-diario.config.destroy');
                
                Route::patch('/config/{id}/toggle', [InventarioFisicoDiarioConfigController::class, 'toggle'])
                    ->name('gestion.inventario.inventario-fisico-diario.config.toggle');

                // 🆕 MINI INVENTARIO - OPERADOR
                Route::get('/estado/{fechaId}', [InventarioFisicoDiarioController::class, 'getEstado'])
                    ->name('gestion.inventario.inventario-fisico-diario.estado');
                
                Route::get('/obtener-productos/{fechaId}', [InventarioFisicoDiarioController::class, 'obtenerProductos'])
                    ->name('gestion.inventario.inventario-fisico-diario.obtener-productos');


                // 📊 CONSULTAS
                Route::get('/obtener-por-id/{id}', [InventarioFisicoDiarioController::class, 'obtenerPorId'])
                    ->name('gestion.inventario.inventario-fisico-diario.obtener-por-id');
                
                Route::get('/obtener-por-fecha/{fechaId}', [InventarioFisicoDiarioController::class, 'obtenerPorFecha'])
                    ->name('gestion.inventario.inventario-fisico-diario.obtener-por-fecha');
                
                Route::get('/obtener-ultimo-por-fecha/{fechaId}', [InventarioFisicoDiarioController::class, 'obtenerUltimoPorFecha'])
                    ->name('gestion.inventario.inventario-fisico-diario.obtener-ultimo-por-fecha');

                // 📄 PDF
                Route::get('/pdf/{id}', [InventarioFisicoDiarioController::class, 'pdf'])
                    ->name('gestion.inventario.inventario-fisico-diario.pdf');
            });


            // Fichas Técnicas - DENTRO DEL GRUPO inventario
            Route::prefix('ficha-tecnica')->group(function () {
                Route::get('/producto/{id}', [FichaTecnicaController::class, 'getFichaByProducto']);
                Route::get('/insumos', [FichaTecnicaController::class, 'getInsumos']);
                Route::post('/guardar', [FichaTecnicaController::class, 'guardar']);
                Route::get('/estado-insumos', [FichaTecnicaController::class, 'getEstadoInsumos']); // 🔥 NUEVA RUTA
                Route::delete('/{id}', [FichaTecnicaController::class, 'destroy']);
                Route::get('/verificar/{idProducto}', [FichaTecnicaController::class, 'verificar']);
            });

            // En tu archivo de rutas, dentro del grupo de productos-venta
            Route::prefix('productos-venta')->group(function () {
                // ========== RUTAS ESTÁTICAS (SIN PARÁMETROS) ==========
                Route::get('/', [ProductoVentaController::class, 'index'])->name('gestion.productos-venta.index');
                Route::get('/create', [ProductoVentaController::class, 'create'])->name('gestion.productos-venta.create');
                Route::post('/', [ProductoVentaController::class, 'store'])->name('gestion.productos-venta.store');
                
                Route::get('/catalogo', [ProductoVentaController::class, 'catalogo'])->name('gestion.productos-venta.catalogo');
                
                // 🔥 RUTAS DE VERIFICACIÓN (DEBEN IR ANTES DE LAS RUTAS CON {id})
                Route::get('/verificar-aprobador', [ProductoVentaController::class, 'verificarAprobador'])->name('gestion.productos-venta.verificar-aprobador');
                Route::post('/verificar-composicion', [ProductoVentaController::class, 'verificarComposicion'])->name('gestion.productos-venta.verificar-composicion');
                
                // ========== RUTAS CON PARÁMETROS {id} (AL FINAL) ==========
                Route::get('/{id}/edit', [ProductoVentaController::class, 'edit'])->name('gestion.productos-venta.edit');
                Route::put('/{id}', [ProductoVentaController::class, 'update'])->name('gestion.productos-venta.update');
                Route::delete('/{id}', [ProductoVentaController::class, 'destroy'])->name('gestion.productos-venta.destroy');
                Route::post('/{id}/activar', [ProductoVentaController::class, 'activar'])->name('gestion.productos-venta.activar');
                Route::post('/{id}/desactivar', [ProductoVentaController::class, 'desactivar'])->name('gestion.productos-venta.desactivar');
                Route::post('/{id}/enviar-aprobacion', [ProductoVentaController::class, 'enviarAprobacion'])->name('gestion.productos-venta.enviar-aprobacion');
                
                // ========== RUTAS DE PRECIOS (CON ID O SIN) ==========
                Route::post('/precio-sucursal', [ProductoVentaController::class, 'storePrecioSucursal'])->name('gestion.productos-venta.precio-sucursal.store');
                Route::put('/precio-sucursal/{id}', [ProductoVentaController::class, 'updatePrecioSucursal'])->name('gestion.productos-venta.precio-sucursal.update');
                Route::delete('/precio-sucursal/{id}', [ProductoVentaController::class, 'destroyPrecioSucursal'])->name('gestion.productos-venta.precio-sucursal.destroy');
                
                Route::post('/precio-mayorista', [ProductoVentaController::class, 'storePrecioMayorista'])->name('gestion.productos-venta.precio-mayorista.store');
                Route::put('/precio-mayorista/{id}', [ProductoVentaController::class, 'updatePrecioMayorista'])->name('gestion.productos-venta.precio-mayorista.update');
                Route::delete('/precio-mayorista/{id}', [ProductoVentaController::class, 'destroyPrecioMayorista'])->name('gestion.productos-venta.precio-mayorista.destroy');
                
                // ========== RUTAS DE DETALLE ==========
                Route::post('/detalle', [ProductoVentaController::class, 'storeDetalle'])->name('gestion.productos-venta.detalle.store');
                Route::put('/detalle/{id}', [ProductoVentaController::class, 'updateDetalle'])->name('gestion.productos-venta.detalle.update');
                Route::delete('/detalle/{id}', [ProductoVentaController::class, 'destroyDetalle'])->name('gestion.productos-venta.detalle.destroy');
        
                // ========== RUTAS DE DISPONIBILIDAD (NUEVAS) ==========
                Route::get('/sucursales-disponibilidad', [ProductoVentaController::class, 'getSucursalesDisponibilidad'])->name('gestion.productos-venta.sucursales-disponibilidad');
                Route::get('/{id}/disponibilidad-dias', [ProductoVentaController::class, 'getDisponibilidadDias'])->name('gestion.productos-venta.disponibilidad-dias');
                Route::post('/disponibilidad-dias', [ProductoVentaController::class, 'guardarDisponibilidadDias'])->name('gestion.productos-venta.guardar-disponibilidad-dias');
            });
            // ========== RUTAS SIMPLE (SOLO CREAR + VISUALIZAR) ==========
            Route::prefix('productos-venta-simple')->group(function () {
                // ========== RUTAS ESTÁTICAS (SIN PARÁMETROS) ==========
                Route::get('/', [ProductoVentaController::class, 'indexSimple'])
                    ->name('gestion.productos-venta-simple.index');
                Route::get('/create', [ProductoVentaController::class, 'createSimple'])
                    ->name('gestion.productos-venta-simple.create');
                Route::post('/', [ProductoVentaController::class, 'store'])
                    ->name('gestion.productos-venta-simple.store');

                // 🔥 RUTAS DE VERIFICACIÓN (DEBEN IR ANTES DE LAS RUTAS CON {id})
                Route::get('/verificar-aprobador', [ProductoVentaController::class, 'verificarAprobador'])
                    ->name('gestion.productos-venta-simple.verificar-aprobador');
                Route::post('/verificar-composicion', [ProductoVentaController::class, 'verificarComposicion'])
                    ->name('gestion.productos-venta-simple.verificar-composicion');

                // ========== RUTAS CON PARÁMETROS {id} (AL FINAL) ==========
                Route::get('/{id}/edit', [ProductoVentaController::class, 'editSimple'])
                    ->name('gestion.productos-venta-simple.edit');
                Route::post('/{id}/enviar-aprobacion', [ProductoVentaController::class, 'enviarAprobacion'])
                    ->name('gestion.productos-venta-simple.enviar-aprobacion');

                // ========== RUTAS DE DETALLE (reutilizadas) ==========
                Route::post('/detalle', [ProductoVentaController::class, 'storeDetalle'])
                    ->name('gestion.productos-venta-simple.detalle.store');
                Route::put('/detalle/{id}', [ProductoVentaController::class, 'updateDetalle'])
                    ->name('gestion.productos-venta-simple.detalle.update');
                Route::delete('/detalle/{id}', [ProductoVentaController::class, 'destroyDetalle'])
                    ->name('gestion.productos-venta-simple.detalle.destroy');
            });
            // Productos Aprobación Config
            Route::prefix('productos-aprobacion')->group(function () {
                Route::get('/config', [ProductoAprobacionConfigController::class, 'index'])->name('gestion.productos-aprobacion.config');
                Route::post('/config', [ProductoAprobacionConfigController::class, 'store'])->name('gestion.productos-aprobacion.config.store');
                Route::delete('/config/{id}', [ProductoAprobacionConfigController::class, 'destroy'])->name('gestion.productos-aprobacion.config.destroy');
                Route::post('/config/{id}/toggle', [ProductoAprobacionConfigController::class, 'toggle'])->name('gestion.productos-aprobacion.config.toggle');
                Route::get('/pendientes', [ProductoVentaController::class, 'pendientesAprobacion'])->name('gestion.productos-aprobacion.pendientes');
                Route::post('/votar/{id}', [ProductoVentaController::class, 'votarAprobacion'])->name('gestion.productos-aprobacion.votar');
                Route::get('/ver/{id}', [ProductoVentaController::class, 'verAprobacion'])->name('gestion.productos-aprobacion.ver');
            });
                // 🔥 AGREGAR ESTA RUTA
            Route::get('/producto-estado/insumos', [ProductoEstadoController::class, 'getInsumosId'])->name('gestion.producto-estado.insumos');

                
        });



        // ============================================================
        // 3.13.1 REPROCESA INVENTARIO
        // ============================================================
        Route::prefix('/ventas-editar')->group(function () {
            
            // 📋 GRID - Listado de ventas
            Route::get('/', [VentaEditarController::class, 'index'])->name('gestion.ventas-editar.index');
            
            // ✏️ FORMULARIO DE EDICIÓN
            Route::get('/{id}/edit', [VentaEditarController::class, 'edit'])->name('gestion.ventas-editar.edit');
            
            // 🔥 REPROCESAR INVENTARIO (POST)
            Route::post('/{id}/reprocesar', [VentaEditarController::class, 'reprocesarInventario'])->name('gestion.ventas-editar.reprocesar');
            
            // 💾 ACTUALIZAR VENTA (PUT)
            Route::put('/{id}', [VentaEditarController::class, 'update'])->name('gestion.ventas-editar.update');
            // 🔥 BUSCAR PRODUCTOS (NUEVO)
            Route::get('/buscar-productos', [VentaEditarController::class, 'buscarProductos'])->name('gestion.ventas-editar.buscar-productos');
        });
        // ============================================================
        // REPROCESAR RANGO DE FACTURAS
        // ============================================================
        Route::prefix('/ventas-reprocesar-rango')->group(function () {
            // 📋 Formulario
            Route::get('/', [VentaReprocesarRangoController::class, 'index'])
                ->name('gestion.ventas-reprocesar-rango.index');
            
            // 🔥 API: Obtener facturas por sucursal
            Route::get('/facturas-por-sucursal', [VentaReprocesarRangoController::class, 'getFacturasPorSucursal'])
                ->name('gestion.ventas-reprocesar-rango.facturas');
            
            // 🔥 Procesar rango de facturas
            Route::post('/procesar', [VentaReprocesarRangoController::class, 'procesarRango'])
                ->name('gestion.ventas-reprocesar-rango.procesar');
        });

        // ============================================================
        // 3.14 COMPRAS
        // ============================================================
        Route::prefix('compras')->group(function () {
            Route::get('/', [CompraController::class, 'index'])->name('compras.index');
            Route::get('/create', [CompraController::class, 'create'])->name('compras.create');
            Route::get('/gestion-estado', [CompraController::class, 'gestionEstado'])->name('compras.gestion-estado');
            Route::post('/crear', [CompraController::class, 'crearCompra'])->name('compras.crear');
            Route::put('/actualizar-cabecera/{id}', [CompraController::class, 'actualizarCabecera'])->name('compras.actualizar-cabecera');
            Route::post('/agregar-detalle', [CompraController::class, 'agregarDetalle'])->name('compras.agregar-detalle');
            Route::delete('/eliminar-detalle/{id}', [CompraController::class, 'eliminarDetalle'])->name('compras.eliminar-detalle');
            Route::post('/contabilizar/{id}', [CompraController::class, 'contabilizar'])->name('compras.contabilizar');
            Route::post('/{id}/cambiar-estado', [CompraController::class, 'cambiarEstado'])->name('compras.cambiar-estado');
            
            // 🔥 NUEVA RUTA PARA OBTENER JSON (para el modal)
            Route::get('/{id}/json', [CompraController::class, 'getJson'])->name('compras.json');
            
            Route::get('/{id}', [CompraController::class, 'show'])->name('compras.show');
            Route::get('/{id}/pdf', [CompraController::class, 'pdf'])->name('compras.pdf');
            Route::get('/{id}/edit', [CompraController::class, 'edit'])->name('compras.edit');
            Route::put('/actualizar-detalle/{id}', [CompraController::class, 'actualizarDetalle'])->name('compras.actualizar-detalle');
        });

        // ============================================================
        // 3.15 INGRESOS
        // ============================================================
        Route::prefix('ingresos')->group(function () {
            Route::get('/', [IngresoController::class, 'index'])->name('ingresos.index');
            Route::get('/create', [IngresoController::class, 'create'])->name('ingresos.create');
            Route::get('/gestion-estado', [IngresoController::class, 'gestionEstado'])->name('ingresos.gestion-estado');
            Route::post('/', [IngresoController::class, 'store'])->name('ingresos.store');
            Route::post('/{id}/cambiar-estado', [IngresoController::class, 'cambiarEstado'])->name('ingresos.cambiar-estado');
            Route::get('/{id}/edit', [IngresoController::class, 'edit'])->name('ingresos.edit');
            Route::put('/{id}', [IngresoController::class, 'update'])->name('ingresos.update');
            Route::get('/{id}/pdf', [IngresoController::class, 'pdf'])->name('ingresos.pdf');
            Route::get('/{id}', [IngresoController::class, 'show'])->name('ingresos.show');
        });

        // ============================================================
        // 3.16 EGRESOS
        // ============================================================
        Route::prefix('egresos')->group(function () {
            Route::get('/', [EgresoController::class, 'index'])->name('egresos.index');
            Route::get('/create', [EgresoController::class, 'create'])->name('egresos.create');
            Route::post('/', [EgresoController::class, 'store'])->name('egresos.store');
            Route::get('/{id}/edit', [EgresoController::class, 'edit'])->name('egresos.edit');
            Route::put('/{id}', [EgresoController::class, 'update'])->name('egresos.update');
            Route::get('/{id}/pdf', [EgresoController::class, 'pdf'])->name('egresos.pdf')->withoutMiddleware([\App\Http\Middleware\VerificarContexto::class]);
            Route::get('/gestion-estado', [EgresoController::class, 'gestionEstado'])->name('egresos.gestion-estado');
            Route::post('/{id}/cambiar-estado', [EgresoController::class, 'cambiarEstado'])->name('egresos.cambiar-estado');
        });

        // ============================================================
        // 3.17 REPORTES (TODOS LOS CONTROLLERS DE LA CARPETA Reportes)
        // ============================================================
        Route::prefix('reportes')->group(function () {
            // Informe de Ventas por Turno y Sucursal (Excel)
            Route::prefix('informe-ventas-turno-sucursal')->group(function () {
                Route::get('/', [\App\Http\Controllers\Gestion\Reportes\InformeVentasPorTurnoSucursalController::class, 'index'])
                    ->name('reportes.informe-turno-sucursal.index');
                Route::get('/exportar', [\App\Http\Controllers\Gestion\Reportes\InformeVentasPorTurnoSucursalController::class, 'exportarExcel'])
                    ->name('reportes.informe-turno-sucursal.exportar');
            });
            // Ventas por Vendedor
            Route::prefix('ventas-vendedor')->group(function () {
                Route::get('/', [ReporteVentasVendedorController::class, 'index'])->name('reporte-ventas-vendedor.index');
                Route::get('/detalle-producto', [ReporteVentasVendedorController::class, 'getDetalleProducto'])->name('reporte-ventas-vendedor.detalle');
                Route::get('/export', [ReporteVentasVendedorController::class, 'export'])->name('reporte-ventas-vendedor.export');
            });

            // ============================================================
            // 🔥 VENTAS POR OPERADOR (SUPERVISOR) - CORREGIDO
            // ============================================================
            Route::prefix('ventas-por-operador')->group(function () {
                // 📋 Reporte principal
                Route::get('/', [ReporteVentasSupervisorPorOperadorController::class, 'index'])
                    ->name('gestion.reportes.ventas-por-operador');
                
                // 🔥 Detalle para el modal
                Route::get('/detalle', [ReporteVentasSupervisorPorOperadorController::class, 'getVentasPorOperador'])
                    ->name('gestion.reportes.ventas-por-operador.detalle');
            });

            // Unidades Vendidas
            Route::prefix('unidades-ventas')->group(function () {
                Route::get('/', [ReporteUnidadesVentasController::class, 'index'])
                    ->name('gestion.reportes.unidades-ventas.index');
                Route::get('/data', [ReporteUnidadesVentasController::class, 'getData'])
                    ->name('gestion.reportes.unidades-ventas.data');
                Route::get('/productos', [ReporteUnidadesVentasController::class, 'getProductos'])
                    ->name('gestion.reportes.unidades-ventas.productos');
            });

            // Ventas por Sucursal
            Route::prefix('ventas-sucursal')->group(function () {
                Route::get('/', [ReporteVentasSucursalController::class, 'index'])->name('gestion.reporte-ventas-sucursal.index');
                Route::get('/detalle-producto', [ReporteVentasSucursalController::class, 'getDetalleProducto'])->name('gestion.reporte-ventas-sucursal.detalle-producto');
                Route::get('/vendedor/{id}', [ReporteVentasSucursalController::class, 'getVendedor'])->name('gestion.reporte-ventas-sucursal.vendedor');
            });

            // Listado de Facturas
            Route::prefix('listado-facturas')->group(function () {
                Route::get('/', [ReporteListadoFacturasController::class, 'index'])->name('gestion.reporte-listado-facturas.index');
                Route::get('/reimprimir/{id}', [ReporteListadoFacturasController::class, 'reimprimir'])->name('gestion.reporte-listado-facturas.reimprimir');
            });

            // Lista de Precios
            Route::prefix('lista-precios')->group(function () {
                Route::get('/', [ListaPreciosController::class, 'index'])->name('gestion.reportes.lista-precios');
                Route::get('/exportar', [ListaPreciosController::class, 'exportar'])->name('gestion.reportes.lista-precios.exportar');
                Route::get('/sucursal', [ListaPreciosController::class, 'indexSucursal'])->name('gestion.reportes.lista-precios.sucursal');
                Route::get('/exportar-sucursal', [ListaPreciosController::class, 'exportarPorSucursal'])->name('gestion.reportes.lista-precios.exportar-sucursal');
            });

            // Mayor de Cuenta
            Route::prefix('mayor-cuenta')->group(function () {
                Route::get('/', [MayorCuentaController::class, 'index'])->name('gestion.reportes.mayor-cuenta.index');
                Route::get('/por-sucursal', [MayorCuentaController::class, 'porSucursal'])->name('gestion.reportes.mayor-cuenta.por-sucursal');
                Route::get('/exportar', [MayorCuentaController::class, 'exportar'])->name('gestion.reportes.mayor-cuenta.exportar');
                Route::post('/exportar-por-sucursal', [MayorCuentaController::class, 'exportarPorSucursal'])->name('gestion.reportes.mayor-cuenta.exportar-por-sucursal');
            });

            // Resultados Comparativo
            Route::prefix('resultados-comparativo')->group(function () {
                Route::get('/', [ResultadosComparativoController::class, 'index'])->name('gestion.reportes.resultados-comparativo.index');
                Route::get('/exportar', [ResultadosComparativoController::class, 'exportar'])->name('gestion.reportes.resultados-comparativo.exportar');
            });

            // ============================================================
            // DETALLE VENTAS SUPERVISOR - INFORME PUNTO DE VENTA
            // ============================================================
            Route::prefix('informe-ventas')->group(function () {
                Route::get('/', [InformeVentasController::class, 'index'])
                    ->name('gestion.reportes.informe-ventas.index');

                // 🔥 NUEVO: Exportar a Excel
                Route::get('/exportar-excel', [InformeVentasController::class, 'exportarExcel'])
                    ->name('gestion.reportes.informe-ventas.exportar-excel');

                Route::get('/{id}/reimprimir', [InformeVentasController::class, 'reimprimir'])
                    ->name('gestion.reportes.informe-ventas.reimprimir');
            });

            // ---------- CONTROL INTERNO ----------
            Route::prefix('control-interno')->group(function () {
                // ============================================================
                // GESTIÓN DE VENTAS / FACTURAS
                // ============================================================
                Route::prefix('ventas')->group(function () {
                    // 📋 GESTIÓN DE ESTADOS
                    Route::get('/gestion-estado', [VentaController::class, 'gestionEstado'])->name('gestion.ventas.gestion-estado');
                    // 📋 Listado
                    Route::get('/', [VentaController::class, 'index'])->name('gestion.ventas.index');
                    // 🔍 Buscar productos
                    Route::get('/buscar-productos', [VentaController::class, 'buscarProductos'])->name('gestion.ventas.buscar-productos');
                    // 📊 Estadísticas
                    Route::get('/estadisticas', [VentaController::class, 'estadisticas'])->name('gestion.ventas.estadisticas');
                    // 👁️ VER DETALLE - Super Usuario
                    Route::get('/gestion-estado/{id}/show', [VentaController::class, 'showGestionEstado'])->name('gestion.ventas.gestion-estado.show');
                    Route::get('/gestion-estado/{id}/detalle', [VentaController::class, 'getDetalleFacturaModal'])->name('gestion.ventas.gestion-estado.detalle');
                    // ✏️ Editar factura
                    Route::get('/{id}/edit', [VentaController::class, 'edit'])->name('gestion.ventas.edit');
                    // 💾 Actualizar productos
                    Route::put('/{id}', [VentaController::class, 'update'])->name('gestion.ventas.update');
                    // Cambiar estado (Activar/Desactivar)
                    Route::post('/{id}/cambiar-estado', [VentaController::class, 'cambiarEstado'])->name('gestion.ventas.cambiar-estado');
                    // 🖨️ Reimprimir
                    Route::get('/{id}/reimprimir', [VentaController::class, 'reimprimir'])->name('gestion.ventas.reimprimir');
                    // 🔥 Obtener opciones
                    Route::get('/{id}/opciones', [VentaController::class, 'getOpcionesProducto'])->name('gestion.ventas.opciones');
                    // 👁️ VER DETALLE (NUEVO)
                    Route::get('/{id}/detalle-modal', [VentaController::class, 'getDetalleFacturaModal'])->name('gestion.ventas.detalle-modal');
                    // ============================================================
                    // MIS FACTURAS - Para operadores (editar SOLO opciones de combos)
                    // ============================================================
                    Route::prefix('mis-facturas')->group(function () {
                        // 📋 Listado de mis facturas
                        Route::get('/', [VentaController::class, 'misFacturas'])
                            ->name('gestion.mis-facturas');
                        
                        // ✏️ Editar opciones de mi factura
                        Route::get('/{id}/edit', [VentaController::class, 'editMisFacturas'])
                            ->name('gestion.mis-facturas.edit');
                        
                        // 💾 Actualizar mi factura
                        Route::put('/{id}', [VentaController::class, 'updateMisFacturas'])
                            ->name('gestion.mis-facturas.update');
                        
                        // 🖨️ Reimprimir mi factura
                        Route::get('/{id}/reimprimir', [VentaController::class, 'reimprimir'])
                            ->name('gestion.mis-facturas.reimprimir');
                        
                        // 👁️ VER DETALLE (NUEVO)
                        Route::get('/{id}/show', [VentaController::class, 'showMisFacturas'])
                            ->name('gestion.mis-facturas.show');
                    });
                });

                // Informe Sucursal
                Route::prefix('informe-sucursal')->group(function () {
                    Route::get('/', [InformeSucursalController::class, 'index'])->name('gestion.reportes.control-interno.informe-sucursal');
                    Route::get('/exportar', [InformeSucursalController::class, 'exportar'])->name('gestion.reportes.control-interno.informe-sucursal.exportar');
                });

                // Informe Sucursal Entre Fechas
                Route::prefix('informe-sucursal-entre-fechas')->group(function () {
                    Route::get('/', [InformeSucursalEntreFechasController::class, 'index'])->name('gestion.reportes.control-interno.informe-sucursal-entre-fechas');
                    Route::get('/exportar', [InformeSucursalEntreFechasController::class, 'exportar'])->name('gestion.reportes.control-interno.informe-sucursal-entre-fechas.exportar');
                });

                // Informe Sucursal Operador Comisionistas
                Route::prefix('informe-sucursal-operador-comisionistas')->group(function () {
                    Route::get('/', [InformeSucursalOperadorComisionistasController::class, 'index'])->name('gestion.reportes.control-interno.informe-sucursal-operador-comisionistas');
                    Route::get('/exportar', [InformeSucursalOperadorComisionistasController::class, 'exportar'])->name('gestion.reportes.control-interno.informe-sucursal-operador-comisionistas.exportar');
                });

                // Arqueo Caja Bolivianos
                Route::prefix('arqueo-caja-bolivianos')->group(function () {
                    Route::get('/', [ArqueoCajaBolivianosController::class, 'index'])->name('gestion.reportes.control-interno.arqueo-caja-bolivianos');
                    Route::get('/pdf', [ArqueoCajaBolivianosController::class, 'generarPdf'])->name('gestion.reportes.control-interno.arqueo-caja-bolivianos.pdf');
                });
                
                // Arqueo Caja Bolivianos por Operador
                Route::prefix('arqueo-caja-bolivianos-ci-operador')->group(function () {
                    Route::get('/', [ArqueoCajaBolivianosCIOperadorController::class, 'index'])->name('gestion.reportes.control-interno.arqueo-caja-bolivianos-ci-operador');
                    Route::get('/pdf', [ArqueoCajaBolivianosCIOperadorController::class, 'generarPdf'])->name('gestion.reportes.control-interno.arqueo-caja-bolivianos-ci-operador.pdf');
                    Route::get('/operadores', [ArqueoCajaBolivianosCIOperadorController::class, 'getOperadoresPorSucursal'])->name('gestion.reportes.control-interno.arqueo-caja-bolivianos-ci-operador.operadores');
                });

                // Arqueo Caja Chica por Operador
                Route::prefix('arqueo-caja-chica-ci')->group(function () {
                    Route::get('/', [ArqueoCajaChicaCIController::class, 'index'])->name('gestion.reportes.control-interno.arqueo-caja-chica-ci');
                    Route::get('/pdf', [ArqueoCajaChicaCIController::class, 'generarPdf'])->name('gestion.reportes.control-interno.arqueo-caja-chica-ci.pdf');                
                    Route::get('/operadores', [ArqueoCajaChicaCIController::class, 'getOperadoresPorSucursal'])->name('gestion.reportes.control-interno.arqueo-caja-chica-ci.operadores');
                });

                // Inventario Detallado
                Route::prefix('inventario-detalle')->group(function () {
                    Route::get('/', [InventarioDetalleController::class, 'index'])->name('gestion.reportes.control-interno.inventario-detalle');
                    Route::get('/movimientos', [InventarioDetalleController::class, 'getMovimientos'])->name('gestion.reportes.control-interno.inventario-detalle.movimientos');
                });

                // Reimpresión Inventario Físico
                Route::prefix('inventario-fisico-reimprime')->group(function () {
                    Route::get('/', [InventarioFisicoReimprimeController::class, 'index'])->name('gestion.reportes.control-interno.inventario-fisico-reimprime');
                    Route::get('/correlativos', [InventarioFisicoReimprimeController::class, 'getCorrelativos'])->name('gestion.reportes.control-interno.inventario-fisico-reimprime.correlativos');
                    Route::get('/pdf', [InventarioFisicoReimprimeController::class, 'generarPdf'])->name('gestion.reportes.control-interno.inventario-fisico-reimprime.pdf');
                });

                // 🆕 LISTA DE PRODUCTOS PARA INVENTARIO FÍSICO
                Route::prefix('inventario-fisico-lista-productos')->group(function () {
                    Route::get('/', [InventarioFisicoListaProductosController::class, 'index'])
                        ->name('gestion.reportes.control-interno.inventario-fisico-lista-productos');
                    Route::get('/excel', [InventarioFisicoListaProductosController::class, 'generarExcel'])
                        ->name('gestion.reportes.control-interno.inventario-fisico-lista-productos.excel');
                });
            });
        });
    });

    // ============================================================
    // 4. PREFIJO: VENTA FACTURA
    // ============================================================
    Route::prefix('venta-factura')->group(function () {
        Route::get('/crear', [NuevaVentaController::class, 'create'])->name('ventas.crear');
        Route::post('/store', [NuevaVentaController::class, 'store'])->name('ventas.store');
        Route::get('/nueva', [FormularioVentaController::class, 'create'])->name('ventas.formulario');
        Route::post('/guardar', [FormularioVentaController::class, 'store'])->name('ventas.guardar');
        Route::get('/pago', [PagoVentaController::class, 'create'])->name('ventas.pago');
        Route::post('/buscar-cliente', [PagoVentaController::class, 'buscarCliente'])->name('ventas.buscar-cliente');
        Route::post('/procesar-pago', [PagoVentaController::class, 'store'])->name('ventas.procesar-pago');
        Route::get('/factura-pdf/{id}', [PagoVentaController::class, 'facturaPdf'])->name('ventas.factura-pdf');
    });

    // ============================================================
    // 5. PREFIJO: VENTA TÁCTIL
    // ============================================================
    Route::prefix('venta-tactil')->group(function () {
        Route::get('/nueva', [NuevaVentaTactilController::class, 'create'])->name('venta-tactil.nueva');
        Route::post('/nueva', [NuevaVentaTactilController::class, 'store'])->name('venta-tactil.nueva.store');
        Route::get('/', [MenuTactilController::class, 'index'])->name('venta-tactil.index');
        Route::get('/carrito', [CarritoTactilController::class, 'index'])->name('venta-tactil.carrito');
        Route::get('/pago', [PagoVentaController::class, 'createTactil'])->name('venta-tactil.pago');
        Route::get('/categoria/{id}', [MenuTactilController::class, 'verCategoria'])->name('venta-tactil.categoria');
        Route::get('/combo/{id}', [MenuTactilController::class, 'getDetallesCombo']);
        // 🔥 AGREGAR ESTA LÍNEA:
        Route::get('/producto/{id}/disponibilidad', [MenuTactilController::class, 'verificarDisponibilidad']);
    });
    // 🔥 ADMINISTRAR MESAS
    Route::prefix('mesas')->name('mesas.')->group(function () {

        // 1. Rutas SIN {id} primero
        Route::get('/', [MesaController::class, 'index'])->name('index');
        Route::get('/gestion', [MesaController::class, 'gestion'])->name('gestion');
        Route::post('/', [MesaController::class, 'store'])->name('store');

        // 2. Zonas (también sin {id} en el primer segmento)
        Route::post('/zonas', [MesaController::class, 'storeZona'])->name('zonas.store');
        Route::delete('/zonas/{id}', [MesaController::class, 'destroyZona'])->name('zonas.destroy');

        // 3. Rutas con {id} al final
        Route::get('/{id}/abrir', [MesaController::class, 'abrir'])->name('abrir');
        Route::get('/{id}/detalle', [MesaController::class, 'detalle'])->name('detalle');
        Route::post('/{id}/liberar', [MesaController::class, 'liberar'])->name('liberar');
        Route::put('/{id}', [MesaController::class, 'update'])->name('update');
        Route::delete('/{id}', [MesaController::class, 'destroy'])->name('destroy');

        // 🔥 PEDIDO DE MESA (nuevo)
        Route::get('/{id}/pedido', [PedidoMesaController::class, 'index'])->name('pedido');
        Route::get('/{id}/agregar', [PedidoMesaController::class, 'agregarProductos'])->name('agregar');
    });
    // 🔥 COCINA / COMANDAS
    // 🔥 COCINA
    Route::prefix('cocina')->name('cocina.')->group(function () {
        Route::get('/', [ComandaController::class, 'index'])->name('index');
        Route::get('/pendientes', [ComandaController::class, 'pendientes'])->name('pendientes');
        Route::patch('/{id}/estado', [ComandaController::class, 'cambiarEstado'])->name('estado');
    });

    // 🔥 Enviar comanda (desde NavBar del menú táctil en modo mesa)
    Route::post('/comandas/enviar', [ComandaController::class, 'enviarACocina'])->name('comandas.enviar');
    
    // 🔥 CAJA
    Route::prefix('caja')->name('caja.')->group(function () {
        Route::get('/historial', [CajaController::class, 'historial'])->name('historial'); // 🔥 NUEVO
        Route::get('/ventas-por-facturar', [CajaController::class, 'index'])->name('index');
        Route::post('/ventas/{id}/facturar', [CajaController::class, 'facturar'])->name('facturar');
    });
    // ============================================================
    // 6. PREFIJO: API
    // ============================================================
    Route::prefix('api')->group(function () {
        // Venta Táctil
        Route::prefix('venta-tactil')->group(function () {
            Route::get('/carrito', [VentaTactilController::class, 'getCarrito']);
            Route::post('/agregar', [VentaTactilController::class, 'agregarProducto']);
            Route::post('/agregar-combo', [VentaTactilController::class, 'agregarCombo']);
            Route::put('/carrito/{itemId}', [VentaTactilController::class, 'actualizarCantidad']);
            Route::delete('/carrito/{itemId}', [VentaTactilController::class, 'eliminarProducto']);
            Route::delete('/cancelar', [VentaTactilController::class, 'cancelarVenta']);
        });

        // Venta (Normal)
        Route::prefix('venta')->group(function () {
            Route::get('/grupos', [FormularioVentaController::class, 'getGrupos']);
            Route::get('/productos/{idVentaGrupo}', [FormularioVentaController::class, 'getProductos']);
            Route::get('/precio-producto/{idProducto}', [FormularioVentaController::class, 'getPrecioProducto']);
            Route::get('/mapeos-metodos-pago', function () {
                $mapeos = App\Models\Gestion\Contabilidad\MetodoPagoMapeo::where('idCliente', session('cliente_id'))
                    ->where('idSucursal', session('cliente_sucursal_id'))
                    ->where('activo', 1)
                    ->get();
                
                $resultado = [];
                foreach ($mapeos as $m) {
                    if (!isset($resultado[$m->codigo_siat])) {
                        $resultado[$m->codigo_siat] = [];
                    }
                    if (!in_array($m->idContaCuenta, $resultado[$m->codigo_siat])) {
                        $resultado[$m->codigo_siat][] = $m->idContaCuenta;
                    }
                }
                return response()->json($resultado);
            });
        });

        // Catálogos (Facturación)
        Route::prefix('catalogos')->group(function () {
            Route::get('/tipos-documento', function () {
                try {
                    $response = Illuminate\Support\Facades\Http::timeout(10)->get('http://siat-app:80/api/v1/tipos-documento');
                    if ($response->successful()) {
                        return response()->json($response->json());
                    }
                    return response()->json([]);
                } catch (\Exception $e) {
                    return response()->json([]);
                }
            });

            Route::get('/monedas', function () {
                try {
                    $response = Illuminate\Support\Facades\Http::timeout(10)->get('http://siat-app:80/api/v1/monedas');
                    if ($response->successful()) {
                        $data = $response->json();
                        $monedas = isset($data['data']) ? $data['data'] : $data;
                        $bolivianos = array_filter($monedas, function($m) {
                            return $m['codigo'] == 1 || $m['sigla'] == 'BOB' || str_contains($m['descripcion'], 'Boliviano');
                        });
                        $resultado = array_values($bolivianos);
                        if (empty($resultado)) {
                            return response()->json([['id' => 1, 'codigo' => 1, 'sigla' => 'BOB', 'descripcion' => 'Boliviano']]);
                        }
                        return response()->json($resultado);
                    }
                    return response()->json([['id' => 1, 'sigla' => 'BOB', 'descripcion' => 'Boliviano']]);
                } catch (\Exception $e) {
                    \Log::error('Error cargando monedas: ' . $e->getMessage());
                    return response()->json([['id' => 1, 'sigla' => 'BOB', 'descripcion' => 'Boliviano']]);
                }
            });

            Route::get('/metodos-pago', [PagoVentaController::class, 'getMetodosPago']);
        });

        // Almacenes por Sucursal
        Route::get('/almacenes-por-sucursal/{sucursalId}', [InventarioFisicoController::class, 'getAlmacenes'])->name('api.almacenes.por-sucursal');
        
        // 🔥 NUEVA RUTA: Obtener fecha específica por ID
        Route::get('/fecha/{id}', [InventarioFisicoController::class, 'getFecha'])->name('api.fecha');
    });
    // Unidades de medida - FUERA DEL GRUPO inventario (en /api)
    Route::get('/api/unidades-medida', function () {
        $unidades = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_unidadmedida')
            ->orderBy('UnidadMedida')
            ->get(['IdUnidadMedida', 'UnidadMedida']);
        
        return response()->json($unidades);
    })->name('api.unidades-medida');

    
    // ============================================================
    // 7. PREFIJO: FACTURACIÓN
    // ============================================================
    Route::prefix('facturacion')->group(function () {
        // Métodos de Pago - Mapeo
        Route::prefix('metodos-pago/mapeo')->group(function () {
            Route::get('/', [MetodoPagoMapeoController::class, 'index'])->name('facturacion.metodos-pago.mapeo');
            Route::post('/', [MetodoPagoMapeoController::class, 'store'])->name('facturacion.metodos-pago.mapeo.store');
        });

        // Empresas
        Route::prefix('empresas')->group(function () {
            Route::get('/', [EmpresasHomeController::class, 'index'])->name('facturacion.empresas.home');
            Route::get('/crear', [EmpresaController::class, 'create'])->name('facturacion.empresas.create');
            Route::post('/crear', [EmpresaController::class, 'store'])->name('facturacion.empresas.store');
            Route::get('/importar', [ImportarEmpresaController::class, 'index'])->name('facturacion.empresas.importar');
            Route::post('/importar', [ImportarEmpresaController::class, 'store'])->name('facturacion.empresas.importar.store');
            Route::get('/clientes', [ImportarEmpresaController::class, 'clientes'])->name('facturacion.empresas.clientes');
            Route::get('/ultimo-id-fecha', [EmpresaController::class, 'ultimoIdFecha'])->name('facturacion.empresas.ultimo-id-fecha');
        });

        // Sucursales
        Route::prefix('sucursales')->group(function () {
            Route::get('/', [SucursalesHomeController::class, 'index'])->name('facturacion.sucursales.home');
            Route::get('/create', [SucursalController::class, 'create'])->name('facturacion.sucursales.create');
            Route::post('/', [SucursalController::class, 'store'])->name('facturacion.sucursales.store');
            Route::get('/clientes', [SucursalController::class, 'clientes'])->name('facturacion.sucursales.clientes');
            Route::get('/plazas', [SucursalController::class, 'plazas'])->name('facturacion.sucursales.plazas');
            Route::get('/empresa-por-cliente', [SucursalController::class, 'empresaPorCliente'])->name('facturacion.sucursales.empresaPorCliente');
        });

        // Importar Sucursales
        Route::prefix('importar/sucursales')->group(function () {
            Route::get('/', [ImportarSucursalController::class, 'index'])->name('facturacion.importar.sucursales.index');
            Route::post('/', [ImportarSucursalController::class, 'store'])->name('facturacion.importar.sucursales.store');
            Route::get('/clientes', [ImportarSucursalController::class, 'clientes'])->name('facturacion.importar.sucursales.clientes');
            Route::get('/sucursales', [ImportarSucursalController::class, 'sucursales'])->name('facturacion.importar.sucursales.lista');
        });

        // Puntos de Venta
        Route::prefix('puntos-venta')->group(function () {
            Route::get('/', [PuntoVentaHomeController::class, 'index'])->name('facturacion.puntos-venta.home');
            Route::get('/crear', [PuntoVentaController::class, 'create'])->name('facturacion.puntos-venta.create');
            Route::post('/', [PuntoVentaController::class, 'store'])->name('facturacion.puntos-venta.store');
            Route::get('/sucursales', [PuntoVentaController::class, 'sucursales'])->name('facturacion.puntos-venta.sucursales');
        });

        // SIAT
        Route::prefix('siat')->group(function () {
            // CUIS
            Route::prefix('cuis')->group(function () {
                Route::get('/vigente', [SiatCuisController::class, 'vigente'])->name('facturacion.siat.cuis.vigente');
                Route::post('/solicitar', [SiatCuisController::class, 'solicitar'])->name('facturacion.siat.cuis.solicitar');
            });

            // CUFD
            Route::prefix('cufd')->group(function () {
                Route::get('/vigente', [SiatCufdController::class, 'vigente'])->name('facturacion.siat.cufd.vigente');
                Route::post('/solicitar', [SiatCufdController::class, 'solicitar'])->name('facturacion.siat.cufd.solicitar');
            });

            // Catálogos
            Route::prefix('catalogos')->group(function () {
                Route::get('/', [SiatCatalogoController::class, 'index'])->name('facturacion.siat.catalogos.index');
                Route::post('/sync', [SiatCatalogoController::class, 'syncAll'])->name('facturacion.siat.catalogos.sync');
                Route::post('/sync/{key}', [SiatCatalogoController::class, 'syncOne'])->name('facturacion.siat.catalogos.syncOne');
                Route::post('/ping', [SiatCatalogoController::class, 'pingFechaHora'])->name('facturacion.siat.catalogos.ping');
            });

            // Operaciones
            Route::prefix('operaciones')->group(function () {
                Route::get('/cierre', [SiatOperacionesController::class, 'showCierre'])->name('facturacion.siat.operaciones.cierre');
                Route::post('/cierre', [SiatOperacionesController::class, 'cierre'])->name('facturacion.siat.operaciones.cierre.post');
            });
        });
    });

    // ============================================================
    // 8. PREFIJO: PDV (PUNTO DE VENTA)
    // ============================================================
    Route::prefix('pdv')->group(function () {
        // Borrar Liquidación
        Route::prefix('borrar-liquidacion')->group(function () {
            Route::get('/', [PdvBorrarLiquidacionController::class, 'index'])->name('pdv.borrar-liquidacion.index');
            Route::get('/liquidaciones', [PdvBorrarLiquidacionController::class, 'getLiquidaciones'])->name('pdv.borrar-liquidacion.liquidaciones');
            Route::post('/eliminar', [PdvBorrarLiquidacionController::class, 'eliminar'])->name('pdv.borrar-liquidacion.eliminar');
        });
    });

    // ============================================================
    // 9. PREFIJO: COMBO OPCIONES
    // ============================================================
    Route::prefix('combo-opciones')->group(function () {
        Route::get('/{idProductoCombo}/composicion', [ComboOpcionController::class, 'getComposicion']);
        Route::get('/{idProductoCombo}', [ComboOpcionController::class, 'index']);
        Route::get('/productos/disponibles', [ComboOpcionController::class, 'getProductosDisponibles']);
        Route::post('/', [ComboOpcionController::class, 'store']);
        Route::put('/{id}', [ComboOpcionController::class, 'update']);
        Route::delete('/{id}', [ComboOpcionController::class, 'destroy']);
        // ✅ NUEVAS RUTAS
        Route::get('/{idProductoCombo}/con-cantidades', [ComboOpcionController::class, 'getOpcionesConCantidades']);
        Route::post('/guardar-seleccion', [ComboOpcionController::class, 'guardarSeleccionCantidades']);
        Route::post('/calcular-descuento', [ComboOpcionController::class, 'calcularDescuentoInventario']);
    });

    // ============================================================
    // 10. PREFIJO: OPERACIÓN
    // ============================================================
    Route::prefix('operacion')->group(function () {
        // Producción
        Route::prefix('produccion')->middleware(['contexto.requerido'])->group(function () {
            Route::prefix('cronograma')->group(function () {
                Route::get('/', [CronogramaController::class, 'index'])->name('operacion.produccion.cronograma.index');
                Route::get('/ver', [CronogramaController::class, 'show'])->name('operacion.produccion.cronograma.show');
                Route::post('/', [CronogramaController::class, 'store'])->name('operacion.produccion.cronograma.store');
                Route::delete('/{id}', [CronogramaController::class, 'destroy'])->name('operacion.produccion.cronograma.destroy');
            });
        });

        // Pedidos
        Route::prefix('pedidos')->group(function () {
            // Hora Límite
            Route::prefix('hora-limite')->group(function () {
                Route::get('/', [HoraLimiteController::class, 'index'])->name('operacion.pedidos.hora-limite.index');
                Route::post('/', [HoraLimiteController::class, 'store'])->name('operacion.pedidos.hora-limite.store');
                Route::put('/{id}', [HoraLimiteController::class, 'update'])->name('operacion.pedidos.hora-limite.update');
                Route::delete('/{id}', [HoraLimiteController::class, 'destroy'])->name('operacion.pedidos.hora-limite.destroy');
            });

            // Pedido NORMAL
            Route::prefix('pedido')->group(function () {
                Route::get('/', [PedidoController::class, 'index'])->name('operacion.pedidos.pedido.index');
                Route::post('/', [PedidoController::class, 'store'])->name('operacion.pedidos.pedido.store');
                Route::delete('/{id}', [PedidoController::class, 'destroy'])->name('operacion.pedidos.pedido.destroy');
                Route::post('/api/validar-producto', [PedidoController::class, 'apiValidarProducto']);
                Route::post('/api/validar-hora-limite', [PedidoController::class, 'apiValidarHoraLimite']);
                Route::get('/api/fecha-hora', [PedidoController::class, 'apiGetFechaHora']);
            });

            // ============================================================
            // PEDIDOS EXTRAORDINARIOS
            // ============================================================
            Route::prefix('pedidos-extraordinarios')->group(function () {
                Route::get('/', [PedidoExtraordinarioController::class, 'index'])
                    ->name('operacion.pedidos.pedidos-extraordinarios.index');
                
                Route::post('/', [PedidoExtraordinarioController::class, 'store'])
                    ->name('operacion.pedidos.pedidos-extraordinarios.store');
                
                Route::get('/{id}/editar', [PedidoExtraordinarioController::class, 'edit'])
                    ->name('operacion.pedidos.pedidos-extraordinarios.edit');
                
                Route::delete('/{id}', [PedidoExtraordinarioController::class, 'destroy'])
                    ->name('operacion.pedidos.pedidos-extraordinarios.destroy');
                
                Route::post('/api/validar-producto', [PedidoExtraordinarioController::class, 'apiValidarProducto'])
                    ->name('operacion.pedidos.pedidos-extraordinarios.api.validar-producto');
                
                Route::post('/api/validar-hora-limite', [PedidoExtraordinarioController::class, 'apiValidarHoraLimite'])
                    ->name('operacion.pedidos.pedidos-extraordinarios.api.validar-hora-limite');
            });

            // ============================================================
            // PEDIDOS EXTRAORDINARIOS POR SUCURSAL
            // ============================================================
            Route::prefix('pedidos-extraordinarios-sucursal')->group(function () {
                Route::get('/', [PedidoExtraordinarioSucursalController::class, 'index'])
                    ->name('operacion.pedidos.pedidos-extraordinarios-sucursal.index');
                
                Route::post('/', [PedidoExtraordinarioSucursalController::class, 'store'])
                    ->name('operacion.pedidos.pedidos-extraordinarios-sucursal.store');
                
                Route::get('/{id}/editar', [PedidoExtraordinarioSucursalController::class, 'edit'])
                    ->name('operacion.pedidos.pedidos-extraordinarios-sucursal.edit');
                
                Route::delete('/{id}', [PedidoExtraordinarioSucursalController::class, 'destroy'])
                    ->name('operacion.pedidos.pedidos-extraordinarios-sucursal.destroy');
                
                Route::post('/api/validar-hora', [PedidoExtraordinarioSucursalController::class, 'apiValidarHora'])
                    ->name('operacion.pedidos.pedidos-extraordinarios-sucursal.api.validar-hora');
            });

            // ============================================================
            // CLIENTES MAYORISTAS (Contenedores + Pedidos)
            // 🔥 Middleware anti-bfcache: evita que el navegador sirva
            //    el Review desde memoria después de finalizar un pedido.
            // ============================================================
            Route::prefix('clientes-mayoristas')
                ->middleware(['prevent.inertia.cache'])
                ->group(function () {
                    // ============================================================
                    // CONTRATOS
                    // ============================================================
                    Route::prefix('contratos')->group(function () {
                        Route::get('/', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContratoController::class, 'index'])
                            ->name('operacion.pedidos.clientes-mayoristas.contratos.index');

                        Route::post('/', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContratoController::class, 'store'])
                            ->name('operacion.pedidos.clientes-mayoristas.contratos.store');

                        Route::get('/{id}', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContratoController::class, 'show'])
                            ->name('operacion.pedidos.clientes-mayoristas.contratos.show');

                        Route::put('/{id}', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContratoController::class, 'update'])
                            ->name('operacion.pedidos.clientes-mayoristas.contratos.update');

                        Route::post('/{id}/cancelar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContratoController::class, 'cancelar'])
                            ->name('operacion.pedidos.clientes-mayoristas.contratos.cancelar');
                    });
                // ============================================================
                // BILLETERAS
                // ============================================================
                Route::prefix('billeteras')->group(function () {
                    Route::get('/', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.index');
                    
                    Route::post('/', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'store'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.store');
                    
                    Route::get('/api/operadores-disponibles', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'operadoresDisponibles'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.api.operadores');
                    // ✅ NUEVA RUTA: PDF del pedido
                    Route::get('/pedido/{idPedido}/pdf-reporte', [BilleteraClienteController::class, 'exportarPdfPedido'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.pedido-pdf');
                    Route::get('/{id}', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'show'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.show');
                    
                    Route::post('/{id}/cargar-saldo', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'cargarSaldo'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.cargar-saldo');
                    
                    Route::post('/{id}/ajustar-saldo', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'ajustarSaldo'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.ajustar-saldo');
                    
                    Route::post('/{id}/activar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'activar'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.activar');
                    
                    Route::post('/{id}/inactivar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'inactivar'])
                        ->name('operacion.pedidos.clientes-mayoristas.billeteras.inactivar');
                    Route::get('/{id}/pdf-movimientos', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'exportarPdfMovimientos'])
                         ->name('operacion.pedidos.clientes-mayoristas.billeteras.pdf-movimientos');
                });

                // ============================================================
                // MI BILLETERA (operador)
                // ============================================================
                Route::prefix('mi-billetera')->group(function () {
                    Route::get('/', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'miBilletera'])
                        ->name('operacion.pedidos.clientes-mayoristas.mi-billetera');
                    
                    Route::get('/api/mi-saldo', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraClienteController::class, 'apiMiSaldo'])
                        ->name('operacion.pedidos.clientes-mayoristas.mi-billetera.api.saldo');
                });
                // ============================================================
                // RECARGA QR DE BILLETERA (operador - solo su propia billetera)
                // ============================================================
                Route::prefix('mi-billetera/recarga-qr')->group(function () {
                    Route::post('/generar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraRecargaQRController::class, 'generarQR'])
                        ->name('operacion.pedidos.clientes-mayoristas.mi-billetera.recarga-qr.generar');

                    Route::get('/{id}/estado', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraRecargaQRController::class, 'verificarEstado'])
                        ->name('operacion.pedidos.clientes-mayoristas.mi-billetera.recarga-qr.estado');

                    Route::post('/{id}/cancelar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraRecargaQRController::class, 'cancelar'])
                        ->name('operacion.pedidos.clientes-mayoristas.mi-billetera.recarga-qr.cancelar');

                    Route::get('/historial', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraRecargaQRController::class, 'historial'])
                        ->name('operacion.pedidos.clientes-mayoristas.mi-billetera.recarga-qr.historial');
                });
                // ============================================================
                // CONTENEDORES
                // ============================================================
                Route::prefix('contenedores')->group(function () {
                    // Listado principal
                    Route::get('/', [ContenedorController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.index');
                    
                    // Gestión de estados
                    Route::get('/gestion-estado', [ContenedorController::class, 'gestionEstado'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.gestion-estado');
                    
                    // Crear / Editar
                    Route::get('/create', [ContenedorController::class, 'create'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.create');
                    
                    Route::post('/', [ContenedorController::class, 'store'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.store');
                    
                    // ✅ RUTAS FIJAS (sin {id}) - DEBEN IR PRIMERO
                    Route::get('/clientes-disponibles', [ContenedorController::class, 'getClientesDisponibles'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.clientes-disponibles');
                    
                    // ✅ VERSIÓN SUPERVISOR (sin botón "Nuevo Contenedor")
                    Route::get('/supervisor', [ContenedorController::class, 'indexSupervisor'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.index-supervisor');
                    
                    // ✅ EXPORTACIONES (sin {id} - DEBEN IR ANTES DE /{id})
                    Route::get('/exportar-pdf', [ContenedorController::class, 'exportarPdf'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.exportar-pdf');
                    
                    Route::get('/exportar-excel', [ContenedorController::class, 'exportarExcel'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.exportar-excel');
                    
                    // ✅ RUTAS CON {id}
                    Route::get('/{id}/edit', [ContenedorController::class, 'edit'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.edit');
                    
                    Route::put('/{id}', [ContenedorController::class, 'update'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.update');
                    
                    Route::get('/{id}', [ContenedorController::class, 'show'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.show');
                    
                    Route::delete('/{id}', [ContenedorController::class, 'destroy'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.destroy');
                    
                    Route::post('/{id}/asignar-grupos', [ContenedorController::class, 'asignarGrupos'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.asignar-grupos');
                    
                    Route::post('/{id}/finalizar', [ContenedorController::class, 'finalizar'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.finalizar');
                    
                    Route::post('/{id}/cambiar-estado', [ContenedorController::class, 'cambiarEstado'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.cambiar-estado');
                    
                    Route::post('/{id}/toggle-estado', [ContenedorController::class, 'toggleEstado'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.toggle-estado');
                    
                    Route::get('/{id}/productos', [ContenedorController::class, 'getProductos'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.productos');
                    
                    // ✅ NUEVAS RUTAS - GRUPOS EN CONTENEDOR
                    Route::get('/{contenedorId}/grupos-asignados', [ContenedorGrupoClienteController::class, 'getGruposAsignados'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.grupos-asignados');

                    Route::get('/{contenedorId}/grupos-disponibles', [ContenedorGrupoClienteController::class, 'getGruposDisponibles'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.grupos-disponibles');

                    Route::post('/{contenedorId}/grupos', [ContenedorGrupoClienteController::class, 'asignarGrupo'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.asignar-grupo');

                    Route::delete('/grupos/{id}', [ContenedorGrupoClienteController::class, 'eliminarGrupo'])
                        ->name('operacion.pedidos.clientes-mayoristas.contenedores.eliminar-grupo');
                    
                    // TIPOS DE CONTENEDOR
                    Route::prefix('tipos')->group(function () {
                        Route::get('/', [ContenedorTipoController::class, 'index'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.index');
                        
                        Route::get('/create', [ContenedorTipoController::class, 'create'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.create');
                        
                        Route::post('/', [ContenedorTipoController::class, 'store'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.store');
                        
                        Route::get('/{id}/edit', [ContenedorTipoController::class, 'edit'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.edit');
                        
                        Route::put('/{id}', [ContenedorTipoController::class, 'update'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.update');
                        
                        Route::delete('/{id}', [ContenedorTipoController::class, 'destroy'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.destroy');
                        
                        Route::post('/{id}/cambiar-estado', [ContenedorTipoController::class, 'cambiarEstado'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.cambiar-estado');
                        
                        Route::get('/list', [ContenedorTipoController::class, 'getTipos'])
                            ->name('operacion.pedidos.clientes-mayoristas.contenedores.tipos.list');
                    });
                    Route::post('/{id}/asignar-producto-unico',[ContenedorController::class, 'asignarProductoUnico'])->name('operacion.pedidos.clientes-mayoristas.contenedores.asignar-producto-unico');
                });
                // ============================================================
                // ENVÍOS GRATIS POR CLIENTE
                // ============================================================
                Route::prefix('envios-gratis')->group(function () {
                    Route::get('/', [EnvioGratisController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios-gratis.index');

                    Route::get('/clientes', [EnvioGratisController::class, 'getClientes'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios-gratis.clientes');

                    Route::post('/guardar', [EnvioGratisController::class, 'guardar'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios-gratis.guardar');
                });
                // ============================================================
                // SUB CLIENTES PEDIDOS CLIENTES
                // ============================================================
                Route::prefix('subclientes')->group(function () {
                    Route::get('/', [SubClienteOperadorController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.subclientes.index');

                    Route::get('/mis-subclientes', [SubClienteOperadorController::class, 'getSubClientes'])
                        ->name('operacion.pedidos.clientes-mayoristas.subclientes.mis-subclientes');

                    Route::get('/buscar-identificadores', [SubClienteOperadorController::class, 'buscarIdentificadores'])
                        ->name('operacion.pedidos.clientes-mayoristas.subclientes.buscar-identificadores');
                    Route::post('/crear-identificador', [SubClienteOperadorController::class, 'storeIdentificador'])
                        ->name('operacion.pedidos.clientes-mayoristas.subclientes.crear-identificador');
                    Route::post('/', [SubClienteOperadorController::class, 'store'])
                        ->name('operacion.pedidos.clientes-mayoristas.subclientes.store');

                    Route::put('/{id}', [SubClienteOperadorController::class, 'update'])
                        ->name('operacion.pedidos.clientes-mayoristas.subclientes.update');

                    Route::delete('/{id}', [SubClienteOperadorController::class, 'destroy'])
                        ->name('operacion.pedidos.clientes-mayoristas.subclientes.destroy');
                });
                // ============================================================
                // SUCURSALES DE ENTREGA
                // ============================================================
                Route::prefix('sucursales-entrega')->group(function () {
                    // ESTA VA PRIMERO:
                    Route::get('/operadores', [SucursalEntregaController::class, 'getOperadores'])
                        ->name('operacion.pedidos.clientes-mayoristas.sucursales-entrega.operadores');

                    Route::get('/', [SucursalEntregaController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.sucursales-entrega.index');

                    Route::post('/', [SucursalEntregaController::class, 'store'])
                        ->name('operacion.pedidos.clientes-mayoristas.sucursales-entrega.store');

                    Route::put('/{id}', [SucursalEntregaController::class, 'update'])
                        ->name('operacion.pedidos.clientes-mayoristas.sucursales-entrega.update');

                    Route::patch('/{id}/toggle', [SucursalEntregaController::class, 'toggleActivo'])
                        ->name('operacion.pedidos.clientes-mayoristas.sucursales-entrega.toggle');
                });
                // ============================================================
                // PEDIDOS CLIENTES
                // ============================================================
                Route::prefix('pedidos-clientes')->group(function () {

                    // ============================================================
                    // 1. RUTAS ESTÁTICAS (sin {id}) — SIEMPRE VAN PRIMERO
                    // ============================================================

                    // Lista de pedidos
                    Route::get('/', [PedidoClienteController::class, 'index'])
                        ->name('operacion.pedidos-clientes.pedidos.index');

                    // Crear nuevo pedido
                    Route::get('/create', [PedidoClienteController::class, 'create'])
                        ->name('operacion.pedidos-clientes.pedidos.create');

                    // 🔥 Reabrir pedidos (VISTA) — estática, va antes de /{id}/...
                    Route::get('/reabrir', [PedidoClienteController::class, 'reabrirPedidoVista'])
                        ->name('operacion.pedidos-clientes.pedidos.reabrir.vista');

                    // Reclamos
                    Route::get('/mis-reclamos', [PedidoClienteController::class, 'misReclamos'])
                        ->name('operacion.pedidos-clientes.pedidos.mis-reclamos');

                    // ============================================================
                    // 2. APIs ESTÁTICAS (sin {id}) — también van antes de /{id}/...
                    // ============================================================

                    // Verificar fecha de envío
                    Route::post('/verificar-fecha-envio', [PedidoClienteController::class, 'verificarFechaEnvio'])
                        ->name('operacion.pedidos-clientes.pedidos.verificar-fecha-envio');

                    // Validar hora límite (clientes mayoristas)
                    Route::post('/api/validar-hora-limite', [PedidoClienteController::class, 'apiValidarHoraLimite'])
                        ->name('operacion.pedidos-clientes.api.validar-hora-limite');

                    // Carrito: actualizar contenedor
                    Route::put('/carrito/contenedor', [PedidoClienteController::class, 'actualizarContenedor'])
                        ->name('operacion.pedidos-clientes.api.carrito.actualizar-contenedor');

                    // Carrito: agregar al carrito
                    Route::post('/carrito/agregar', [PedidoClienteController::class, 'agregarAlCarrito'])
                        ->name('operacion.pedidos-clientes.api.carrito.agregar');

                    // Carrito: agregar N rejillas (producto único)
                    Route::post('/carrito/agregar-rejillas', [PedidoClienteController::class, 'agregarRejillas'])
                        ->name('operacion.pedidos-clientes.api.carrito.agregar-rejillas');

                    // Carrito: cambiar tipo de precio del borrador
                    Route::post('/carrito/cambiar-tipo-precio', [PedidoClienteController::class, 'cambiarTipoPrecio'])
                        ->name('operacion.pedidos-clientes.api.carrito.cambiar-tipo-precio');

                    // Carrito: eliminar detalle
                    Route::delete('/carrito/detalle/{id}', [PedidoClienteController::class, 'eliminarDelCarrito'])
                        ->name('operacion.pedidos-clientes.api.carrito.eliminar');

                    // Carrito: vaciar
                    Route::delete('/carrito/{id}/vaciar', [PedidoClienteController::class, 'vaciarCarrito'])
                        ->name('operacion.pedidos-clientes.api.carrito.vaciar');

                    // Contenedor: productos (legado)
                    Route::get('/contenedor/{id}/productos', [ContenedorController::class, 'getProductos'])
                        ->name('operacion.pedidos-clientes.api.contenedor-productos');

                    // Contenedor: productos con precios del operador
                    Route::get('/contenedor/{id}/productos-precios', [PedidoClienteController::class, 'getProductosContenedorConPrecios'])
                        ->name('operacion.pedidos-clientes.api.contenedor-productos-precios');

                    // ============================================================
                    // 3. RUTAS CON {id} — VAN AL FINAL
                    // ============================================================

                    // Detalles del pedido (para modal)
                    Route::get('/{id}/detalles', [PedidoClienteController::class, 'getDetalles'])
                        ->name('operacion.pedidos-clientes.api.detalles');

                    // Ver detalle del pedido (vista completa)
                    Route::get('/{id}/show', [PedidoClienteController::class, 'show'])
                        ->name('operacion.pedidos-clientes.pedidos.show');

                    // Revisar pedido
                    Route::get('/{id}/review', [PedidoClienteController::class, 'review'])
                        ->name('operacion.pedidos-clientes.pedidos.review');

                    // Finalizar pedido
                    Route::post('/{id}/finalizar', [PedidoClienteController::class, 'finalizarPedido'])
                        ->name('operacion.pedidos-clientes.pedidos.finalizar');

                    // PDF del pedido
                    Route::get('/{id}/pdf', [PedidoClienteController::class, 'generarPdf'])
                        ->name('operacion.pedidos-clientes.pedidos.pdf');

                    // Progreso del pedido
                    Route::get('/{id}/progreso', [PedidoClienteController::class, 'getProgreso'])
                        ->name('operacion.pedidos-clientes.pedidos.progreso');

                    // Recalcular tipo de precio (para Review)
                    Route::post('/{id}/recalcular-tipo-precio', [PedidoClienteController::class, 'recalcularTipoPrecio'])
                        ->name('operacion.pedidos-clientes.pedidos.recalcular-tipo-precio');

                    // PAGO QR
                    Route::post('/{id}/generar-qr', [PedidoClienteController::class, 'generarQRPedido'])
                        ->name('operacion.pedidos-clientes.pedidos.generar-qr');

                    Route::get('/{id}/estado-pago', [PedidoClienteController::class, 'verificarEstadoPago'])
                        ->name('operacion.pedidos-clientes.pedidos.estado-pago');

                    Route::post('/{id}/cancelar-qr', [PedidoClienteController::class, 'cancelarQRPedido'])
                        ->name('operacion.pedidos-clientes.pedidos.cancelar-qr');

                    // Finalizar pedido con billetera
                    Route::post('/{id}/finalizar-con-billetera', [PedidoClienteController::class, 'finalizarConBilletera'])
                        ->name('operacion.pedidos-clientes.pedidos.finalizar-con-billetera');

                    // 🔥 Reabrir pedido (ACCIÓN) — con {idPedido}, va al final
                    Route::post('/{idPedido}/reabrir', [PedidoClienteController::class, 'reabrirPedido'])
                        ->name('operacion.pedidos-clientes.pedidos.reabrir');
                });
                
                // ============================================================
                // OPERADORES PEDIDOCLIENTES
                // ============================================================
                Route::prefix('operadores-pedidoclientes')->group(function () {
                    // ============================================================
                    // ✅ RUTAS FIJAS (SIN {id}) - DEBEN IR PRIMERO
                    // ============================================================
                    
                    Route::get('/', [OperadorPedidoClientesController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.operadores-pedidoclientes.index');
                    
                    Route::post('/', [OperadorPedidoClientesController::class, 'store'])
                        ->name('operacion.pedidos.clientes-mayoristas.operadores-pedidoclientes.store');
                    
                    // ✅ Buscar operador existente por identificador (para autocompletar el modal)
                    Route::get('/buscar-identificador/{idIdentificador}', [OperadorPedidoClientesController::class, 'buscarPorIdentificador'])
                        ->name('operacion.pedidos.clientes-mayoristas.operadores-pedidoclientes.buscar-identificador');
                    
                    // ============================================================
                    // ✅ RUTAS CON {id} - DEBEN IR AL FINAL
                    // ============================================================
                    
                    Route::put('/{id}', [OperadorPedidoClientesController::class, 'update'])
                        ->name('operacion.pedidos.clientes-mayoristas.operadores-pedidoclientes.update');
                    
                    Route::post('/{id}/toggle', [OperadorPedidoClientesController::class, 'toggle'])
                        ->name('operacion.pedidos.clientes-mayoristas.operadores-pedidoclientes.toggle');
                    
                    Route::delete('/{id}', [OperadorPedidoClientesController::class, 'destroy'])
                        ->name('operacion.pedidos.clientes-mayoristas.operadores-pedidoclientes.destroy');
                });
                // ============================================================
                // GRUPOS DE CLIENTES (TARIFAS)
                // ============================================================
                Route::prefix('grupos-clientes')->group(function () {
                    Route::get('/', [GrupoClienteController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.index');

                    Route::get('/create', [GrupoClienteController::class, 'create'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.create');

                    Route::post('/', [GrupoClienteController::class, 'store'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.store');

                    // ✅ RUTAS FIJAS (SIN {id}) - DEBEN IR PRIMERO
                    Route::get('/buscar-cliente', [GrupoClienteController::class, 'buscarCliente'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.buscar-cliente');

                    // ✅ EXPORTAR EXCEL - ANTES DE /{id}
                    Route::get('/exportar-excel', [GrupoClienteReporteController::class, 'exportarExcel'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.exportar-excel');

                    // ✅ RUTAS CON {id} - DESPUÉS
                    Route::get('/{id}/edit', [GrupoClienteController::class, 'edit'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.edit');

                    Route::put('/{id}', [GrupoClienteController::class, 'update'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.update');

                    Route::post('/{id}/cambiar-estado', [GrupoClienteController::class, 'cambiarEstado'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.cambiar-estado');

                    Route::delete('/{id}', [GrupoClienteController::class, 'destroy'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.destroy');

                    // Pestaña 1: Clientes
                    Route::get('/{id}/clientes-disponibles', [GrupoClienteController::class, 'getClientesDisponibles'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.clientes-disponibles');

                    Route::post('/{id}/asignar-clientes', [GrupoClienteController::class, 'asignarClientes'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.asignar-clientes');

                    // Pestaña 2: Productos y precios
                    Route::get('/{id}/productos', [GrupoClienteController::class, 'getProductos'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.productos');

                    Route::post('/{id}/asignar-productos', [GrupoClienteController::class, 'asignarProductos'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.asignar-productos');

                    Route::delete('/{id}/productos/{idProducto}', [GrupoClienteController::class, 'eliminarProducto'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.eliminar-producto');

                    // Pestaña 4: Mínimos por grupo de clientes
                    Route::get('/{id}/minimos', [GrupoClienteController::class, 'getMinimos'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.minimos');

                    Route::post('/{id}/minimos', [GrupoClienteController::class, 'guardarMinimos'])
                        ->name('operacion.pedidos.clientes-mayoristas.grupos-clientes.guardar-minimos');
                });

                // ============================================================
                // ✅ NUEVO: MÍNIMOS GLOBALES
                // ============================================================
                Route::prefix('minimos-globales')->group(function () {
                    // Ya existentes
                    Route::get('/', [MinimoGlobalController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.minimos.index');

                    Route::get('/estructura', [MinimoGlobalController::class, 'getEstructura'])
                        ->name('operacion.pedidos.clientes-mayoristas.minimos.estructura');

                    Route::post('/guardar', [MinimoGlobalController::class, 'guardar'])
                        ->name('operacion.pedidos.clientes-mayoristas.minimos.guardar');

                    Route::delete('/limpiar', [MinimoGlobalController::class, 'limpiarTodo'])
                        ->name('operacion.pedidos.clientes-mayoristas.minimos.limpiar');

                    // ✅ NUEVAS RUTAS: Productos individuales
                    Route::prefix('producto')->group(function () {
                        Route::post('/guardar', [ProductoMinimoController::class, 'guardar'])
                            ->name('operacion.pedidos.clientes-mayoristas.minimos.producto.guardar');

                        Route::post('/eliminar', [ProductoMinimoController::class, 'eliminar'])
                            ->name('operacion.pedidos.clientes-mayoristas.minimos.producto.eliminar');

                        Route::post('/toggle-disponible/{id}', [ProductoMinimoController::class, 'toggleDisponible'])
                            ->name('operacion.pedidos.clientes-mayoristas.minimos.producto.toggle-disponible');

                        Route::get('/{id}', [ProductoMinimoController::class, 'show'])
                            ->name('operacion.pedidos.clientes-mayoristas.minimos.producto.show');
                    });
                });
                // ============================================================
                // DISTRIBUCIÓN (Logística) — 2 vistas por rol
                // ============================================================
                Route::prefix('distribucion')->group(function () {

                    // Redirección legacy
                    Route::get('/', function () {
                        return redirect()->route('operacion.pedidos-clientes.distribucion.despacho');
                    })->name('operacion.pedidos-clientes.distribucion.index');

                    // ✅ Vista REPARTO CIUDAD (encargado ciudad)
                    Route::get('/reparto-ciudad', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\DistribucionController::class, 'indexRepartoCiudad'])
                        ->name('operacion.pedidos-clientes.distribucion.reparto-ciudad');

                    // ✅ Vista REPARTO PROVINCIA (encargado provincia)
                    Route::get('/reparto-provincia', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\DistribucionController::class, 'indexRepartoProvincia'])
                        ->name('operacion.pedidos-clientes.distribucion.reparto-provincia');

                    // ✅ Vista DESPACHO (rol despacho) — tabs Distribución + Transportadora
                    Route::get('/despacho', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\DistribucionController::class, 'indexDespacho'])
                        ->name('operacion.pedidos-clientes.distribucion.despacho');

                    Route::post('/transportadoras', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\DistribucionController::class, 'guardarTransportadora'])
                        ->name('operacion.pedidos-clientes.distribucion.guardar-transportadora');

                    Route::get('/identificadores/buscar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\DistribucionController::class, 'buscarIdentificadores'])
                        ->name('operacion.pedidos-clientes.distribucion.buscar-identificadores');

                    Route::post('/{id}/cambiar-estado', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\DistribucionController::class, 'cambiarEstado'])
                        ->name('operacion.pedidos-clientes.distribucion.cambiar-estado');

                    Route::get('/{id}/historial', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\DistribucionController::class, 'getHistorial'])
                        ->name('operacion.pedidos-clientes.distribucion.historial');
                });
                // ============================================================
                // ENVÍOS (agrupados por cliente, con edición)
                // ============================================================
                Route::prefix('envios')->group(function () {
                    Route::get('/', [EnvioController::class, 'index'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.index');

                    Route::get('/listar', [EnvioController::class, 'getEnvios'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.listar');
                    Route::get('/sin-guias', [EnvioController::class, 'pedidosSinGuias'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.sin-guias');

                    Route::get('/sin-guias/listar', [EnvioController::class, 'getPedidosSinGuias'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.sin-guias.listar');

                    Route::post('/{idPedido}/agregar-guias', [EnvioController::class, 'agregarGuias'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.agregar-guias');
                    Route::post('/{id}/abrir', [EnvioController::class, 'abrir'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.abrir');

                    Route::post('/{id}/cerrar', [EnvioController::class, 'cerrar'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.cerrar');

                    Route::put('/{id}', [EnvioController::class, 'actualizar'])
                        ->name('operacion.pedidos.clientes-mayoristas.envios.actualizar');
                });
                // ============================================================
                // RECLAMOS (Calidad)
                // ============================================================
                Route::prefix('reclamos')->group(function () {
                    Route::post('/{id}/crear', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\ReclamoController::class, 'store'])
                        ->name('operacion.pedidos-clientes.reclamos.crear');
                });
                
                // ============================================================
                // CALIDAD (Revisión de Reclamos)
                // ============================================================
                Route::prefix('calidad')->group(function () {
                    
                    // Pantalla principal (Acordeón Operador -> Cliente -> Tickets)
                    Route::get('/', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\CalidadController::class, 'index'])
                        ->name('operacion.pedidos-clientes.calidad.index');

                    // Acciones sobre un reclamo (el {id} es el IdReclamo)
                    Route::post('/{id}/aprobar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\CalidadController::class, 'aprobar'])
                        ->name('operacion.pedidos-clientes.calidad.aprobar');

                    Route::post('/{id}/rechazar', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\CalidadController::class, 'rechazar'])
                        ->name('operacion.pedidos-clientes.calidad.rechazar');

                    Route::post('/{id}/recibir', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\CalidadController::class, 'recibirEnFabrica'])
                        ->name('operacion.pedidos-clientes.calidad.recibir');
                });
                // ============================================================
                // TESORERÍA (Devoluciones)
                // ============================================================
                Route::prefix('tesoreria')->group(function () {
                    Route::get('/', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\TesoreriaController::class, 'index'])
                        ->name('operacion.pedidos-clientes.tesoreria.index');
                    
                    Route::post('/{id}/devolver', [\App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas\TesoreriaController::class, 'devolver'])
                        ->name('operacion.pedidos-clientes.tesoreria.devolver');
                });
                
            });

            // ============================================================
            // REPORTES DE PEDIDOS
            // ============================================================
            Route::prefix('reportes')->group(function () {
                
                // INFORME SUPERVISOR
                Route::prefix('informe-supervisor')->group(function () {
                    Route::get('/', [InformePedidosSupervisorController::class, 'index'])
                        ->name('operacion.pedidos.reportes.informe-supervisor.index');
                    Route::get('/exportar', [InformePedidosSupervisorController::class, 'exportar'])
                        ->name('operacion.pedidos.reportes.informe-supervisor.exportar');
                    Route::get('/pdf', [InformePedidosSupervisorController::class, 'pdf'])
                        ->name('operacion.pedidos.reportes.informe-supervisor.pdf');
                });

                // INFORME GERENTE
                Route::prefix('informe-gerente')->group(function () {
                    Route::get('/', [InformePedidosGerenteController::class, 'index'])
                        ->name('operacion.pedidos.reportes.informe-gerente.index');
                    Route::get('/exportar', [InformePedidosGerenteController::class, 'exportar'])
                        ->name('operacion.pedidos.reportes.informe-gerente.exportar');
                    Route::get('/pdf', [InformePedidosGerenteController::class, 'pdf'])
                        ->name('operacion.pedidos.reportes.informe-gerente.pdf');
                });

                // INFORME PEDIDOS
                Route::prefix('informe-pedidos')->group(function () {
                    Route::get('/', [InformePedidosController::class, 'index'])
                        ->name('operacion.pedidos.reportes.informe-pedidos.index');
                    Route::post('/exportar-pdf', [InformePedidosController::class, 'exportarPdf'])
                        ->name('operacion.pedidos.reportes.informe-pedidos.exportar-pdf');
                    Route::post('/exportar-excel', [InformePedidosController::class, 'exportarExcel'])
                        ->name('operacion.pedidos.reportes.informe-pedidos.exportar-excel');
                });

                // INFORME PEDIDOS - SUCURSAL MAYORISTA
                Route::prefix('informe-sucursal-mayorista')->group(function () {
                    Route::get('/', [InformePedidosSucursalMayoristaController::class, 'index'])
                        ->name('operacion.pedidos.reportes.informe-sucursal-mayorista.index');
                    Route::get('/exportar-excel', [InformePedidosSucursalMayoristaController::class, 'exportarExcel'])
                        ->name('operacion.pedidos.reportes.informe-sucursal-mayorista.exportar-excel');
                });

                // ============================================================
                // ✅ NUEVO: INFORME CLIENTES MAYORISTAS
                // ============================================================
                Route::prefix('informe-clientes-mayoristas')->group(function () {
                    // Vista del informe
                    Route::get('/', [InformePedidosClientesMayoristasController::class, 'index'])
                        ->name('operacion.pedidos.reportes.informe-clientes-mayoristas.index');
                    
                    // ✅ NUEVO: Búsqueda de operadores para autocomplete
                    Route::get('/buscar-operadores', [InformePedidosClientesMayoristasController::class, 'buscarOperadores'])
                        ->name('operacion.pedidos.reportes.informe-clientes-mayoristas.buscar-operadores');
                    
                    // PDF - SOLO RESUMEN (Matriz)
                    Route::post('/exportar-pdf-resumen', [InformePedidosClientesMayoristasController::class, 'exportarPdfResumen'])
                        ->name('operacion.pedidos.reportes.informe-clientes-mayoristas.exportar-pdf-resumen');
                    
                    // PDF - SOLO DETALLE
                    Route::post('/exportar-pdf-detalle', [InformePedidosClientesMayoristasController::class, 'exportarPdfDetalle'])
                        ->name('operacion.pedidos.reportes.informe-clientes-mayoristas.exportar-pdf-detalle');
                    // ✅ NUEVO: PDF - RESUMEN DE PRODUCTOS POR OPERADOR
                    Route::post('/exportar-pdf-resumen-productos', [InformePedidosClientesMayoristasController::class, 'exportarPdfResumenProductos'])
                        ->name('operacion.pedidos.reportes.informe-clientes-mayoristas.exportar-pdf-resumen-productos');
                });
                    // ✅ EXPORTAR GRUPOS CLIENTES A EXCEL
                    Route::get('/grupos-clientes/exportar-excel', [GrupoClienteReporteController::class, 'exportarExcel'])
                        ->name('operacion.pedidos.reportes.grupos-clientes.exportar-excel');
            
            });
            

        });

        // ============================================================
        // REPORTES DE OPERACIÓN (Arqueos, Inventarios, etc.)
        // ============================================================
        Route::prefix('reportes')->group(function () {
            
            // Arqueo Caja Bolivianos - Automático
            Route::prefix('arqueo-caja-bolivianos-automatico')->group(function () {
                Route::get('/', [ArqueoCajaBolivianosAutomaticoController::class, 'index'])
                    ->name('gestion.reportes.operacion.arqueo-caja-bolivianos-automatico');
                Route::get('/pdf', [ArqueoCajaBolivianosAutomaticoController::class, 'generarPdf'])
                    ->name('gestion.reportes.operacion.arqueo-caja-bolivianos-automatico.pdf');
            });

            // Arqueo Caja Chica - Automático
            Route::prefix('arqueo-caja-chica-automatico')->group(function () {
                Route::get('/', [ArqueoCajaChicaAutomaticoController::class, 'index'])
                    ->name('gestion.reportes.operacion.arqueo-caja-chica-automatico');
                Route::get('/pdf', [ArqueoCajaChicaAutomaticoController::class, 'generarPdf'])
                    ->name('gestion.reportes.operacion.arqueo-caja-chica-automatico.pdf');
            });

            // Inventario Relación Venta
            Route::prefix('inventario-relacion-venta')->group(function () {
                Route::get('/', [InventarioRelacionVentaController::class, 'index'])
                    ->name('operacion.reportes.inventario-relacion-venta');
            });

            // Inventario por Tipo de Operación (Sucursal Logueada)
            Route::prefix('inventario-tipo-operacion')->group(function () {
                Route::get('/', [InventarioTipoOperacionController::class, 'index'])
                    ->name('operacion.reportes.inventario-tipo-operacion');
                Route::get('/exportar', [InventarioTipoOperacionController::class, 'exportar'])
                    ->name('operacion.reportes.inventario-tipo-operacion.exportar');
            });

            // Inventario por Tipo de Operación (escogiendo Sucursal)
            Route::prefix('/inventario-tipo-operacion-sucursal')->group(function () {
                Route::get('/', [InventarioTipoOperacionSucursalController::class, 'index'])
                    ->name('operacion.reportes.inventario-tipo-operacion-sucursal');
                Route::get('/exportar', [InventarioTipoOperacionSucursalController::class, 'exportar'])
                    ->name('operacion.reportes.inventario-tipo-operacion-sucursal.exportar');
            });

        });

    });

    // ============================================================
    // 6. PREFIJO: BANCO - CREDENCIALES QR
    // ============================================================
    Route::prefix('banco-credenciales')->group(function () {
        Route::get('/', [BancoCredencialController::class, 'index'])->name('banco-credenciales.index');
        Route::post('/', [BancoCredencialController::class, 'store'])->name('banco-credenciales.store');
        Route::put('/{id}', [BancoCredencialController::class, 'update'])->name('banco-credenciales.update');
        Route::delete('/{id}', [BancoCredencialController::class, 'destroy'])->name('banco-credenciales.destroy');
        Route::post('/{id}/toggle-activo', [BancoCredencialController::class, 'toggleActivo'])->name('banco-credenciales.toggle-activo');
        Route::post('/{id}/probar-conexion', [BancoCredencialController::class, 'probarConexion'])->name('banco-credenciales.probar-conexion');
        
        // ✅ NUEVA RUTA: Regenerar webhook
        Route::post('/{id}/regenerar-webhook', [BancoCredencialController::class, 'regenerarWebhook'])
            ->name('banco-credenciales.regenerar-webhook');
    });
    // ============================================================
    // 7. PREFIJO: HISTORIAL DE PAGOS QR
    // ============================================================
    Route::prefix('historial-pagos-qr')->group(function () {
        // ✅ Rutas específicas PRIMERO (para evitar conflictos)
        Route::get('/banco', [HistorialPagosQRController::class, 'consultarBanco'])
            ->name('historial-pagos-qr.banco');
        
        Route::post('/conciliar', [HistorialPagosQRController::class, 'conciliar'])
            ->name('historial-pagos-qr.conciliar');
        
        // ✅ Ruta raíz AL FINAL
        Route::get('/', [HistorialPagosQRController::class, 'index'])
            ->name('historial-pagos-qr.index');
    });
    // ============================================================
    // 11. UTILIDADES
    // ============================================================
    // Verificar sesión
    Route::get('/check-session', function () {
        return response()->json([
            'has_session' => session()->has('operador_id') && session('operador_id') > 0
        ]);
    });

    // API para movimientos de inventario
    Route::get('/inventario/reporte-movimientos', [ReporteInventarioController::class, 'getMovimientos']);
    Route::get('/debug-session', function () {
        return response()->json([
            'cliente_id' => session('cliente_id'),
            'cliente_sucursal_id' => session('cliente_sucursal_id'),
            'operador_id' => session('operador_id'),
            'session_id' => session()->getId(),
        ]);
    });
}); // Fin de rutas protegidas