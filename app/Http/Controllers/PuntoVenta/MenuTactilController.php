<?php

namespace App\Http\Controllers\PuntoVenta;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Inventario\CategoriaProducto;
use App\Models\Gestion\Inventario\ProductoVenta;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class MenuTactilController extends Controller
{
    public function index()
    {
        $ventaId = session('venta_tactil_id');
        $modoMesa = session('venta_tactil_modo') === 'mesa';

        if (!$ventaId) {
            if ($modoMesa) {
                session()->forget('venta_tactil_modo');
                session()->forget('venta_tactil_mesa_id');
                return redirect()->route('mesas.index')
                    ->with('info', 'Selecciona una mesa para iniciar una venta');
            }
            return redirect()->route('venta-tactil.nueva')
                ->with('warning', 'Debes iniciar una venta primero');
        }

        $venta = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas')
            ->where('IdVentas', $ventaId)
            ->where('ActivoInactivo', 0)
            ->first();

        if (!$venta) {
            session()->forget('venta_tactil_id');
            if ($modoMesa) {
                session()->forget('venta_tactil_modo');
                session()->forget('venta_tactil_mesa_id');
                return redirect()->route('mesas.index')
                    ->with('info', 'Selecciona una mesa para iniciar una venta');
            }
            return redirect()->route('venta-tactil.nueva')
                ->with('warning', 'La venta anterior fue finalizada. Inicia una nueva.');
        }

        $comisionistaNombre = null;
        $comisionistaId = session('venta_tactil_comisionista_id');
        if ($comisionistaId) {
            $comisionista = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_comisionitas as c')
                ->join('todos_identificador as i', 'c.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('c.IdComisionista', $comisionistaId)
                ->first();
            $comisionistaNombre = $comisionista ? $comisionista->Nombre : null;
        }

        $categorias = CategoriaProducto::porContexto()
            ->whereNull('id_padre')
            ->where('activo', 1)
            ->with('imagenPrincipal')
            ->orderBy('orden')
            ->get()
            ->map(function($categoria) {
                if ($categoria->imagenPrincipal) {
                    $img = $categoria->imagenPrincipal;
                    $categoria->imagen_url = $img->url_medium;
                    $categoria->imagen_srcset = implode(', ', [
                        $img->url_thumbnail . ' 150w',
                        $img->url_medium . ' 600w',
                        $img->url_original . ' 1200w'
                    ]);
                    $categoria->imagen_sizes = '(max-width: 480px) 150px, (max-width: 768px) 300px, 400px';
                } else {
                    $categoria->imagen_url = null;
                    $categoria->imagen_srcset = null;
                    $categoria->imagen_sizes = null;
                }
                return $categoria;
            });

        return Inertia::render('PuntoVenta/MenuTactil/Index', [
            'categorias' => $categorias,
            'ruta' => [],
            'titulo' => 'Menú Principal',
            'comisionista' => $comisionistaNombre,
            'modoMesa' => $modoMesa,
            'mesaId' => session('venta_tactil_mesa_id'),
            'ventaId' => $ventaId,                        // 🔥 NUEVO
        ]);
    }

    public function verCategoria($id)
    {
        $categoria = CategoriaProducto::porContexto()
            ->with('padre')
            ->findOrFail($id);

        $subcategorias = CategoriaProducto::porContexto()
            ->where('id_padre', $id)
            ->where('activo', 1)
            ->with('imagenPrincipal')
            ->orderBy('orden')
            ->get()
            ->map(function($subcategoria) {
                if ($subcategoria->imagenPrincipal) {
                    $img = $subcategoria->imagenPrincipal;
                    $subcategoria->imagen_url = $img->url_medium;
                    $subcategoria->imagen_srcset = implode(', ', [
                        $img->url_thumbnail . ' 150w',
                        $img->url_medium . ' 600w',
                        $img->url_original . ' 1200w'
                    ]);
                    $subcategoria->imagen_sizes = '(max-width: 480px) 150px, (max-width: 768px) 300px, 400px';
                } else {
                    $subcategoria->imagen_url = null;
                    $subcategoria->imagen_srcset = null;
                    $subcategoria->imagen_sizes = null;
                }
                return $subcategoria;
            });

        if ($subcategorias->isNotEmpty()) {
            return Inertia::render('PuntoVenta/MenuTactil/Index', [
                'categorias' => $subcategorias,
                'ruta' => $this->obtenerRuta($categoria),
                'titulo' => $categoria->nombre,
                'comisionista' => $this->getComisionistaNombre()
            ]);
        }

        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $identificadorComisionista = session('venta_tactil_comisionista_identificador');

        $productosQuery = ProductoVenta::porContexto()
            ->where('ActivoInactivo', 0)
            ->whereHas('categorias', function($q) use ($id) {
                $q->where('inventario_producto_categoria.id_categoria', $id);
            })
            ->orderBy('Detalle')
            ->get(['IdDetalleProducto as id', 'Detalle as nombre', 'PrecioVenta']);

        // 🔥 NUEVO: composición + stock horneado de todos los productos de la categoría
        $productosIds = $productosQuery->pluck('id')->all();

        $composiciones = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_relacion_ventainventario_detalle')
            ->whereIn('IdDetalleProducto', $productosIds)
            ->get(['IdDetalleProducto', 'IdProducto', 'Porcion'])
            ->groupBy('IdDetalleProducto');

        $idsDetalle = $composiciones->flatten()->pluck('IdProducto')->unique()->values()->all();

        $stocksHorneados = [];
        if (!empty($idsDetalle)) {
            $stocksHorneados = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_producto_horneado_stock')
                ->where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->whereIn('IdProductoVendible', $idsDetalle)
                ->pluck('CantidadDisponible', 'IdProductoVendible')
                ->toArray();
        }

        $productos = [];
        foreach ($productosQuery as $producto) {
            $imagen = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_producto_imagen')
                ->where('IdProducto', $producto->id)
                ->where('ActivoInactivo', 1)
                ->where('EsPrincipal', 1)
                ->first();

            if (!$imagen) {
                $imagen = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_producto_imagen')
                    ->where('IdProducto', $producto->id)
                    ->where('ActivoInactivo', 1)
                    ->first();
            }

            $imagenUrl = null;
            $imagenSrcset = null;
            $imagenSizes = null;

            if ($imagen) {
                $imagenUrl = asset($imagen->RutaMedium);
                $imagenSrcset = implode(', ', [
                    asset($imagen->RutaThumbnail) . ' 150w',
                    asset($imagen->RutaMedium) . ' 600w',
                    asset($imagen->RutaOriginal) . ' 1200w'
                ]);
                $imagenSizes = '(max-width: 480px) 150px, (max-width: 768px) 300px, 400px';
            }

            $precioReal = $producto->PrecioVenta;
            $tipoPrecio = 'default';

            if ($identificadorComisionista) {
                $precioMayorista = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_relacion_ventainventario_preciomayorista')
                    ->where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->where('IdIdentificador', $identificadorComisionista)
                    ->where('IdProducto', $producto->id)
                    ->value('Precio');
                
                if ($precioMayorista) {
                    $precioReal = (float) $precioMayorista;
                    $tipoPrecio = 'mayorista';
                }
            }

            if ($tipoPrecio === 'default') {
                $precioSucursal = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_relacion_ventainventario_preciosucursal')
                    ->where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->where('IdProducto', $producto->id)
                    ->where('PrecioDiferenciadoA', 'Sucursal')
                    ->value('Precio');
                
                if ($precioSucursal) {
                    $precioReal = (float) $precioSucursal;
                    $tipoPrecio = 'sucursal';
                }
            }

            $diaSemana = date('N');
            $disponibleHoy = true;
            $diasDisponibles = 'Todos los días';

            try {
                $configuracion = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_relacion_ventainventario_disponibilidad_dias')
                    ->where('IdProducto', $producto->id)
                    ->where('IdSucursal', $sucursalId)
                    ->where('Activo', 1)
                    ->get();

                if ($configuracion->isNotEmpty()) {
                    $disponibleHoy = $configuracion->contains('DiaSemana', $diaSemana);
                    
                    if (!$disponibleHoy) {
                        $diasMap = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
                        $diasDisponibles = $configuracion->pluck('DiaSemana')
                            ->sort()
                            ->map(function($dia) use ($diasMap) {
                                return $diasMap[$dia] ?? $dia;
                            })
                            ->implode(', ');
                    }
                }
            } catch (\Exception $e) {
                $disponibleHoy = true;
                $diasDisponibles = 'Todos los días';
            }

            $tieneOpciones = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_combo_opcion')
                ->where('id_producto_combo', $producto->id)
                ->where('activo', 1)
                ->exists();
            
            $tieneComposicion = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_detalle')
                ->where('IdDetalleProducto', $producto->id)
                ->exists();

            $tipoProducto = 'normal';
            if ($tieneComposicion && $tieneOpciones) {
                $tipoProducto = 'combo';
            } elseif ($tieneComposicion && !$tieneOpciones) {
                $tipoProducto = 'pack';
            } elseif (!$tieneComposicion && $tieneOpciones) {
                $tipoProducto = 'con_opciones';
            }

            // 🔥 Calcular horneados disponibles
            // REGLA: si NINGÚN componente tiene fila en inventario_producto_horneado_stock,
            // el producto NO se maneja con horneados → null (no bloquea, no muestra badge).
            $horneadosDisponibles = null;
            if ($tieneComposicion && $composiciones->has($producto->id)) {
                $componentes = $composiciones->get($producto->id);
                $minimo = null;
                $hayAlgunStockRegistrado = false;

                foreach ($componentes as $comp) {
                    $porcion = (float) $comp->Porcion;
                    if ($porcion <= 0) continue;

                    if (array_key_exists($comp->IdProducto, $stocksHorneados)) {
                        $hayAlgunStockRegistrado = true;
                    }

                    $stock = (float) ($stocksHorneados[$comp->IdProducto] ?? 0);
                    $posibles = floor($stock / $porcion);

                    if ($minimo === null || $posibles < $minimo) {
                        $minimo = $posibles;
                    }
                }

                if ($hayAlgunStockRegistrado && $minimo !== null) {
                    $horneadosDisponibles = (int) $minimo;
                }
            }

            $productos[] = [
                'id' => $producto->id,
                'nombre' => $producto->nombre,
                'precio_real' => $precioReal,
                'precio_normal' => (float) $producto->PrecioVenta,
                'tipo_precio' => $tipoPrecio,
                'imagen_url' => $imagenUrl,
                'imagen_srcset' => $imagenSrcset,
                'imagen_sizes' => $imagenSizes,
                'disponible_hoy' => $disponibleHoy,
                'dias_disponibles' => $diasDisponibles,
                'tiene_opciones' => $tieneOpciones,
                'tiene_composicion' => $tieneComposicion,
                'tipo_producto' => $tipoProducto,
                'horneados_disponibles' => $horneadosDisponibles, // 🔥 NUEVO
            ];
        }

        return Inertia::render('PuntoVenta/MenuTactil/Productos', [
            'categoria' => $categoria,
            'productos' => $productos,
            'ruta' => $this->obtenerRuta($categoria),
            'comisionista' => $this->getComisionistaNombre()
        ]);
    }
    private function getComisionistaNombre()
    {
        $comisionistaId = session('venta_tactil_comisionista_id');
        if ($comisionistaId) {
            $comisionista = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_comisionitas as c')
                ->join('todos_identificador as i', 'c.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('c.IdComisionista', $comisionistaId)
                ->first();
            return $comisionista ? $comisionista->Nombre : null;
        }
        return null;
    }

    private function obtenerRuta($categoria)
    {
        $ruta = [];
        $actual = $categoria;
        
        while ($actual) {
            array_unshift($ruta, [
                'id' => $actual->id_categoria,
                'nombre' => $actual->nombre
            ]);
            $actual = $actual->padre;
        }
        
        return $ruta;
    }

    /**
     * Obtener precio de un producto según comisionista y sucursal
     */
    public function getPrecioProducto($idProducto)
    {
        try {
            $clienteId = session('cliente_id');
            $sucursalId = session('cliente_sucursal_id');
            $identificadorComisionista = session('venta_tactil_comisionista_identificador');
            
            $precioMayorista = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_preciomayorista')
                ->where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->where('IdIdentificador', $identificadorComisionista)
                ->where('IdProducto', $idProducto)
                ->value('Precio');
            
            if ($precioMayorista) {
                return response()->json([
                    'precio' => (float) $precioMayorista,
                    'tipo' => 'mayorista'
                ]);
            }
            
            $precioSucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_preciosucursal')
                ->where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->where('IdProducto', $idProducto)
                ->where('PrecioDiferenciadoA', 'Sucursal')
                ->value('Precio');
            
            if ($precioSucursal) {
                return response()->json([
                    'precio' => (float) $precioSucursal,
                    'tipo' => 'sucursal'
                ]);
            }
            
            $producto = ProductoVenta::find($idProducto);
            $precioDefault = $producto ? (float) $producto->PrecioVenta : 0;
            
            return response()->json([
                'precio' => $precioDefault,
                'tipo' => 'default'
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error obteniendo precio: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Agregar producto al carrito
     */
    public function agregarAlCarrito(Request $request)
    {
        try {
            $request->validate([
                'id_producto' => 'required|integer',
                'unidades' => 'required|integer|min:1',
                'precio' => 'required|numeric|min:0'
            ]);

            $ventaId = session('venta_tactil_id');
            
            if (!$ventaId) {
                return response()->json([
                    'success' => false,
                    'message' => 'No hay una venta activa. Inicia una nueva venta primero.'
                ], 400);
            }

            $venta = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdVentas', $ventaId)
                ->where('ActivoInactivo', 0)
                ->first();

            if (!$venta) {
                return response()->json([
                    'success' => false,
                    'message' => 'La venta no existe o ya fue finalizada'
                ], 400);
            }

            $total = $request->precio * $request->unidades;

            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_detalle')
                ->insert([
                    'idventas' => $ventaId,
                    'IdVentaGrupo' => 0,
                    'idrelacionventainventario' => $request->id_producto,
                    'unidades' => $request->unidades,
                    'preciounidades' => $request->precio,
                    'totalbolivianos' => $total,
                    'PorcentajeDescuento' => 0,
                    'Descuento' => 0,
                    'TotalBolivianosFacturado' => 0,
                    'entregado' => 0,
                ]);

            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdVentas', $ventaId)
                ->increment('ImporteVenta', $total);

            return response()->json([
                'success' => true,
                'message' => 'Producto agregado correctamente'
            ]);

        } catch (\Exception $e) {
            \Log::error('Error agregando producto al carrito: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al agregar: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Versión simplificada de getDetallesCombo
     */
    public function getDetallesCombo($idProducto)
    {
        try {
            $clienteId = session('cliente_id');
            
            // Obtener la composición del producto (si tiene)
            $detalles = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_detalle')
                ->where('IdDetalleProducto', $idProducto)
                ->get();
            
            $composicion = [];
            foreach ($detalles as $detalle) {
                $producto = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_productodetalle')
                    ->where('IdProducto', $detalle->IdProducto)
                    ->where('IdCliente', $clienteId)
                    ->first();
                
                $composicion[] = [
                    'id_producto' => $detalle->IdProducto,
                    'nombre' => $producto->Descripcion ?? 'Producto',
                    'codigo' => $producto->Codigo ?? '',
                    'porcion' => (float) $detalle->Porcion,
                ];
            }
            
            // 🔥 OBTENER LAS OPCIONES (UNIVERSAL)
            $opciones = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_combo_opcion')
                ->where('id_producto_combo', $idProducto)
                ->where('activo', 1)
                ->orderBy('orden')
                ->get();
            
            $opcionesFormateadas = [];
            foreach ($opciones as $opcion) {
                $original = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_productodetalle')
                    ->where('IdProducto', $opcion->id_producto_original)
                    ->where('IdCliente', $clienteId)
                    ->first();
                
                $sustituto = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_productodetalle')
                    ->where('IdProducto', $opcion->id_producto_sustituto)
                    ->where('IdCliente', $clienteId)
                    ->first();
                
                $opcionesFormateadas[] = [
                    'id_combo_opcion' => $opcion->id_combo_opcion,
                    'id_producto_original' => $opcion->id_producto_original,
                    'nombre_original' => $original->Descripcion ?? 'Producto',
                    'id_producto_sustituto' => $opcion->id_producto_sustituto,
                    'nombre_sustituto' => $sustituto->Descripcion ?? 'Producto',
                    'codigo_sustituto' => $sustituto->Codigo ?? '',
                    'orden' => $opcion->orden,
                    'cantidad_maxima' => (int) ($opcion->cantidad ?? 1),
                ];
            }

            // 🔥 DETERMINAR TIPO DE PRODUCTO (UNIVERSAL)
            $tieneOpciones = !empty($opcionesFormateadas);
            $tieneComposicion = !empty($composicion);
            
            $tipoProducto = 'normal';
            if ($tieneComposicion && $tieneOpciones) {
                $tipoProducto = 'combo';
            } elseif ($tieneComposicion && !$tieneOpciones) {
                $tipoProducto = 'pack';
            } elseif (!$tieneComposicion && $tieneOpciones) {
                $tipoProducto = 'con_opciones';
            }

            // 🔥 OBTENER NOMBRE DEL PRODUCTO
            $nombreProducto = 'Producto #' . $idProducto;
            try {
                $productoRel = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_relacion_ventainventario as r')
                    ->join('inventario_productodetalle as p', 'r.IdProducto', '=', 'p.IdProducto')
                    ->where('r.IdDetalleProducto', $idProducto)
                    ->first();
                
                if ($productoRel) {
                    $nombreProducto = $productoRel->Descripcion ?? 'Producto #' . $idProducto;
                }
            } catch (\Exception $e) {
                // Si falla, usar el ID
            }

            // 🔥 RETORNAR CON CLAVE "producto" (UNIVERSAL)
            return response()->json([
                'success' => true,
                'producto' => [
                    'id' => $idProducto,
                    'nombre' => $nombreProducto,
                    'tipo' => $tipoProducto,
                    'precio_real' => 0,
                    'composicion' => $composicion,
                    'opciones' => $opcionesFormateadas,
                    'tiene_opciones' => $tieneOpciones,
                    'tiene_composicion' => $tieneComposicion,
                ]
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error en getDetallesCombo: ' . $e->getMessage());
            
            // 🔥 SI FALLA, DEVOLVER UN RESPONSE VÁLIDO
            return response()->json([
                'success' => true,
                'producto' => [
                    'id' => $idProducto,
                    'nombre' => 'Producto #' . $idProducto,
                    'tipo' => 'normal',
                    'precio_real' => 0,
                    'composicion' => [],
                    'opciones' => [],
                    'tiene_opciones' => false,
                    'tiene_composicion' => false,
                ]
            ]);
        }
    }

    /* Verificar si un producto está disponible para la venta HOY
     */
    public function verificarDisponibilidad($idProducto)
    {
        try {
            $sucursalId = session('cliente_sucursal_id');
            $diaSemana = date('N');
            
            // Obtener el nombre del producto
            $producto = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario as r')
                ->join('inventario_productodetalle as p', 'r.IdProducto', '=', 'p.IdProducto')
                ->where('r.IdDetalleProducto', $idProducto)
                ->first();
            
            $nombreProducto = $producto->Descripcion ?? 'Producto';
            
            // Buscar configuración
            $configuracion = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_disponibilidad_dias')
                ->where('IdProducto', $idProducto)
                ->where('IdSucursal', $sucursalId)
                ->where('Activo', 1)
                ->get();
            
            // Si no tiene configuración -> DISPONIBLE SIEMPRE
            if ($configuracion->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'disponible' => true,
                    'mensaje' => 'Producto disponible (sin restricciones)',
                    'nombre' => $nombreProducto,
                    'dias_disponibles' => 'Todos los días'
                ]);
            }
            
            // Verificar si el día actual está en la configuración
            $disponibleHoy = $configuracion->contains('DiaSemana', $diaSemana);
            
            if ($disponibleHoy) {
                return response()->json([
                    'success' => true,
                    'disponible' => true,
                    'mensaje' => 'Producto disponible hoy',
                    'nombre' => $nombreProducto,
                    'dias_disponibles' => 'Todos los días'
                ]);
            }
            
            // No disponible - obtener los días disponibles
            $diasMap = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
            $diasDisponibles = $configuracion->pluck('DiaSemana')
                ->sort()
                ->map(function($dia) use ($diasMap) {
                    return $diasMap[$dia] ?? $dia;
                })
                ->implode(', ');
            
            return response()->json([
                'success' => true,
                'disponible' => false,
                'mensaje' => "Este producto solo está disponible los días: {$diasDisponibles}",
                'dias_disponibles' => $diasDisponibles,
                'nombre' => $nombreProducto
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error verificando disponibilidad: ' . $e->getMessage());
            return response()->json([
                'success' => true,
                'disponible' => true,
                'mensaje' => 'Producto disponible',
                'nombre' => 'Producto',
                'dias_disponibles' => 'Todos los días'
            ]);
        }
    }
}