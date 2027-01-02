<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\HoraLimite;
use App\Models\Operacion\Pedidos\ClientesMayoristas\Contenedor;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteDetalle;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteSubCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\OperadorPedidoCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\GrupoCliente;
use App\Models\Operacion\Pedidos\ClientesMayoristas\GrupoClienteProducto;
use App\Models\Operacion\Pedidos\ClientesMayoristas\GrupoAnalisisMinimo;
use App\Models\Operacion\Pedidos\ClientesMayoristas\ProductoMinimo;
use App\Models\Operacion\Pedidos\ClientesMayoristas\GrupoClienteMinimo;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClientePago;
use App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraOperador;
use App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraMovimiento;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteEnvioGratis;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteCobroEnvio;
use App\Models\Gestion\Banco\BancoCredencial;
use App\Services\Gestion\Banco\BancoFactory;
use App\Models\Gestion\Inventario\ProductoDetalle;
use App\Models\Gestion\Todos\Cliente;
use App\Models\Gestion\Todos\ClienteSucursal;
use App\Models\Gestion\Todos\Identificador;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class PedidoClienteController extends Controller
{
    protected $numeroPedidoService;

    public function __construct(\App\Services\Pedidos\NumeroPedidoService $numeroPedidoService)
    {
        $this->numeroPedidoService = $numeroPedidoService;
    }
    // ============================================================
    // HELPERS PRIVADOS
    // ============================================================

    private function getIdIdentificadorOperador()
    {
        $operadorId = session('operador_id');
        $cacheKey = 'operador_identificador_' . $operadorId;

        if (cache()->has($cacheKey)) {
            return cache()->get($cacheKey);
        }

        $operador = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador')
            ->where('IdOperador', $operadorId)
            ->first(['IdIdentificador']);

        $idIdentificador = $operador && $operador->IdIdentificador !== null
            ? (int) $operador->IdIdentificador
            : null;

        cache()->put($cacheKey, $idIdentificador, 3600);

        return $idIdentificador;
    }

    private function getNombreOperador()
    {
        $operadorId = session('operador_id');
        $cacheKey = 'operador_nombre_' . $operadorId;

        if (cache()->has($cacheKey)) {
            return cache()->get($cacheKey);
        }

        $operador = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador')
            ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
            ->where('todos_operador.IdOperador', $operadorId)
            ->first(['todos_identificador.Nombre']);

        $nombre = $operador ? $operador->Nombre : 'Sin nombre';
        cache()->put($cacheKey, $nombre, 3600);

        return $nombre;
    }

    //envio para wpp
    private function resolverCodigoNotificacionPedido($pedido): ?string
    {
        $clienteId  = $pedido->IdCliente;
        $sucursalId = $pedido->IdSucursal;

        $asignacion = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('operacion_pedidos_operadores_clientes as opc')
            ->join('todos_operador_sucursaldb as osdb', 'osdb.IdSucursalDB', '=', 'opc.IdSucursalDB')
            ->where('opc.IdOperador', $pedido->IdOperador)
            ->where('opc.IdCliente', $clienteId)
            ->where('osdb.IdSucursal', $sucursalId)
            ->first(['opc.Ciudad', 'opc.Provincia']);

        if (!$asignacion) return null;

        if ((int) $asignacion->Ciudad === 1) return 'PEDIDO_CIUDAD';
        if ((int) $asignacion->Provincia === 1) return 'PEDIDO_PROVINCIA';

        return null;
    }

    private function dispararNotificacionPedido($pedido): void
    {
        try {
            $codigo = $this->resolverCodigoNotificacionPedido($pedido);

            if (!$codigo) return;

            $nombreOperador = $this->getNombreOperador();
            $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente_sucursal')
                ->where('IdClienteSucursal', $pedido->IdSucursal)
                ->first(['Nombre']);

            $sucursalNombre = $sucursal->Nombre ?? '';

            app(\App\Services\Gestion\Menu\Notificaciones\NotificacionPersonalizadaService::class)->crearPorEvento(
                codigoEvento: $codigo,
                clienteId: (int) $pedido->IdCliente,
                sucursalId: (int) $pedido->IdSucursal,
                payload: [
                    'Titulo' => "Pedido #{$pedido->NumeroPedido}",
                    'Mensaje' => "Pedido de {$nombreOperador}",
                    'Url' => "/operacion/pedidos/clientes-mayoristas/distribucion/reparto?pedido={$pedido->IdPedidoCliente}",
                    'EntidadTipo' => 'PedidoCliente',
                    'EntidadId' => $pedido->IdPedidoCliente,
                    'pedido' => $pedido->NumeroPedido,
                    'operador' => $nombreOperador,
                    'sucursal' => $sucursalNombre,
                    'url' => url("/operacion/pedidos/clientes-mayoristas/distribucion/reparto?pedido={$pedido->IdPedidoCliente}"),
                ]
            );
        } catch (\Exception $e) {
            Log::error('Error disparando notificación personalizada: ' . $e->getMessage(), [
                'IdPedidoCliente' => $pedido->IdPedidoCliente ?? null,
            ]);
        }
    }


    private function getGrupoDelOperador()
    {
        $idIdentificador = $this->getIdIdentificadorOperador();
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$idIdentificador) return null;

        $cacheKey = "grupo_operador_{$idIdentificador}_{$clienteId}_{$sucursalId}";

        return cache()->remember($cacheKey, 1800, function () use ($idIdentificador, $clienteId, $sucursalId) {
            return GrupoCliente::obtenerGrupoDeIdentificador($idIdentificador, $clienteId, $sucursalId);
        });
    }

    private function getBilleteraActivaDelOperador(): ?BilleteraOperador
    {
        $operadorId = session('operador_id');
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$operadorId || !$clienteId || !$sucursalId) return null;

        return BilleteraOperador::where('IdOperador', $operadorId)
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('ActivoInactivo', 0)
            ->first();
    }

    private function operadorTieneBilleteraActiva(): bool
    {
        return $this->getBilleteraActivaDelOperador() !== null;
    }

    private function invalidarCacheProgreso($idPedido, $clienteId = null, $sucursalId = null)
    {
        $clienteId = $clienteId ?? session('cliente_id');
        $sucursalId = $sucursalId ?? session('cliente_sucursal_id');
        cache()->forget("progreso_pedido_{$idPedido}_{$clienteId}_{$sucursalId}");
    }

    private function invalidarCacheProductosSinMinimo($idPedido, $clienteId = null, $sucursalId = null)
    {
        $clienteId = $clienteId ?? session('cliente_id');
        $sucursalId = $sucursalId ?? session('cliente_sucursal_id');
        cache()->forget("productos_sin_minimo_{$idPedido}_{$clienteId}_{$sucursalId}");
    }

    private function invalidarCacheBilletera(int $operadorId): void
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        Cache::forget("billetera_operador_{$operadorId}_{$clienteId}_{$sucursalId}");
    }

    private function validarProductosDelPedidoTienenMinimo($pedido)
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $idsProductosEnPedido = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)
            ->pluck('IdProducto')
            ->unique()
            ->toArray();

        if (empty($idsProductosEnPedido)) {
            return [];
        }

        $mapaProductos = ProductoMinimo::obtenerMapa($clienteId, $sucursalId);
        $idsSinMinimo = array_diff($idsProductosEnPedido, array_keys($mapaProductos));

        if (empty($idsSinMinimo)) {
            return [];
        }

        $productosSinMinimo = ProductoDetalle::whereIn('IdProducto', $idsSinMinimo)
            ->get(['IdProducto', 'Codigo', 'Descripcion']);

        return $productosSinMinimo->map(function ($p) {
            return [
                'IdProducto' => $p->IdProducto,
                'Codigo' => $p->Codigo,
                'Descripcion' => $p->Descripcion,
            ];
        })->toArray();
    }

    private function calcularProgresoGrupos($pedidoBorrador, $idGrupoCliente = null)
    {
        if (!$pedidoBorrador || !$idGrupoCliente) {
            return [];
        }

        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $detalles = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('pedidos_clientes_detalle as d')
            ->join('inventario_productodetalle as p', 'd.IdProducto', '=', 'p.IdProducto')
            ->where('d.IdPedidoCliente', $pedidoBorrador->IdPedidoCliente)
            ->select('d.IdProducto', 'd.Cantidad', 'p.IdGrupoAnalisis')
            ->get();

        $progreso = [];

        // 1. MÍNIMOS POR GRUPO DE ANÁLISIS
        $mapaGrupos = GrupoClienteMinimo::obtenerMapaPorGrupoCliente($idGrupoCliente, $clienteId, $sucursalId);

        if (!empty($mapaGrupos)) {
            $acumuladoPorGrupo = [];
            foreach ($detalles as $d) {
                $idG = $d->IdGrupoAnalisis;
                $acumuladoPorGrupo[$idG] = ($acumuladoPorGrupo[$idG] ?? 0) + (float) $d->Cantidad;
            }

            $idsGrupos = array_keys($mapaGrupos);
            $nombresGrupos = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_productogrupoanalisis')
                ->whereIn('IdGrupoAnalisis', $idsGrupos)
                ->pluck('Grupo', 'IdGrupoAnalisis');

            foreach ($mapaGrupos as $idGrupo => $minimo) {
                if (!isset($acumuladoPorGrupo[$idGrupo])) {
                    continue;
                }

                $pedida = $acumuladoPorGrupo[$idGrupo];
                $min = (float) $minimo;

                $progreso[] = [
                    'Tipo' => 'grupo',
                    'IdGrupoAnalisis' => $idGrupo,
                    'NombreGrupo' => $nombresGrupos[$idGrupo] ?? 'Sin grupo',
                    'CantidadPedida' => $pedida,
                    'CantidadMinima' => $min,
                    'Cumple' => $pedida >= $min,
                    'Falta' => max(0, $min - $pedida),
                ];
            }
        }

        // 2. MÍNIMOS POR PRODUCTO
        $mapaProductos = ProductoMinimo::obtenerMapa($clienteId, $sucursalId);

        if (!empty($mapaProductos)) {
            $acumuladoPorProducto = [];
            foreach ($detalles as $d) {
                $acumuladoPorProducto[$d->IdProducto] = ($acumuladoPorProducto[$d->IdProducto] ?? 0) + (float) $d->Cantidad;
            }

            $idsProductos = array_keys($mapaProductos);
            $infoProductos = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_productodetalle')
                ->whereIn('IdProducto', $idsProductos)
                ->get(['IdProducto', 'Codigo', 'Descripcion'])
                ->keyBy('IdProducto');

            foreach ($mapaProductos as $idProd => $minimo) {
                if (!isset($acumuladoPorProducto[$idProd])) {
                    continue;
                }

                $pedida = $acumuladoPorProducto[$idProd];
                $min = (float) $minimo;
                $info = $infoProductos[$idProd] ?? null;

                $progreso[] = [
                    'Tipo' => 'producto',
                    'IdProducto' => $idProd,
                    'NombreGrupo' => $info ? ($info->Codigo . ' - ' . $info->Descripcion) : 'Producto #' . $idProd,
                    'CantidadPedida' => $pedida,
                    'CantidadMinima' => $min,
                    'Cumple' => $pedida >= $min,
                    'Falta' => max(0, $min - $pedida),
                ];
            }
        }

        return $progreso;
    }

    // ============================================================
    // LISTA DE PEDIDOS
    // ============================================================
    public function index(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        $perPage = (int) $request->input('per_page', 20);
        if (!in_array($perPage, [10, 20, 50])) {
            $perPage = 20;
        }

        $pedidos = PedidoCliente::porContexto()
            ->where('IdOperador', $operadorId)
            ->with([
                'cliente',
                'sucursal',
                'operador',
                'pagoPendiente',
                'pagoExitoso',
            ])
            ->orderByDesc('IdPedidoCliente')
            ->paginate($perPage)
            ->withQueryString();

        $pedidos->getCollection()->transform(function ($pedido) use ($clienteId) {
            $asignacion = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('operacion_pedidos_operadores_clientes as opc')
                ->join('todos_operador_sucursaldb as osdb', 'osdb.IdSucursalDB', '=', 'opc.IdSucursalDB')
                ->where('opc.IdOperador', $pedido->IdOperador)
                ->where('opc.IdCliente', $clienteId)
                ->where('osdb.IdSucursal', $pedido->IdSucursal)
                ->first(['opc.Provincia']);

            $pedido->es_provincia = $asignacion ? (bool) $asignacion->Provincia : false;
            return $pedido;
        });

        $grupoCliente       = $this->getGrupoDelOperador();
        $puedeHacerPedidos  = true;
        $razonNoPuedePedir  = null;

        $cantidadPendientes = $this->contarPedidosPendientesDelOperador();
        $limitePendientes   = $this->obtenerLimitePendientesDelGrupo($grupoCliente);
        $alcanzoLimite      = $limitePendientes > 0 && $cantidadPendientes >= $limitePendientes;

        // 🔥 PRIORIDAD 1: Contrato vigente
        if (!$this->operadorTieneContratoVigente()) {
            $puedeHacerPedidos = false;
            $razonNoPuedePedir = $this->mensajeContratoVencido();
        } elseif ($alcanzoLimite) {
            $puedeHacerPedidos = false;
            $razonNoPuedePedir = $this->mensajeLimitePendientes($cantidadPendientes, $limitePendientes);
        } elseif (!$grupoCliente) {
            $puedeHacerPedidos = false;
            $razonNoPuedePedir = "Tu usuario no tiene un Grupo de Clientes asignado.\n\nContacta al administrador del sistema para que te asigne un grupo.";
        } else {
            $contenedoresCount = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('operacion_pedidos_clientes_contenedor as c')
                ->join('operacion_pedidos_clientes_contenedor_grupo_cliente as cgc', 'cgc.IdContenedor', '=', 'c.IdContenedor')
                ->where('c.IdCliente', $clienteId)
                ->where('c.ActivoInactivo', 1)
                ->where('cgc.IdGrupoCliente', $grupoCliente->IdGrupoCliente)
                ->where('cgc.ActivoInactivo', 1)
                ->count();

            if ($contenedoresCount === 0) {
                $puedeHacerPedidos = false;
                $razonNoPuedePedir = "Tu grupo no tiene contenedores asignados.\n\n📞 Contacta al administrador del sistema para que te asigne al menos un contenedor a tu grupo.";
            }
        }

        $pedidoEsperandoPago = PedidoCliente::porContexto()
            ->where('IdOperador', $operadorId)
            ->where('EstadoPedido', 'Esperando Pago')
            ->with(['pagoPendiente'])
            ->latest('IdPedidoCliente')
            ->first();

        $tienePedidoEsperandoPago = $pedidoEsperandoPago !== null;

        $pedidoBorrador       = PedidoCliente::obtenerBorradorActivo();
        $tieneBorradorActivo  = $pedidoBorrador !== null;

        return Inertia::render('Operacion/ClientesMayoristas/PedidosClientes/Index', [
            'pedidos'                    => $pedidos,
            'puedeHacerPedidos'          => $puedeHacerPedidos,
            'razonNoPuedePedir'          => $razonNoPuedePedir,
            'tieneBorradorActivo'        => $tieneBorradorActivo,
            'tienePedidoEsperandoPago'   => $tienePedidoEsperandoPago,
            'pedidoEsperandoPago'        => $pedidoEsperandoPago ? [
                'IdPedidoCliente'      => $pedidoEsperandoPago->IdPedidoCliente,
                'NumeroPedido'         => $pedidoEsperandoPago->NumeroPedido,
                'TotalGeneral'         => (float) $pedidoEsperandoPago->TotalGeneral,
                'FechaPedido'          => $pedidoEsperandoPago->FechaPedido?->format('Y-m-d H:i:s'),
                'TienePagoPendiente'   => $pedidoEsperandoPago->pagoPendiente !== null,
                'MontoPagoPendiente'   => $pedidoEsperandoPago->pagoPendiente
                    ? (float) $pedidoEsperandoPago->pagoPendiente->Monto
                    : null,
                'SegundosRestantes'    => $pedidoEsperandoPago->pagoPendiente
                    ? $pedidoEsperandoPago->pagoPendiente->segundosRestantes()
                    : null,
            ] : null,
            'perPage'                    => $perPage,
            'cantidadPendientes'         => $cantidadPendientes,
            'maxPedidosPendientes'       => $limitePendientes,
            'alcanzoLimitePendientes'    => $alcanzoLimite,
            'mensajeLimitePendientes'    => $alcanzoLimite
                ? $this->mensajeLimitePendientes($cantidadPendientes, $limitePendientes)
                : null,
        ]);
    }

    // ============================================================
    // NUEVO PEDIDO - MENÚ DE CONTENEDORES
    // ============================================================
    public function create(Request $request)
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        if (!$clienteId || !$sucursalId) {
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', 'Tu sesión expiró. Por favor, vuelve a iniciar sesión.');
        }

        // 🔥 VALIDACIÓN: Contrato vigente (bloqueo real por URL directa)
        if (!$this->operadorTieneContratoVigente()) {
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', $this->mensajeContratoVencido());
        }

        // 🔥 VALIDACIÓN: Si hay un pedido "Esperando Pago", redirigir a su review
        $pedidoEsperandoPago = PedidoCliente::porContexto()
            ->where('IdOperador', $operadorId)
            ->where('EstadoPedido', 'Esperando Pago')
            ->with(['pagoPendiente'])
            ->latest('IdPedidoCliente')
            ->first();

        if ($pedidoEsperandoPago) {
            $pagoPendiente = $pedidoEsperandoPago->pagoPendiente;

            $pagoVigente = $pagoPendiente
                && $pagoPendiente->Estado === 'PENDIENTE'
                && !$pagoPendiente->haExpirado();

            if ($pagoVigente) {
                return redirect()->route('operacion.pedidos-clientes.pedidos.review', $pedidoEsperandoPago->IdPedidoCliente)
                    ->with('info', 'Tienes un pedido pendiente de pago. Termínalo o cancélalo antes de crear uno nuevo.');
            }

            $pedidoEsperandoPago->update([
                'EstadoPedido' => 'Borrador',
                'IdOperadorActualiza' => $operadorId,
                'FechaActualiza' => now(),
            ]);

            if ($pagoPendiente && $pagoPendiente->Estado === 'PENDIENTE') {
                $pagoPendiente->update([
                    'Estado' => 'EXPIRADO',
                    'FechaExpiracion' => now(),
                    'FechaUltimaActualizacion' => now(),
                ]);
            }
        }

        $tipoPrecio = $request->get('tipo_precio', 'sin_factura');
        if (!in_array($tipoPrecio, ['sin_factura', 'con_factura'])) {
            $tipoPrecio = 'sin_factura';
        }

        $idIdentificador = $this->getIdIdentificadorOperador();
        if (!$idIdentificador) {
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', 'No se encontró el perfil del operador. Contacte al administrador.');
        }

        $grupoCliente = $this->getGrupoDelOperador();
        if (!$grupoCliente) {
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', "Tu usuario no tiene un Grupo de Clientes asignado. Contacte al administrador.");
        }

        // 🔥 LÍMITE DE PEDIDOS PENDIENTES
        if ($this->operadorAlcanzoLimitePendientes($grupoCliente)) {
            $cantidad = $this->contarPedidosPendientesDelOperador();
            $limite   = $this->obtenerLimitePendientesDelGrupo($grupoCliente);
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', $this->mensajeLimitePendientes($cantidad, $limite));
        }

        // ✅ Traer también EsProductoUnico
        $contenedores = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('operacion_pedidos_clientes_contenedor as c')
            ->join('operacion_pedidos_clientes_contenedor_grupo_cliente as cgc', 'cgc.IdContenedor', '=', 'c.IdContenedor')
            ->leftJoin('operacion_pedidos_clientes_contenedor_tipo as t', 't.IdTipoContenedor', '=', 'c.IdTipoContenedor')
            ->where('c.IdCliente', $clienteId)
            ->where('c.ActivoInactivo', 1)
            ->where('cgc.IdGrupoCliente', $grupoCliente->IdGrupoCliente)
            ->where('cgc.ActivoInactivo', 1)
            ->select(
                'c.IdContenedor',
                'c.Codigo',
                'c.CapacidadTotal',
                'c.IdTipoContenedor',
                'c.EsProductoUnico',
                't.Nombre as TipoContenedor'
            )
            ->orderBy('c.Codigo')
            ->get();

        if ($contenedores->isEmpty()) {
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', "Tu grupo '{$grupoCliente->Nombre}' no tiene contenedores asignados. Contacte al administrador.");
        }

        $totalProductosDelGrupo = GrupoClienteProducto::where('IdGrupoCliente', $grupoCliente->IdGrupoCliente)
            ->where('ActivoInactivo', 1)
            ->where(function ($q) {
                $q->where('PrecioSinFactura', '>', 0)
                ->orWhere('PrecioConFactura', '>', 0);
            })
            ->count();

        $contenedoresFormateados = $contenedores->map(function ($c) use ($totalProductosDelGrupo, $grupoCliente) {
            return [
                'IdContenedor' => $c->IdContenedor,
                'Codigo' => $c->Codigo,
                'TipoContenedor' => $c->TipoContenedor ?: '-',
                'CapacidadTotal' => $c->CapacidadTotal,
                'CapacidadTotalFormateada' => number_format($c->CapacidadTotal, 0, ',', '.'),
                'EsProductoUnico' => (bool) $c->EsProductoUnico,
                'total_productos' => $totalProductosDelGrupo,
                'grupos' => $grupoCliente->Nombre,
            ];
        });

        $clientes = Cliente::where('IdCliente', $clienteId)->get(['IdCliente as id', 'Nombre']);

        $sucursales = ClienteSucursal::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre']);

        $pedidoBorrador = PedidoCliente::obtenerBorradorActivo();

        $carrito = [];
        if ($pedidoBorrador) {
            if ($pedidoBorrador->TipoPrecio !== $tipoPrecio) {
                $pedidoBorrador->update(['TipoPrecio' => $tipoPrecio]);
            }

            $detalles = PedidoClienteDetalle::where('IdPedidoCliente', $pedidoBorrador->IdPedidoCliente)
                ->with(['producto', 'contenedor', 'subClienteOperador.identificador'])
                ->orderBy('OrdenContenedor')
                ->orderBy('IdProducto')
                ->get();

            $carrito = $detalles->groupBy('OrdenContenedor')->map(function ($items, $orden) use ($pedidoBorrador) {
                $primerItem = $items->first();
                $contenedor = $primerItem->contenedor;
                $total = $items->sum('Cantidad');

                $subCliente = $primerItem->subClienteOperador;
                $subClienteNombre = $subCliente
                    ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                    : null;

                return [
                    'IdPedidoCliente' => $pedidoBorrador->IdPedidoCliente,
                    'IdContenedor' => $primerItem->IdContenedor,
                    'Codigo' => $contenedor ? $contenedor->Codigo : '-',
                    'Orden' => intval($orden),
                    'CapacidadTotal' => $contenedor ? $contenedor->CapacidadTotal : 0,
                    'IdSubClienteOperador' => $primerItem->IdSubClienteOperador,
                    'SubClienteNombre' => $subClienteNombre,
                    'productos' => $items->map(function ($item) {
                        return [
                            'IdProducto' => $item->IdProducto,
                            'Codigo' => $item->producto ? $item->producto->Codigo : '-',
                            'Descripcion' => $item->producto ? $item->producto->Descripcion : '-',
                            'Cantidad' => $item->Cantidad,
                            'Precio' => $item->Precio,
                            'IdGrupoAnalisis' => $item->producto ? $item->producto->IdGrupoAnalisis : null,
                            'IdPedidoClienteDetalle' => $item->IdPedidoClienteDetalle,
                        ];
                    }),
                    'total_unidades' => $total,
                    'esta_completo' => $total == ($contenedor ? $contenedor->CapacidadTotal : 0),
                ];
            })->values();
        }

        $mapaGruposRaw = GrupoClienteMinimo::obtenerMapaPorGrupoCliente($grupoCliente->IdGrupoCliente, $clienteId, $sucursalId);
        $minimosGrupos = [];

        if (!empty($mapaGruposRaw)) {
            $idsGrupos = array_keys($mapaGruposRaw);
            $nombresGrupos = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_productogrupoanalisis')
                ->whereIn('IdGrupoAnalisis', $idsGrupos)
                ->pluck('Grupo', 'IdGrupoAnalisis');

            foreach ($mapaGruposRaw as $idGrupo => $cantidad) {
                $minimosGrupos[] = [
                    'IdGrupoAnalisis' => (int) $idGrupo,
                    'NombreGrupo' => $nombresGrupos[$idGrupo] ?? 'Sin nombre',
                    'CantidadMinimaGrupo' => (float) $cantidad,
                ];
            }
        }

        $minimosProductos = ProductoMinimo::obtenerMapa($clienteId, $sucursalId);
        $infoProductos = [];

        if (!empty($minimosProductos)) {
            $idsProductos = array_keys($minimosProductos);
            $infoProd = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_productodetalle')
                ->whereIn('IdProducto', $idsProductos)
                ->get(['IdProducto', 'Codigo', 'Descripcion', 'IdGrupoAnalisis']);

            foreach ($infoProd as $p) {
                $infoProductos[$p->IdProducto] = [
                    'IdProducto' => $p->IdProducto,
                    'Codigo' => $p->Codigo,
                    'Descripcion' => $p->Descripcion,
                    'IdGrupoAnalisis' => $p->IdGrupoAnalisis,
                    'CantidadMinimaProducto' => (float) ($minimosProductos[$p->IdProducto] ?? 0),
                ];
            }
        }

        $progresoInicial = $this->calcularProgresoGrupos($pedidoBorrador, $grupoCliente->IdGrupoCliente);

        PedidoClienteSubCliente::asegurarSubClientePropio();

        $subclientes = PedidoClienteSubCliente::obtenerSubClientesDelOperador();
        $idSubClienteDefault = PedidoClienteSubCliente::obtenerSubClientePorDefecto();

        $subclientes = array_map(function ($sub) {
            return [
                'IdSubClienteOperador' => (int) $sub['IdSubClienteOperador'],
                'IdIdentificador' => (int) $sub['IdIdentificador'],
                'Nombre' => $sub['Nombre'],
                'CI_NIT' => $sub['CI_NIT'],
            ];
        }, $subclientes);

        $idSubClienteDefault = $idSubClienteDefault ? (int) $idSubClienteDefault : null;

        $horaLimite = HoraLimite::obtenerHoraActiva(
            HoraLimite::TIPO_PEDIDO_CLIENTE_MAYORISTA
        );

        return Inertia::render('Operacion/ClientesMayoristas/PedidosClientes/Create', [
            'contenedores' => $contenedoresFormateados,
            'clientes' => $clientes,
            'sucursales' => $sucursales,
            'pedidoBorrador' => $pedidoBorrador,
            'carrito' => $carrito,
            'sucursalDefault' => (int) $sucursalId,
            'idIdentificador' => (int) $idIdentificador,
            'nombreOperador' => $this->getNombreOperador(),
            'grupoCliente' => [
                'IdGrupoCliente' => $grupoCliente->IdGrupoCliente,
                'Nombre' => $grupoCliente->Nombre,
            ],
            'minimosGrupos' => $minimosGrupos,
            'minimosProductos' => $minimosProductos,
            'infoProductos' => $infoProductos,
            'progresoInicial' => $progresoInicial,
            'tipoPrecio' => $tipoPrecio,
            'subclientes' => $subclientes,
            'idSubClienteDefault' => $idSubClienteDefault,
            'horaLimite' => $horaLimite ? $horaLimite->Hora : null,
            'horaLimiteFormateada' => $horaLimite ? $horaLimite->HoraFormateada : null,
        ]);
    }

    // ============================================================
    // PRODUCTOS DEL CONTENEDOR CON PRECIOS DEL GRUPO
    // ✅ Producto único: solo productos cuyo mínimo == capacidad del contenedor
    // ============================================================
    public function getProductosContenedorConPrecios(Request $request, $id)
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $tipoPrecio = $request->get('tipo_precio', 'sin_factura');
        if (!in_array($tipoPrecio, ['sin_factura', 'con_factura'])) {
            $tipoPrecio = 'sin_factura';
        }

        $idIdentificador = $this->getIdIdentificadorOperador();
        if (!$idIdentificador) {
            return response()->json(['success' => false, 'message' => 'No se encontró el perfil del operador.'], 400);
        }

        $grupoCliente = $this->getGrupoDelOperador();
        if (!$grupoCliente) {
            return response()->json(['success' => false, 'message' => 'Tu usuario no tiene un Grupo de Clientes asignado.'], 400);
        }

        $contenedor = Contenedor::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->where('IdContenedor', $id)
            ->whereHas('gruposClientesActivos', function ($q) use ($grupoCliente) {
                $q->where('IdGrupoCliente', $grupoCliente->IdGrupoCliente);
            })
            ->with(['tipoContenedor'])
            ->first();

        if (!$contenedor) {
            return response()->json(['success' => false, 'message' => 'Este contenedor no está asignado a tu grupo.'], 400);
        }

        // ✅ Productos con precio del grupo
        $productosConPrecio = GrupoClienteProducto::where('IdGrupoCliente', $grupoCliente->IdGrupoCliente)
            ->where('ActivoInactivo', 1)
            ->get()
            ->keyBy('IdProducto');

        $mapaProductos = ProductoMinimo::obtenerMapa($clienteId, $sucursalId);

        // ============================================================
        // ✅ CASO A: CONTENEDOR DE PRODUCTO ÚNICO (REJILLA)
        //    Solo muestra productos cuyo mínimo == capacidad del contenedor.
        // ============================================================
        if ($contenedor->EsProductoUnico) {
            $capacidadContenedor = (float) $contenedor->CapacidadTotal;

            if ($capacidadContenedor <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Este contenedor de producto único no tiene capacidad configurada. Contacta al administrador.'
                ], 400);
            }

            // ✅ Solo productos cuyo mínimo coincida EXACTAMENTE con la capacidad del contenedor
            $idsProductosConMinimoCoincidente = ProductoMinimo::porContexto($clienteId, $sucursalId)
                ->where('ActivoInactivo', 1)
                ->where('CantidadMinimaProducto', $capacidadContenedor)
                ->pluck('IdProducto')
                ->toArray();

            if (empty($idsProductosConMinimoCoincidente)) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'IdContenedor' => $contenedor->IdContenedor,
                        'Codigo' => $contenedor->Codigo,
                        'EsProductoUnico' => true,
                        'CapacidadTotal' => $capacidadContenedor,
                        'TipoContenedor' => $contenedor->tipoContenedor ? $contenedor->tipoContenedor->Nombre : '-',
                        'productos_agrupados' => [],
                        'total_productos' => 0,
                        'tipoPrecio' => $tipoPrecio,
                        'grupoCliente' => $grupoCliente->Nombre,
                        'mensaje' => "No hay productos con mínimo configurado en {$capacidadContenedor} und para este contenedor.",
                    ]
                ]);
            }

            $productos = ProductoDetalle::where('IdCliente', $clienteId)
                ->whereIn('IdProducto', $productosConPrecio->keys())
                ->whereIn('IdProducto', $idsProductosConMinimoCoincidente) // ✅ filtro nuevo
                ->where('ActivoInactivo', 0)
                ->orderBy('IdGrupoAnalisis')
                ->orderBy('Descripcion')
                ->get(['IdProducto', 'Codigo', 'Descripcion', 'IdGrupoAnalisis']);

            $productosAgrupados = $productos->groupBy('IdGrupoAnalisis')->map(function ($items, $grupoId) use ($productosConPrecio, $tipoPrecio, $mapaProductos) {
                $grupo = \App\Models\Gestion\Inventario\ProductoGrupoAnalisis::find($grupoId);

                return [
                    'grupo_id' => $grupoId,
                    'grupo_nombre' => $grupo ? $grupo->Grupo : 'Sin grupo',
                    'productos' => $items->map(function ($producto) use ($productosConPrecio, $tipoPrecio, $mapaProductos) {
                        $precioGrupo = $productosConPrecio[$producto->IdProducto] ?? null;

                        $precioFinal = null;
                        if ($precioGrupo) {
                            $precioFinal = $tipoPrecio === 'con_factura'
                                ? $precioGrupo->PrecioConFactura
                                : $precioGrupo->PrecioSinFactura;
                        }

                        $tienePrecio = $precioFinal !== null && $precioFinal > 0;
                        $minimoProducto = $mapaProductos[$producto->IdProducto] ?? null;

                        return [
                            'IdProducto' => $producto->IdProducto,
                            'Codigo' => $producto->Codigo,
                            'Descripcion' => $producto->Descripcion,
                            'PrecioFinal' => $precioFinal,
                            'tiene_precio' => $tienePrecio,
                            'IdGrupoAnalisis' => $producto->IdGrupoAnalisis,
                            'MinimoProducto' => $minimoProducto !== null ? (float) $minimoProducto : null,
                        ];
                    })->values(),
                ];
            })->values();

            $totalConPrecio = $productos->filter(function ($producto) use ($productosConPrecio, $tipoPrecio) {
                $precioGrupo = $productosConPrecio[$producto->IdProducto] ?? null;
                if (!$precioGrupo) return false;
                $precioFinal = $tipoPrecio === 'con_factura' ? $precioGrupo->PrecioConFactura : $precioGrupo->PrecioSinFactura;
                return $precioFinal !== null && $precioFinal > 0;
            })->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'IdContenedor' => $contenedor->IdContenedor,
                    'Codigo' => $contenedor->Codigo,
                    'EsProductoUnico' => true,   // ✅ FLAG para el frontend
                    'CapacidadTotal' => $capacidadContenedor,
                    'TipoContenedor' => $contenedor->tipoContenedor ? $contenedor->tipoContenedor->Nombre : '-',
                    'productos_agrupados' => $productosAgrupados,
                    'total_productos' => $totalConPrecio,
                    'tipoPrecio' => $tipoPrecio,
                    'grupoCliente' => $grupoCliente->Nombre,
                ]
            ]);
        }

        // ============================================================
        // ✅ CASO B: CONTENEDOR NORMAL (lógica original)
        // ============================================================
        $gruposConMinimoDelCliente = GrupoClienteMinimo::obtenerMapaPorGrupoCliente(
            $grupoCliente->IdGrupoCliente,
            $clienteId,
            $sucursalId
        );

        if (empty($gruposConMinimoDelCliente)) {
            return response()->json([
                'success' => true,
                'data' => [
                    'IdContenedor' => $contenedor->IdContenedor,
                    'Codigo' => $contenedor->Codigo,
                    'EsProductoUnico' => false,
                    'CapacidadTotal' => $contenedor->CapacidadTotal,
                    'TipoContenedor' => $contenedor->tipoContenedor ? $contenedor->tipoContenedor->Nombre : '-',
                    'productos_agrupados' => [],
                    'total_productos' => 0,
                    'tipoPrecio' => $tipoPrecio,
                    'grupoCliente' => $grupoCliente->Nombre,
                    'mensaje' => 'Tu grupo de clientes no tiene mínimos configurados. Contacta al administrador.',
                ]
            ]);
        }

        $idsGruposConMinimoDelCliente = array_map('intval', array_keys($gruposConMinimoDelCliente));

        $productosDisponibles = ProductoMinimo::obtenerIdsDisponibles($clienteId, $sucursalId);

        if (empty($productosDisponibles)) {
            return response()->json([
                'success' => true,
                'data' => [
                    'IdContenedor' => $contenedor->IdContenedor,
                    'Codigo' => $contenedor->Codigo,
                    'EsProductoUnico' => false,
                    'CapacidadTotal' => $contenedor->CapacidadTotal,
                    'TipoContenedor' => $contenedor->tipoContenedor ? $contenedor->tipoContenedor->Nombre : '-',
                    'productos_agrupados' => [],
                    'total_productos' => 0,
                    'tipoPrecio' => $tipoPrecio,
                    'grupoCliente' => $grupoCliente->Nombre,
                    'mensaje' => 'No hay productos configurados para pedidos. Contacta al administrador.',
                ]
            ]);
        }

        $productos = ProductoDetalle::where('IdCliente', $clienteId)
            ->whereIn('IdProducto', $productosDisponibles)
            ->whereIn('IdGrupoAnalisis', $idsGruposConMinimoDelCliente)
            ->whereIn('IdProducto', $productosConPrecio->keys())
            ->where('ActivoInactivo', 0)
            ->orderBy('IdGrupoAnalisis')
            ->orderBy('Descripcion')
            ->get(['IdProducto', 'Codigo', 'Descripcion', 'IdGrupoAnalisis']);

        $productosAgrupados = $productos->groupBy('IdGrupoAnalisis')->map(function ($items, $grupoId) use ($productosConPrecio, $contenedor, $tipoPrecio, $mapaProductos) {
            $grupo = \App\Models\Gestion\Inventario\ProductoGrupoAnalisis::find($grupoId);

            return [
                'grupo_id' => $grupoId,
                'grupo_nombre' => $grupo ? $grupo->Grupo : 'Sin grupo',
                'productos' => $items->map(function ($producto) use ($productosConPrecio, $contenedor, $tipoPrecio, $mapaProductos) {
                    $precioGrupo = $productosConPrecio[$producto->IdProducto] ?? null;

                    $precioFinal = null;
                    if ($precioGrupo) {
                        $precioFinal = $tipoPrecio === 'con_factura'
                            ? $precioGrupo->PrecioConFactura
                            : $precioGrupo->PrecioSinFactura;
                    }

                    $tienePrecio = $precioFinal !== null && $precioFinal > 0;
                    $minimoProducto = $mapaProductos[$producto->IdProducto] ?? null;

                    return [
                        'IdProducto' => $producto->IdProducto,
                        'Codigo' => $producto->Codigo,
                        'Descripcion' => $producto->Descripcion,
                        'PrecioFinal' => $precioFinal,
                        'tiene_precio' => $tienePrecio,
                        'IdGrupoAnalisis' => $producto->IdGrupoAnalisis,
                        'CapacidadTotal' => $contenedor->CapacidadTotal,
                        'MinimoProducto' => $minimoProducto !== null ? (float) $minimoProducto : null,
                    ];
                })->values(),
            ];
        })->values();

        $totalConPrecio = $productos->filter(function ($producto) use ($productosConPrecio, $tipoPrecio) {
            $precioGrupo = $productosConPrecio[$producto->IdProducto] ?? null;
            if (!$precioGrupo) return false;
            $precioFinal = $tipoPrecio === 'con_factura' ? $precioGrupo->PrecioConFactura : $precioGrupo->PrecioSinFactura;
            return $precioFinal !== null && $precioFinal > 0;
        })->count();

        return response()->json([
            'success' => true,
            'data' => [
                'IdContenedor' => $contenedor->IdContenedor,
                'Codigo' => $contenedor->Codigo,
                'EsProductoUnico' => false,
                'CapacidadTotal' => $contenedor->CapacidadTotal,
                'TipoContenedor' => $contenedor->tipoContenedor ? $contenedor->tipoContenedor->Nombre : '-',
                'productos_agrupados' => $productosAgrupados,
                'total_productos' => $totalConPrecio,
                'tipoPrecio' => $tipoPrecio,
                'grupoCliente' => $grupoCliente->Nombre,
            ]
        ]);
    }

    // ============================================================
    // CARRITO - AGREGAR NORMAL
    // ============================================================

    public function agregarAlCarrito(Request $request)
    {
        $request->validate([
            'IdContenedor' => 'required|exists:operacion_pedidos_clientes_contenedor,IdContenedor',
            'productos' => 'required|array|min:1',
            'productos.*.IdProducto' => 'required|exists:inventario_productodetalle,IdProducto',
            'productos.*.Cantidad' => 'required|numeric|min:0.01',
            'productos.*.Precio' => 'required|numeric|min:0',
            'TipoPrecio' => 'nullable|in:sin_factura,con_factura',
            'IdSubClienteOperador' => 'nullable|exists:pedidos_clientes_subclientes,IdSubClienteOperador',
        ]);

        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        $contenedor = Contenedor::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->findOrFail($request->IdContenedor);

        // ❌ Un contenedor de producto único no usa este endpoint
        if ($contenedor->EsProductoUnico) {
            return response()->json([
                'success' => false,
                'message' => 'Este contenedor es de tipo Producto Único (rejilla). Usa el endpoint correcto.'
            ], 400);
        }

        $totalUnidades = array_sum(array_column($request->productos, 'Cantidad'));
        $capacidad = (float) $contenedor->CapacidadTotal;

        if ((float) $totalUnidades > $capacidad) {
            return response()->json([
                'success' => false,
                'message' => "La suma de productos ({$totalUnidades}) excede la capacidad del contenedor ({$capacidad})"
            ], 400);
        }

        if ((float) $totalUnidades < $capacidad) {
            $faltante = $capacidad - (float) $totalUnidades;
            return response()->json([
                'success' => false,
                'message' => "El contenedor debe llenarse completo. Capacidad: {$capacidad} und, ingresaste: {$totalUnidades} und. Faltan {$faltante} und."
            ], 400);
        }

        DB::beginTransaction();

        try {
            $pedido = PedidoCliente::obtenerOCrearBorrador([
                'IdSucursal' => $sucursalId,
                'TipoPrecio' => $request->TipoPrecio ?? 'sin_factura',
            ]);

            $maxOrden = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                ->max('OrdenContenedor') ?? 0;
            $nuevoOrden = $maxOrden + 1;

            foreach ($request->productos as $producto) {
                PedidoClienteDetalle::create([
                    'IdPedidoCliente' => $pedido->IdPedidoCliente,
                    'IdContenedor' => $request->IdContenedor,
                    'IdProducto' => $producto['IdProducto'],
                    'IdSubClienteOperador' => $request->IdSubClienteOperador,
                    'Cantidad' => $producto['Cantidad'],
                    'Precio' => $producto['Precio'],
                    'OrdenContenedor' => $nuevoOrden,
                ]);
            }

            $totales = $this->calcularTotales($pedido->IdPedidoCliente);
            $pedido->update([
                'TotalUnidades' => $totales['total_unidades'],
                'TotalContenedores' => $totales['total_contenedores'],
                'TotalGeneral' => $totales['total_general'],
            ]);

            DB::commit();

            $this->invalidarCacheProgreso($pedido->IdPedidoCliente);
            $this->invalidarCacheProductosSinMinimo($pedido->IdPedidoCliente);

            return response()->json([
                'success' => true,
                'message' => 'Contenedor agregado al carrito correctamente',
                'pedido' => $pedido,
                'totales' => $totales,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al agregar al carrito: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al agregar al carrito: ' . $e->getMessage()
            ], 500);
        }
    }

    // ============================================================
    // ✅ AGREGAR N REJILLAS (mismo producto)
    //    Valida que el mínimo del producto == capacidad del contenedor
    // ============================================================
    public function agregarRejillas(Request $request)
    {
        $request->validate([
            'IdContenedor' => 'required|exists:operacion_pedidos_clientes_contenedor,IdContenedor',
            'IdProducto' => 'required|exists:inventario_productodetalle,IdProducto',
            'CantidadRejillas' => 'required|integer|min:1|max:999',
            'TipoPrecio' => 'nullable|in:sin_factura,con_factura',
            'IdSubClienteOperador' => 'nullable|exists:pedidos_clientes_subclientes,IdSubClienteOperador',
        ]);

        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $cantidadRejillas = (int) $request->CantidadRejillas;

        // 1. Verificar contenedor
        $contenedor = Contenedor::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->findOrFail($request->IdContenedor);

        if (!$contenedor->EsProductoUnico) {
            return response()->json([
                'success' => false,
                'message' => 'Este contenedor no es de producto único.'
            ], 400);
        }

        // ✅ Validar capacidad del contenedor
        $capacidadContenedor = (float) $contenedor->CapacidadTotal;
        if ($capacidadContenedor <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Este contenedor de producto único no tiene capacidad configurada.'
            ], 400);
        }

        // 2. Grupo del operador
        $grupoCliente = $this->getGrupoDelOperador();
        if (!$grupoCliente) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes un Grupo de Clientes asignado.'
            ], 400);
        }

        // 3. Precio del producto en el grupo
        $tipoPrecio = $request->TipoPrecio ?? 'sin_factura';
        if (!in_array($tipoPrecio, ['sin_factura', 'con_factura'])) {
            $tipoPrecio = 'sin_factura';
        }

        $precioGrupo = GrupoClienteProducto::where('IdGrupoCliente', $grupoCliente->IdGrupoCliente)
            ->where('IdProducto', $request->IdProducto)
            ->where('ActivoInactivo', 1)
            ->first();

        if (!$precioGrupo) {
            return response()->json([
                'success' => false,
                'message' => 'Este producto no tiene precio configurado en tu grupo.'
            ], 400);
        }

        $precioFinal = $tipoPrecio === 'con_factura'
            ? $precioGrupo->PrecioConFactura
            : $precioGrupo->PrecioSinFactura;

        if ($precioFinal === null || $precioFinal <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Este producto no tiene el precio seleccionado configurado.'
            ], 400);
        }

        // 4. Mínimo del producto DEBE coincidir con la capacidad del contenedor
        $minimo = ProductoMinimo::porContexto($clienteId, $sucursalId)
            ->where('IdProducto', $request->IdProducto)
            ->where('ActivoInactivo', 1)
            ->first();

        if (!$minimo || (float) $minimo->CantidadMinimaProducto <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Este producto no tiene mínimo configurado.'
            ], 400);
        }

        if ((float) $minimo->CantidadMinimaProducto !== $capacidadContenedor) {
            return response()->json([
                'success' => false,
                'message' => "Este producto tiene mínimo {$minimo->CantidadMinimaProducto} und y el contenedor requiere {$capacidadContenedor} und. No coinciden."
            ], 400);
        }

        $cantidadPorRejilla = $capacidadContenedor; // ✅ Usamos la capacidad del contenedor como fuente de verdad

        DB::beginTransaction();

        try {
            $pedido = PedidoCliente::obtenerOCrearBorrador([
                'IdSucursal' => $sucursalId,
                'TipoPrecio' => $tipoPrecio,
            ]);

            $maxOrden = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                ->max('OrdenContenedor') ?? 0;

            // ✅ Crear N items, uno por cada rejilla
            for ($i = 1; $i <= $cantidadRejillas; $i++) {
                PedidoClienteDetalle::create([
                    'IdPedidoCliente' => $pedido->IdPedidoCliente,
                    'IdContenedor' => $request->IdContenedor,
                    'IdProducto' => $request->IdProducto,
                    'IdSubClienteOperador' => $request->IdSubClienteOperador,
                    'Cantidad' => $cantidadPorRejilla,
                    'Precio' => $precioFinal,
                    'OrdenContenedor' => $maxOrden + $i,
                ]);
            }

            $totales = $this->calcularTotales($pedido->IdPedidoCliente);
            $pedido->update([
                'TotalUnidades' => $totales['total_unidades'],
                'TotalContenedores' => $totales['total_contenedores'],
                'TotalGeneral' => $totales['total_general'],
            ]);

            DB::commit();

            $this->invalidarCacheProgreso($pedido->IdPedidoCliente);
            $this->invalidarCacheProductosSinMinimo($pedido->IdPedidoCliente);

            return response()->json([
                'success' => true,
                'message' => "{$cantidadRejillas} rejilla(s) agregada(s) al carrito ({$cantidadPorRejilla} und cada una)",
                'pedido' => $pedido,
                'totales' => $totales,
                'rejillas_agregadas' => $cantidadRejillas,
                'cantidad_por_rejilla' => $cantidadPorRejilla,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al agregar rejillas: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al agregar rejillas: ' . $e->getMessage()
            ], 500);
        }
    }

    // ============================================================
    // ACTUALIZAR CONTENEDOR (normal)
    // ============================================================
    public function actualizarContenedor(Request $request)
    {
        $request->validate([
            'IdPedidoCliente' => 'required|exists:pedidos_clientes,IdPedidoCliente',
            'IdContenedor' => 'required|exists:operacion_pedidos_clientes_contenedor,IdContenedor',
            'OrdenContenedor' => 'required|integer',
            'productos' => 'required|array|min:1',
            'productos.*.IdProducto' => 'required|exists:inventario_productodetalle,IdProducto',
            'productos.*.Cantidad' => 'required|numeric|min:0',
            'productos.*.Precio' => 'required|numeric|min:0',
            'IdSubClienteOperador' => 'nullable|exists:pedidos_clientes_subclientes,IdSubClienteOperador',
        ]);

        $clienteId = session('cliente_id');

        $pedido = PedidoCliente::where('IdCliente', $clienteId)
            ->where('IdPedidoCliente', $request->IdPedidoCliente)
            ->where('ActivoInactivo', 0)
            ->first();

        if (!$pedido) {
            return response()->json([
                'success' => false,
                'message' => 'El pedido no existe o ya fue finalizado.'
            ], 404);
        }

        $existe = PedidoClienteDetalle::where('IdPedidoCliente', $request->IdPedidoCliente)
            ->where('IdContenedor', $request->IdContenedor)
            ->where('OrdenContenedor', $request->OrdenContenedor)
            ->exists();

        if (!$existe) {
            return response()->json([
                'success' => false,
                'message' => 'El contenedor no pertenece a este pedido.'
            ], 404);
        }

        $totalUnidades = array_sum(array_column($request->productos, 'Cantidad'));

        $contenedor = Contenedor::find($request->IdContenedor);

        if (!$contenedor->EsProductoUnico) {
            $capacidad = (float) $contenedor->CapacidadTotal;

            if ((float) $totalUnidades > $capacidad) {
                return response()->json([
                    'success' => false,
                    'message' => "La suma de productos ({$totalUnidades}) excede la capacidad del contenedor ({$capacidad})"
                ], 400);
            }

            if ((float) $totalUnidades < $capacidad) {
                $faltante = $capacidad - (float) $totalUnidades;
                return response()->json([
                    'success' => false,
                    'message' => "El contenedor debe llenarse completo. Capacidad: {$capacidad} und, ingresaste: {$totalUnidades} und. Faltan {$faltante} und."
                ], 400);
            }
        }

        DB::beginTransaction();

        try {
            PedidoClienteDetalle::where('IdPedidoCliente', $request->IdPedidoCliente)
                ->where('IdContenedor', $request->IdContenedor)
                ->where('OrdenContenedor', $request->OrdenContenedor)
                ->delete();

            foreach ($request->productos as $producto) {
                if ($producto['Cantidad'] > 0) {
                    PedidoClienteDetalle::create([
                        'IdPedidoCliente' => $request->IdPedidoCliente,
                        'IdContenedor' => $request->IdContenedor,
                        'IdProducto' => $producto['IdProducto'],
                        'IdSubClienteOperador' => $request->IdSubClienteOperador,
                        'Cantidad' => $producto['Cantidad'],
                        'Precio' => $producto['Precio'],
                        'OrdenContenedor' => $request->OrdenContenedor,
                    ]);
                }
            }

            $totales = $this->calcularTotales($request->IdPedidoCliente);
            $pedido->update([
                'TotalUnidades' => $totales['total_unidades'],
                'TotalContenedores' => $totales['total_contenedores'],
                'TotalGeneral' => $totales['total_general'],
            ]);

            DB::commit();

            $this->invalidarCacheProgreso($request->IdPedidoCliente);
            $this->invalidarCacheProductosSinMinimo($request->IdPedidoCliente);

            return response()->json([
                'success' => true,
                'message' => 'Contenedor actualizado correctamente',
                'pedido' => $pedido,
                'totales' => $totales,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al actualizar contenedor: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar contenedor: ' . $e->getMessage()
            ], 500);
        }
    }

    public function eliminarDelCarrito($idDetalle)
    {
        try {
            $detalle = PedidoClienteDetalle::findOrFail($idDetalle);
            $pedido = PedidoCliente::findOrFail($detalle->IdPedidoCliente);

            if ($pedido->ActivoInactivo == 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'El pedido ya está finalizado'
                ], 400);
            }

            $orden = $detalle->OrdenContenedor;
            PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                ->where('OrdenContenedor', $orden)
                ->delete();

            $totales = $this->calcularTotales($pedido->IdPedidoCliente);
            $pedido->update([
                'TotalUnidades' => $totales['total_unidades'],
                'TotalContenedores' => $totales['total_contenedores'],
                'TotalGeneral' => $totales['total_general'],
            ]);

            $this->invalidarCacheProgreso($pedido->IdPedidoCliente);
            $this->invalidarCacheProductosSinMinimo($pedido->IdPedidoCliente);

            if ($totales['total_unidades'] == 0) {
                $pedido->delete();
                return response()->json([
                    'success' => true,
                    'message' => 'Carrito vacío',
                    'carrito_vacio' => true,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Contenedor eliminado del carrito',
                'totales' => $totales,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al eliminar del carrito: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar del carrito: ' . $e->getMessage()
            ], 500);
        }
    }

    public function vaciarCarrito($idPedido)
    {
        try {
            $pedido = PedidoCliente::findOrFail($idPedido);

            if ($pedido->ActivoInactivo == 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'El pedido ya está finalizado'
                ], 400);
            }

            PedidoClienteDetalle::where('IdPedidoCliente', $idPedido)->delete();

            $pedido->update([
                'TotalUnidades' => 0,
                'TotalContenedores' => 0,
                'TotalGeneral' => 0,
            ]);

            $this->invalidarCacheProgreso($idPedido);
            $this->invalidarCacheProductosSinMinimo($idPedido);

            $pedido->delete();

            return response()->json([
                'success' => true,
                'message' => 'Carrito vaciado correctamente',
                'carrito_vacio' => true,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al vaciar carrito: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al vaciar carrito: ' . $e->getMessage()
            ], 500);
        }
    }
    // ============================================================
    // REVISAR PEDIDO
    // ============================================================
    public function review($id)
    {
        try {
            $clienteId = session('cliente_id');
            $sucursalId = session('cliente_sucursal_id');
            $operadorId = session('operador_id');

            $idIdentificador = $this->getIdIdentificadorOperador();

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->whereIn('EstadoPedido', ['Borrador', 'Esperando Pago'])
                ->with([
                    'detalles.producto',
                    'detalles.contenedor',
                    'detalles.subClienteOperador.identificador',
                    'pagoPendiente',
                ])
                ->first();

            if (!$pedido) {
                return redirect()->route('operacion.pedidos-clientes.pedidos.create')
                    ->with('error', 'El pedido no existe, ya fue finalizado o ya tiene un pago en proceso.');
            }

            $totalDetalles = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)->count();
            if ($totalDetalles === 0) {
                return redirect()->route('operacion.pedidos-clientes.pedidos.create')
                    ->with('error', 'El pedido no tiene productos.');
            }

            $grupoCliente = $this->getGrupoDelOperador();

            if (!$grupoCliente) {
                return redirect()->route('operacion.pedidos-clientes.pedidos.create')
                    ->with('error', 'Tu usuario no tiene un Grupo de Clientes asignado.');
            }

            // 🔥 AGRUPAMOS POR CONTENEDOR
            $detallesAgrupados = $pedido->detalles->groupBy('OrdenContenedor')->map(function($items, $orden) {
                $primerItem = $items->first();
                $contenedor = $primerItem->contenedor;
                $total = $items->sum('Cantidad');
                $subtotal = $items->sum(function($item) {
                    return $item->Cantidad * $item->Precio;
                });

                $subCliente = $primerItem->subClienteOperador;
                $subClienteNombre = $subCliente
                    ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                    : null;

                return [
                    'IdContenedor' => $primerItem->IdContenedor,
                    'Codigo' => $contenedor ? $contenedor->Codigo : '-',
                    'Orden' => intval($orden),
                    'CapacidadTotal' => $contenedor ? $contenedor->CapacidadTotal : 0,
                    'EsProductoUnico' => $contenedor ? (bool)$contenedor->EsProductoUnico : false,
                    'IdSubClienteOperador' => $primerItem->IdSubClienteOperador,
                    'SubClienteNombre' => $subClienteNombre,
                    'productos' => $items->map(function($item) {
                        return [
                            'IdProducto' => $item->IdProducto,
                            'Codigo' => $item->producto ? $item->producto->Codigo : '-',
                            'Descripcion' => $item->producto ? $item->producto->Descripcion : '-',
                            'Cantidad' => $item->Cantidad,
                            'Precio' => $item->Precio,
                            'Subtotal' => $item->Cantidad * $item->Precio,
                            'IdGrupoAnalisis' => $item->producto ? $item->producto->IdGrupoAnalisis : null,
                            'IdPedidoClienteDetalle' => $item->IdPedidoClienteDetalle,
                        ];
                    }),
                    'total_unidades' => $total,
                    'subtotal' => $subtotal,
                    'esta_completo' => $total == ($contenedor ? $contenedor->CapacidadTotal : 0),
                ];
            })->values();

            $cliente = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente')
                ->where('IdCliente', $clienteId)
                ->first(['Nombre']);

            $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente_sucursal')
                ->where('IdClienteSucursal', $sucursalId)
                ->first(['Nombre']);

            $operador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador')
                ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
                ->where('todos_operador.IdOperador', $operadorId)
                ->first(['todos_identificador.Nombre as nombre']);

            $totalGeneral = $pedido->detalles->sum(function($item) {
                return $item->Cantidad * $item->Precio;
            });

            $progresoGrupos = $this->calcularProgresoGrupos($pedido, $grupoCliente->IdGrupoCliente);

            // ============================================================
            // ✅ VALIDACIÓN: Contenedores completos
            // ============================================================
            $detallesPorContenedor = $pedido->detalles->groupBy('OrdenContenedor');
            $contenedoresIncompletos = [];

            foreach ($detallesPorContenedor as $orden => $items) {
                $primerItem = $items->first();
                $contenedor = $primerItem->contenedor;

                if (!$contenedor) continue;

                $totalUnidades = (float) $items->sum('Cantidad');
                $capacidad = (float) $contenedor->CapacidadTotal;

                if ($totalUnidades != $capacidad) {
                    $contenedoresIncompletos[] = [
                        'Codigo' => $contenedor->Codigo,
                        'Capacidad' => $capacidad,
                        'Actual' => $totalUnidades,
                        'Faltante' => round($capacidad - $totalUnidades, 2),
                    ];
                }
            }

            $tieneContenedoresIncompletos = !empty($contenedoresIncompletos);

            $cumpleMinimos = collect($progresoGrupos)->every(function($item) {
                return $item['Cumple'];
            });

            $productosSinMinimo = $this->validarProductosDelPedidoTienenMinimo($pedido);
            $tieneProductosSinMinimo = !empty($productosSinMinimo);

            if ($tieneProductosSinMinimo) {
                $cumpleMinimos = false;
            }

            if ($tieneContenedoresIncompletos) {
                $cumpleMinimos = false;
            }

            $subclientes = PedidoClienteSubCliente::obtenerSubClientesDelOperador();
            $subclientes = array_map(function ($sub) {
                return [
                    'IdSubClienteOperador' => (int) $sub['IdSubClienteOperador'],
                    'IdIdentificador' => (int) $sub['IdIdentificador'],
                    'Nombre' => $sub['Nombre'],
                    'CI_NIT' => $sub['CI_NIT'],
                ];
            }, $subclientes);

            $horaLimite = HoraLimite::obtenerHoraActiva(
                HoraLimite::TIPO_PEDIDO_CLIENTE_MAYORISTA
            );

            $pagoPendiente = null;
            if ($pedido->pagoPendiente) {
                $pagoPendiente = [
                    'IdPagoPedido' => $pedido->pagoPendiente->IdPagoPedido,
                    'QrId' => $pedido->pagoPendiente->QrId,
                    'Monto' => (float) $pedido->pagoPendiente->Monto,
                    'Estado' => $pedido->pagoPendiente->Estado,
                    'SegundosRestantes' => $pedido->pagoPendiente->segundosRestantes(),
                    'FechaCreacion' => $pedido->pagoPendiente->FechaCreacion?->format('Y-m-d H:i:s'),
                ];
            }

            // ============================================================
            // 🔥 DETECTAR SI ES REAPERTURA (ya tuvo cobro anterior)
            // ============================================================
            $cobroAnterior = \App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraMovimiento::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                ->whereIn('Tipo', ['CARGO', 'CARGO_REAPERTURA'])
                ->sum('Monto');

            $totalCobradoOriginal = abs((float) $cobroAnterior);
            $esReapertura = $totalCobradoOriginal > 0;
            $montoACobrar = $esReapertura
                ? round((float) $totalGeneral - $totalCobradoOriginal, 2)
                : (float) $totalGeneral;

            $billetera = $this->getBilleteraActivaDelOperador();
            $tieneBilleteraActiva = $billetera !== null;

            $billeteraInfo = null;
            if ($tieneBilleteraActiva) {
                $saldoActual = (float) $billetera->SaldoActual;
                $saldoSuficiente = $montoACobrar > 0 && $saldoActual >= $montoACobrar;

                $billeteraInfo = [
                    'IdBilletera' => $billetera->IdBilletera,
                    'SaldoActual' => $saldoActual,
                    'SaldoFormateado' => number_format($saldoActual, 2, ',', '.'),

                    // 🔥 Totales del pedido
                    'TotalPedido' => (float) $totalGeneral,
                    'YaCobrado' => $totalCobradoOriginal,
                    'MontoACobrar' => $montoACobrar,
                    'EsReapertura' => $esReapertura,

                    // 🔥 Comparación contra el monto a cobrar (diferencia), no contra el total
                    'SaldoSuficiente' => $saldoSuficiente,
                    'Faltante' => $saldoSuficiente ? 0 : round($montoACobrar - $saldoActual, 2),
                    'SaldoDespues' => $saldoSuficiente ? round($saldoActual - $montoACobrar, 2) : null,
                    'SaldoDespuesFormateado' => $saldoSuficiente
                        ? number_format($saldoActual - $montoACobrar, 2, ',', '.')
                        : null,
                ];
            }

            $esCiudad = $this->operadorEsCiudad();
            $tipoEntregaActual = $pedido->TipoEntrega ?: 'envio';

            if (!$esCiudad) {
                $tipoEntregaActual = 'envio';
            }

            $costoEnvioActual = 0.0;
            $esGratisActual   = null;
            $fechaEntregaActual = $pedido->FechaEntrega;

            $sucursalesEntregaOp = [];
            if ($esCiudad && $idIdentificador) {
                $sucursalesEntregaOp = \App\Models\Operacion\Pedidos\ClientesMayoristas\SucursalEntrega::porContexto()
                    ->where('IdOperador', $operadorId)
                    ->activas()
                    ->get()
                    ->map(function($s) use ($clienteId, $sucursalId, $idIdentificador) {
                        return [
                            'IdSucursalEntrega' => $s->IdSucursalEntrega,
                            'Nombre'            => $s->Nombre,
                            'Direccion'         => $s->Direccion,
                            'Precio'            => PedidoClienteCobroEnvio::montoDe($clienteId, $sucursalId, $idIdentificador, $s->IdSucursalEntrega),
                            'DiasGratis'        => PedidoClienteEnvioGratis::diasGratisDe($clienteId, $sucursalId, $idIdentificador, $s->IdSucursalEntrega),
                        ];
                    });
            }

            $idSucursalEntregaActual = $pedido->IdSucursalEntrega;

            if ($esCiudad && $tipoEntregaActual !== 'recojo_fabrica' && $idIdentificador) {
                $sucursalSeleccionada = $idSucursalEntregaActual ?: ($sucursalesEntregaOp[0]['IdSucursalEntrega'] ?? null);

                if ($sucursalSeleccionada) {
                    if ($fechaEntregaActual) {
                        $esGratisActual = PedidoClienteEnvioGratis::esFechaGratis(
                            $clienteId, $sucursalId, (int) $idIdentificador, $sucursalSeleccionada, $fechaEntregaActual
                        );
                        if (!$esGratisActual) {
                            $costoEnvioActual = PedidoClienteCobroEnvio::montoDe(
                                $clienteId, $sucursalId, (int) $idIdentificador, $sucursalSeleccionada
                            );
                        }
                    } else {
                        $costoEnvioActual = PedidoClienteCobroEnvio::montoDe(
                            $clienteId, $sucursalId, (int) $idIdentificador, $sucursalSeleccionada
                        );
                    }
                }
            }

            return Inertia::render('Operacion/ClientesMayoristas/PedidosClientes/Review', [
                'pedido' => $pedido,
                'detallesAgrupados' => $detallesAgrupados,
                'clienteNombre' => $cliente->Nombre ?? 'Sin cliente',
                'sucursalNombre' => $sucursal->Nombre ?? 'Sin sucursal',
                'operadorNombre' => $operador->nombre ?? 'Sin operador',
                'totalGeneral' => $totalGeneral,
                'idIdentificador' => (int) $idIdentificador,
                'grupoCliente' => [
                    'IdGrupoCliente' => $grupoCliente->IdGrupoCliente,
                    'Nombre' => $grupoCliente->Nombre,
                ],
                'progresoGrupos' => $progresoGrupos,
                'cumpleMinimos' => $cumpleMinimos,
                'productosSinMinimo' => $productosSinMinimo,
                'contenedoresIncompletos' => $contenedoresIncompletos,
                'tieneContenedoresIncompletos' => $tieneContenedoresIncompletos,
                'tipoPrecio' => $pedido->TipoPrecio,
                'subclientes' => $subclientes,
                'horaLimite' => $horaLimite ? $horaLimite->Hora : null,
                'horaLimiteFormateada' => $horaLimite ? $horaLimite->HoraFormateada : null,
                'pagoPendiente' => $pagoPendiente,
                'tieneBilleteraActiva' => $tieneBilleteraActiva,
                'billeteraInfo' => $billeteraInfo,
                'esReapertura' => $esReapertura,
                'montoACobrar' => $montoACobrar,
                'totalCobradoOriginal' => $totalCobradoOriginal,
                'esCiudad' => $esCiudad,
                'sucursalesEntrega' => $sucursalesEntregaOp,
                'envioInfo' => [
                    'fecha_entrega'         => $fechaEntregaActual,
                    'tipo_entrega'          => $tipoEntregaActual,
                    'es_ciudad'             => $esCiudad,
                    'es_gratis'             => $esGratisActual,
                    'id_sucursal_entrega'   => $idSucursalEntregaActual,
                    'costo_envio_actual'    => (float) $costoEnvioActual,
                    'subtotal'              => (float) $totalGeneral,
                    'total_con_envio'       => round((float) $totalGeneral + (float) $costoEnvioActual, 2),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error en review: ' . $e->getMessage());
            return redirect()->route('operacion.pedidos-clientes.pedidos.create')
                ->with('error', 'Error al cargar la revisión: ' . $e->getMessage());
        }
    }

    // ============================================================
    // OBTENER PROGRESO
    // ============================================================
    public function getProgreso($id)
    {
        try {
            $clienteId = session('cliente_id');

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->where('ActivoInactivo', 0)
                ->first();

            if (!$pedido) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado o ya finalizado.'
                ], 404);
            }

            $grupoCliente = $this->getGrupoDelOperador();
            if (!$grupoCliente) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tu usuario no tiene un Grupo de Clientes asignado.'
                ], 400);
            }

            $progreso = $this->calcularProgresoGrupos($pedido, $grupoCliente->IdGrupoCliente);
            $productosSinMinimo = $this->validarProductosDelPedidoTienenMinimo($pedido);
            $totales = $this->calcularTotales($pedido->IdPedidoCliente);

            return response()->json([
                'success' => true,
                'data' => [
                    'progresoGrupos' => $progreso,
                    'productosSinMinimo' => $productosSinMinimo,
                    'totales' => $totales,
                    'cumpleMinimos' => collect($progreso)->every(fn($item) => $item['Cumple']) && empty($productosSinMinimo),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error en getProgreso: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al calcular el progreso: ' . $e->getMessage()
            ], 500);
        }
    }

    // ============================================================
    // 🎯 FINALIZAR PEDIDO (UNIFICADO)
    // ============================================================
    public function finalizarPedido(Request $request, $idPedido)
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        $conexion = DB::connection('mysql_gestion_comercial_alimentos');

        $idempotencyKey = $request->input('IdempotencyKey');

        if (!$idempotencyKey || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $idempotencyKey)) {
            return response()->json([
                'success' => false,
                'message' => 'IdempotencyKey inválida o ausente.'
            ], 422);
        }

        $billetera = $this->getBilleteraActivaDelOperador();
        $operationType = $billetera
            ? 'finalizar_pedido_billetera'
            : 'finalizar_pedido_qr';

        $operacionExistente = $conexion
            ->table('pedidos_clientes_operaciones_idempotentes')
            ->where('IdempotencyKey', $idempotencyKey)
            ->where('OperationType', $operationType)
            ->first();

        if ($operacionExistente) {
            return response()->json(
                json_decode($operacionExistente->ResponsePayload, true)
            );
        }

        $conflicto = $conexion
            ->table('pedidos_clientes_operaciones_idempotentes')
            ->where('IdempotencyKey', $idempotencyKey)
            ->first();

        if ($conflicto) {
            return response()->json([
                'success' => false,
                'message' => 'IdempotencyKey ya usada para otra operación distinta.'
            ], 422);
        }

        try {
            $conexion->beginTransaction();

            try {
                $pedido = PedidoCliente::where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->where('IdOperador', $operadorId)
                    ->where('IdPedidoCliente', $idPedido)
                    ->lockForUpdate()
                    ->first();

                if (!$pedido) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Pedido no encontrado o no tienes permiso.'
                    ], 404);
                }

                if (!in_array($pedido->EstadoPedido, ['Borrador', 'Esperando Pago'])) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'El pedido no puede finalizarse en su estado actual (' . $pedido->EstadoPedido . ').'
                    ], 422);
                }

                $grupoParaLimite = $this->getGrupoDelOperador();
                if ($grupoParaLimite) {
                    $limite = $this->obtenerLimitePendientesDelGrupo($grupoParaLimite);
                    if ($limite > 0) {
                        $cantidadPendientes = PedidoCliente::porContexto()
                            ->where('IdSucursal', $sucursalId)
                            ->where('IdOperador', $operadorId)
                            ->whereRaw('TRIM(EstadoPedido) = ?', ['Pendiente'])
                            ->lockForUpdate()
                            ->count();

                        if ($cantidadPendientes >= $limite) {
                            $conexion->rollBack();
                            return response()->json([
                                'success' => false,
                                'message' => $this->mensajeLimitePendientes($cantidadPendientes, $limite),
                                'codigo'  => 'LIMITE_PENDIENTES',
                            ], 422);
                        }
                    }
                }

                $grupoCliente = $this->getGrupoDelOperador();
                if (!$grupoCliente) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Tu usuario no tiene un Grupo de Clientes asignado.'
                    ], 400);
                }

                $totalDetalles = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)->count();
                if ($totalDetalles === 0) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'El pedido no tiene productos.'
                    ], 422);
                }

                $productosSinMinimo = $this->validarProductosDelPedidoTienenMinimo($pedido);
                if (!empty($productosSinMinimo)) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Algunos productos ya no tienen mínimo configurado.',
                        'errores' => array_map(fn($p) => "• {$p['Codigo']} - {$p['Descripcion']}", $productosSinMinimo),
                    ], 422);
                }

                $progresoGrupos = $this->calcularProgresoGrupos($pedido, $grupoCliente->IdGrupoCliente);
                $gruposQueNoCumplen = collect($progresoGrupos)->filter(fn($item) => !$item['Cumple']);

                if ($gruposQueNoCumplen->isNotEmpty()) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'No se puede finalizar. Faltan mínimos.',
                        'errores' => $gruposQueNoCumplen->map(fn($item) => "• {$item['NombreGrupo']}: faltan {$item['Falta']} und")->toArray(),
                    ], 422);
                }

                // ============================================================
                // ✅ VALIDACIÓN: Todos los contenedores deben estar llenos
                // ============================================================
                $detallesPorContenedor = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                    ->get()
                    ->groupBy('OrdenContenedor');

                $contenedoresIncompletos = [];

                foreach ($detallesPorContenedor as $orden => $items) {
                    $primerItem = $items->first();
                    $contenedor = Contenedor::find($primerItem->IdContenedor);

                    if (!$contenedor) continue;

                    $totalUnidades = (float) $items->sum('Cantidad');
                    $capacidad = (float) $contenedor->CapacidadTotal;

                    if ($totalUnidades != $capacidad) {
                        $contenedoresIncompletos[] = [
                            'Codigo' => $contenedor->Codigo,
                            'Capacidad' => $capacidad,
                            'Actual' => $totalUnidades,
                            'Faltante' => round($capacidad - $totalUnidades, 2),
                        ];
                    }
                }

                if (!empty($contenedoresIncompletos)) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'No se puede finalizar. Hay contenedores incompletos.',
                        'errores' => array_map(
                            fn($c) => "• Contenedor {$c['Codigo']}: tiene {$c['Actual']} und de {$c['Capacidad']} und (faltan {$c['Faltante']} und)",
                            $contenedoresIncompletos
                        ),
                    ], 422);
                }

                // ============================================================
                // ✅ TipoEntrega + costo envío + Sucursal Entrega
                // ============================================================
                $fechaEntrega    = $request->input('FechaEntrega');
                $idIdentificador = $this->getIdIdentificadorOperador();
                $esCiudad        = $this->operadorEsCiudad();
                $idSucursalEntrega = $request->input('IdSucursalEntrega') ? (int) $request->input('IdSucursalEntrega') : null;
                $tipoEntrega = $request->input('TipoEntrega', 'envio');
                if (!in_array($tipoEntrega, ['envio', 'recojo_fabrica'])) {
                    $tipoEntrega = 'envio';
                }

                if (!$esCiudad) {
                    $tipoEntrega = 'envio';
                    $idSucursalEntrega = null;
                }

                $esGratis   = false;
                $costoEnvio = 0.0;

                if ($esCiudad && $tipoEntrega !== 'recojo_fabrica' && $idIdentificador) {
                    if (!$idSucursalEntrega) {
                        $conexion->rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'Debes seleccionar una sucursal de entrega.'
                        ], 422);
                    }

                    if ($fechaEntrega) {
                        $esGratis = PedidoClienteEnvioGratis::esFechaGratis(
                            $clienteId,
                            $sucursalId,
                            (int) $idIdentificador,
                            (int) $idSucursalEntrega,
                            $fechaEntrega
                        );

                        if (!$esGratis) {
                            $costoEnvio = PedidoClienteCobroEnvio::montoDe(
                                $clienteId,
                                $sucursalId,
                                (int) $idIdentificador,
                                (int) $idSucursalEntrega
                            );
                        }
                    } else {
                        $costoEnvio = PedidoClienteCobroEnvio::montoDe(
                            $clienteId,
                            $sucursalId,
                            (int) $idIdentificador,
                            (int) $idSucursalEntrega
                        );
                    }
                }

                $subtotalPedido = (float) $pedido->TotalGeneral;
                $totalGeneral   = round($subtotalPedido + $costoEnvio, 2);

                if ($totalGeneral <= 0) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'El total del pedido debe ser mayor a cero.'
                    ], 422);
                }

                $pedido->update([
                    'FechaEntrega'      => $fechaEntrega,
                    'Observaciones'     => $request->input('Observaciones'),
                    'TipoPrecio'        => $request->input('TipoPrecio', $pedido->TipoPrecio),
                    'TipoEntrega'       => $tipoEntrega,
                    'IdSucursalEntrega' => $idSucursalEntrega,
                    'CostoEnvio'        => (float) $costoEnvio,
                    'EnvioGratis'       => $esGratis ? 1 : 0,
                    'TotalGeneral'      => $totalGeneral,
                ]);

                // ============================================================
                // 🔥 FLUJO CON BILLETERA
                // ============================================================
                if ($billetera) {
                    $billeteraConLock = BilleteraOperador::where('IdBilletera', $billetera->IdBilletera)
                        ->lockForUpdate()
                        ->first();

                    // 🔥 DETECTAR SI ES REAPERTURA (ya tuvo un cobro anterior)
                    //    Sumamos CARGO y CARGO_REAPERTURA para cubrir múltiples reaperturas
                    $cobroAnterior = \App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraMovimiento::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                        ->whereIn('Tipo', ['CARGO', 'CARGO_REAPERTURA'])
                        ->sum('Monto');

                    $totalCobradoOriginal = abs((float) $cobroAnterior);
                    $esReapertura = $totalCobradoOriginal > 0;

                    $montoACobrar = (float) $totalGeneral;

                    if ($esReapertura) {
                        $montoACobrar = round((float) $totalGeneral - $totalCobradoOriginal, 2);

                        // 🔥 Solo se reabre para AUMENTAR. Si no hay diferencia positiva, error.
                        if ($montoACobrar <= 0) {
                            $conexion->rollBack();
                            return response()->json([
                                'success' => false,
                                'message' => 'El pedido reabierto debe tener un total mayor al ya cobrado. Agrega más productos antes de finalizar.',
                                'saldo_actual' => (float) $billeteraConLock->SaldoActual,
                                'total_requerido' => 0,
                                'tipo_finalizacion' => 'BILLETERA',
                                'es_reapertura' => true,
                            ], 422);
                        }
                    }

                    // ============================================================
                    // 🔥 CASO A: Reapertura → cobrar DIFERENCIA con CARGO_REAPERTURA
                    // ============================================================
                    if ($esReapertura) {
                        $saldoActual = (float) $billeteraConLock->SaldoActual;

                        if ($saldoActual < $montoACobrar) {
                            $conexion->rollBack();
                            return response()->json([
                                'success' => false,
                                'message' => sprintf(
                                    'Saldo insuficiente para el ajuste. Tienes Bs. %s y necesitas Bs. %s (diferencia del pedido).',
                                    number_format($saldoActual, 2),
                                    number_format($montoACobrar, 2)
                                ),
                                'saldo_actual' => $saldoActual,
                                'total_requerido' => $montoACobrar,
                                'faltante' => round($montoACobrar - $saldoActual, 2),
                                'tipo_finalizacion' => 'BILLETERA',
                                'es_reapertura' => true,
                            ], 422);
                        }

                        $saldoDespues = $saldoActual - $montoACobrar;

                        $movimiento = \App\Models\Operacion\Pedidos\ClientesMayoristas\BilleteraCliente\BilleteraMovimiento::create([
                            'IdBilletera' => $billeteraConLock->IdBilletera,
                            'IdOperadorPedidoCliente' => $billeteraConLock->IdOperadorPedidoCliente,
                            'IdOperador' => $billeteraConLock->IdOperador,
                            'IdCliente' => $billeteraConLock->IdCliente,
                            'IdSucursal' => $billeteraConLock->IdSucursal,
                            'Tipo' => 'CARGO_REAPERTURA',
                            'Monto' => -$montoACobrar,
                            'SaldoAntes' => $saldoActual,
                            'SaldoDespues' => $saldoDespues,
                            'IdPedidoCliente' => $pedido->IdPedidoCliente,
                            'IdMovimientoOrigen' => null,
                            'Glosa' => "Cargo por reapertura - Pedido #{$pedido->NumeroPedido} (diferencia contenedor)",
                            'Observaciones' => 'Diferencia por reapertura y corrección de contenedor',
                            'OrigenPago' => 'SISTEMA',
                            'ReferenciaPago' => null,
                            'IdOperadorInserta' => $operadorId,
                            'FechaMovimiento' => now(),
                            'FechaCreacion' => now(),
                        ]);

                        $billeteraConLock->update([
                            'SaldoActual' => $saldoDespues,
                            'TotalConsumido' => (float) $billeteraConLock->TotalConsumido + $montoACobrar,
                            'IdOperadorActualiza' => $operadorId,
                            'FechaUltimaActualizacion' => now(),
                        ]);

                        $billeteraConLock->refresh();

                        // 🔥 En reapertura NO se genera número nuevo. Se mantiene el original.
                        $numeroFormateado = $pedido->NumeroPedido;

                        $pedido->update([
                            'EstadoPedido' => 'Pendiente',
                            'ActivoInactivo' => 1,
                            // 🔥 NO tocar 'NumeroPedido' (se mantiene el original)
                            'IdOperadorActualiza' => $operadorId,
                            'FechaActualiza' => now(),
                        ]);

                        $movimiento->update([
                            'Glosa' => "Cargo por reapertura - Pedido #{$numeroFormateado} (diferencia contenedor)"
                        ]);

                        $responseData = [
                            'success' => true,
                            'tipo_finalizacion' => 'BILLETERA',
                            'message' => "Pedido #{$numeroFormateado} ajustado. Se cobraron Bs. " . number_format($montoACobrar, 2) . " adicionales.",
                            'pedido_id' => $pedido->IdPedidoCliente,
                            'numero_pedido' => $numeroFormateado,
                            'saldo_antes' => $saldoActual,
                            'saldo_despues' => round($saldoDespues, 2),
                            'monto_descontado' => $montoACobrar,
                            'subtotal_pedido' => $subtotalPedido,
                            'costo_envio' => (float) $costoEnvio,
                            'envio_gratis' => $esGratis,
                            'tipo_entrega' => $tipoEntrega,
                            'es_reapertura' => true,
                            'cobro_anterior' => $totalCobradoOriginal,
                        ];

                        $conexion->table('pedidos_clientes_operaciones_idempotentes')->insert([
                            'IdempotencyKey' => $idempotencyKey,
                            'IdPedidoCliente' => $pedido->IdPedidoCliente,
                            'OperationType' => $operationType,
                            'ResponsePayload' => json_encode($responseData),
                            'IdOperador' => $operadorId,
                            'CreatedAt' => now(),
                        ]);

                        $conexion->commit();
                        $this->invalidarCacheBilletera($operadorId);
                        $this->dispararNotificacionPedido($pedido);
                        return response()->json($responseData);
                    }

                    // ============================================================
                    // 🔥 CASO B: Pedido NUEVO (no reapertura) → flujo normal con CARGO
                    // ============================================================
                    $saldoActual = (float) $billeteraConLock->SaldoActual;

                    if ($saldoActual < $montoACobrar) {
                        $conexion->rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => sprintf(
                                'Saldo insuficiente. Tienes Bs. %s y necesitas Bs. %s.',
                                number_format($saldoActual, 2),
                                number_format($montoACobrar, 2)
                            ),
                            'saldo_actual' => $saldoActual,
                            'total_requerido' => $montoACobrar,
                            'faltante' => round($montoACobrar - $saldoActual, 2),
                            'tipo_finalizacion' => 'BILLETERA',
                        ], 422);
                    }

                    $movimiento = $billeteraConLock->descontarSaldo(
                        $montoACobrar,
                        $pedido->IdPedidoCliente,
                        "Pedido Borrador #{$pedido->IdPedidoCliente}",
                        $operadorId
                    );

                    $numeroFormateado = $this->numeroPedidoService->obtenerSiguiente(
                        $pedido->IdCliente,
                        $pedido->IdSucursal
                    );

                    $pedido->update([
                        'EstadoPedido' => 'Pendiente',
                        'ActivoInactivo' => 1,
                        'NumeroPedido' => $numeroFormateado,
                        'IdOperadorActualiza' => $operadorId,
                        'FechaActualiza' => now(),
                    ]);

                    $movimiento->update(['Glosa' => "Pedido #{$numeroFormateado}"]);

                    $responseData = [
                        'success' => true,
                        'tipo_finalizacion' => 'BILLETERA',
                        'message' => "Pedido #{$numeroFormateado} finalizado. Se descontaron Bs. " . number_format($montoACobrar, 2),
                        'pedido_id' => $pedido->IdPedidoCliente,
                        'numero_pedido' => $numeroFormateado,
                        'saldo_antes' => $saldoActual,
                        'saldo_despues' => round($saldoActual - $montoACobrar, 2),
                        'monto_descontado' => $montoACobrar,
                        'subtotal_pedido' => $subtotalPedido,
                        'costo_envio' => (float) $costoEnvio,
                        'envio_gratis' => $esGratis,
                        'tipo_entrega' => $tipoEntrega,
                    ];

                    $conexion->table('pedidos_clientes_operaciones_idempotentes')->insert([
                        'IdempotencyKey' => $idempotencyKey,
                        'IdPedidoCliente' => $pedido->IdPedidoCliente,
                        'OperationType' => $operationType,
                        'ResponsePayload' => json_encode($responseData),
                        'IdOperador' => $operadorId,
                        'CreatedAt' => now(),
                    ]);

                    $conexion->commit();
                    $this->invalidarCacheBilletera($operadorId);
                    $this->dispararNotificacionPedido($pedido);
                    return response()->json($responseData);
                }

                // ============================================================
                // 🔥 FLUJO SIN BILLETERA (QR)
                // ============================================================
                $pagoAnterior = PedidoClientePago::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                    ->where('Estado', 'PENDIENTE')
                    ->first();

                if ($pagoAnterior) {
                    try {
                        $credencialAnterior = $pagoAnterior->credencial;
                        if ($credencialAnterior) {
                            $serviceAnterior = BancoFactory::desdeCredencial($credencialAnterior);
                            $serviceAnterior->anularQR($pagoAnterior->QrId);
                        }
                    } catch (\Exception $e) {
                        Log::warning('No se pudo anular QR anterior', ['error' => $e->getMessage()]);
                    }

                    $pagoAnterior->update([
                        'Estado' => 'ANULADO',
                        'FechaAnulacion' => now(),
                        'FechaUltimaActualizacion' => now(),
                    ]);
                }

                $codigoBanco = $request->input('CodigoBanco');

                $queryCredencial = BancoCredencial::porCliente($clienteId)
                    ->where('ActivoInactivo', 1);

                if ($codigoBanco) {
                    $queryCredencial->porBanco($codigoBanco);
                }

                $credencial = $queryCredencial->first();

                if (!$credencial) {
                    $conexion->rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'No hay credencial activa del banco. Contacta al administrador.'
                    ], 400);
                }

                $nombreOperador = $this->getNombreOperador();
                $fechaPedido = $pedido->FechaPedido ? Carbon::parse($pedido->FechaPedido) : now();
                $fechaFormateada = $fechaPedido->format('d/m/y');
                $prefijo = "Pedido {$fechaFormateada}";

                if (!empty($nombreOperador) && $nombreOperador !== 'Sin nombre') {
                    $glosa = "{$prefijo} - {$nombreOperador}";
                } else {
                    $glosa = $prefijo;
                }

                if (mb_strlen($glosa) > 60) {
                    $glosa = mb_substr($glosa, 0, 57) . '...';
                }

                $service = BancoFactory::desdeCredencial($credencial);

                $transactionId = sprintf(
                    'PED-%d-%d-%s',
                    $pedido->IdPedidoCliente,
                    $operadorId,
                    strtoupper(substr(uniqid(), -6))
                );

                $qr = $service->generarQR(
                    $transactionId,
                    (float) $totalGeneral,
                    $glosa,
                    'BOB',
                    null,
                    $credencial->BranchCode,
                    true,
                    false
                );

                $pago = PedidoClientePago::create([
                    'IdPedidoCliente' => $pedido->IdPedidoCliente,
                    'IdCliente' => $clienteId,
                    'IdSucursal' => $sucursalId,
                    'IdOperador' => $operadorId,
                    'IdCredencial' => $credencial->IdCredencial,
                    'QrId' => $qr->qrId,
                    'TransactionId' => $transactionId,
                    'BranchCode' => $credencial->BranchCode,
                    'CodigoBanco' => $credencial->CodigoBanco,
                    'Moneda' => 'BOB',
                    'Monto' => $totalGeneral,
                    'Descripcion' => $glosa,
                    'FechaVencimiento' => date('Y-m-d'),
                    'Estado' => 'PENDIENTE',
                    'FechaCreacion' => now(),
                    'DatosGeneracion' => $qr->respuestaCompleta,
                ]);

                $pedido->update([
                    'EstadoPedido' => 'Esperando Pago',
                    'IdOperadorActualiza' => $operadorId,
                    'FechaActualiza' => now(),
                ]);

                $responseData = [
                    'success' => true,
                    'tipo_finalizacion' => 'QR',
                    'message' => 'QR generado. Esperando pago.',
                    'qr' => [
                        'IdPagoPedido' => $pago->IdPagoPedido,
                        'QrId' => $qr->qrId,
                        'QrImage' => $qr->qrImage,
                        'Monto' => (float) $totalGeneral,
                        'Descripcion' => $glosa,
                        'ExpiraEnSegundos' => 900,
                        'CodigoBanco' => $credencial->CodigoBanco,
                    ],
                    'pedido_id' => $pedido->IdPedidoCliente,
                    'subtotal_pedido' => $subtotalPedido,
                    'costo_envio' => (float) $costoEnvio,
                    'envio_gratis' => $esGratis,
                    'tipo_entrega' => $tipoEntrega,
                ];

                $conexion->table('pedidos_clientes_operaciones_idempotentes')->insert([
                    'IdempotencyKey' => $idempotencyKey,
                    'IdPedidoCliente' => $pedido->IdPedidoCliente,
                    'OperationType' => $operationType,
                    'ResponsePayload' => json_encode($responseData),
                    'IdOperador' => $operadorId,
                    'CreatedAt' => now(),
                ]);

                $conexion->commit();
                
                return response()->json($responseData);

            } catch (\Exception $e) {
                $conexion->rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Error al finalizar pedido', [
                'IdPedidoCliente' => $idPedido,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al finalizar: ' . $e->getMessage(),
            ], 500);
        }
    }
    // ============================================================
    // 🔓 VISTA: Reabrir Pedidos (Admin)
    //    Lista los pedidos reabribles del cliente + sucursal logueados,
    //    agrupados por operador, separados en tabs Ciudad / Provincia.
    // ============================================================
    public function reabrirPedidoVista(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');

        if (!$clienteId || !$sucursalId) {
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', 'Tu sesión expiró. Por favor, vuelve a iniciar sesión.');
        }

        $tab = $request->input('tab', 'ciudad');
        if (!in_array($tab, ['ciudad', 'provincia'])) {
            $tab = 'ciudad';
        }

        $busqueda = trim((string) $request->input('buscar', ''));

        // ============================================================
        // 🔥 Query base: pedidos reabribles de ESTE cliente + sucursal
        // ============================================================
        $query = PedidoCliente::porContexto()
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->whereIn('EstadoPedido', ['Pendiente', 'Esperando Pago'])
            ->where('ActivoInactivo', 1)
            ->with(['cliente', 'sucursal']);

        if ($busqueda !== '') {
            $query->where(function ($q) use ($busqueda) {
                $q->where('NumeroPedido', 'like', "%{$busqueda}%")
                ->orWhere('Observaciones', 'like', "%{$busqueda}%");
            });
        }

        $pedidos = $query->orderByDesc('IdPedidoCliente')->get();

        // ============================================================
        // 🔥 Calcular es_ciudad / es_provincia + contenedores incompletos
        // ============================================================
        $pedidos->transform(function ($pedido) use ($clienteId, $sucursalId) {
            // Asignación del operador para esta sucursal
            $asignacion = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('operacion_pedidos_operadores_clientes as opc')
                ->join('todos_operador_sucursaldb as osdb', 'osdb.IdSucursalDB', '=', 'opc.IdSucursalDB')
                ->where('opc.IdOperador', $pedido->IdOperador)
                ->where('opc.IdCliente', $clienteId)
                ->where('osdb.IdSucursal', $sucursalId)
                ->first(['opc.Ciudad', 'opc.Provincia']);

            $pedido->es_ciudad    = $asignacion ? (bool) $asignacion->Ciudad : false;
            $pedido->es_provincia = $asignacion ? (bool) $asignacion->Provincia : false;

            // Contenedores incompletos
            $detallesPorContenedor = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                ->get()
                ->groupBy('OrdenContenedor');

            $contenedoresIncompletos = [];
            foreach ($detallesPorContenedor as $orden => $items) {
                $primerItem = $items->first();
                $contenedor = Contenedor::find($primerItem->IdContenedor);
                if (!$contenedor) continue;

                $totalUnidades = (float) $items->sum('Cantidad');
                $capacidad = (float) $contenedor->CapacidadTotal;

                if ($totalUnidades != $capacidad) {
                    $contenedoresIncompletos[] = [
                        'Codigo' => $contenedor->Codigo,
                        'Capacidad' => $capacidad,
                        'Actual' => $totalUnidades,
                        'Faltante' => round($capacidad - $totalUnidades, 2),
                    ];
                }
            }

            $pedido->contenedores_incompletos = $contenedoresIncompletos;
            $pedido->tiene_contenedores_incompletos = !empty($contenedoresIncompletos);

            return $pedido;
        });

        // ============================================================
        // 🔥 Separar por tab (Ciudad / Provincia)
        // ============================================================
        $pedidosCiudad    = $pedidos->filter(fn($p) => $p->es_ciudad && !$p->es_provincia)->values();
        $pedidosProvincia = $pedidos->filter(fn($p) => $p->es_provincia && !$p->es_ciudad)->values();

        // Si un operador tiene ambas (raro), lo ponemos en Provincia
        $pedidosAmbos = $pedidos->filter(fn($p) => $p->es_ciudad && $p->es_provincia)->values();
        $pedidosProvincia = $pedidosProvincia->merge($pedidosAmbos)->values();

        // ============================================================
        // 🔥 Nombres de operadores en un solo query
        // ============================================================
        $idsOperadores = $pedidos->pluck('IdOperador')->unique()->values()->toArray();

        $nombresOperadores = [];
        if (!empty($idsOperadores)) {
            $nombresOperadores = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->whereIn('o.IdOperador', $idsOperadores)
                ->pluck('i.Nombre', 'o.IdOperador')
                ->toArray();
        }

        // ============================================================
        // 🔥 Agrupar por operador
        // ============================================================
        $agruparPorOperador = function ($pedidosCollection) use ($nombresOperadores) {
            return $pedidosCollection
                ->groupBy('IdOperador')
                ->map(function ($grupo, $idOperador) use ($nombresOperadores) {
                    $operadorNombre = $nombresOperadores[$idOperador] ?? 'Operador #' . $idOperador;

                    return [
                        'IdOperador' => $idOperador,
                        'NombreOperador' => $operadorNombre,
                        'TotalPedidos' => $grupo->count(),
                        'TotalConIncompletos' => $grupo->filter(fn($p) => $p->tiene_contenedores_incompletos)->count(),
                        'TotalGeneral' => round($grupo->sum('TotalGeneral'), 2),
                        'Pedidos' => $grupo->values()->map(function ($p) {
                            return [
                                'IdPedidoCliente' => $p->IdPedidoCliente,
                                'NumeroPedido' => $p->NumeroPedido,
                                'EstadoPedido' => $p->EstadoPedido,
                                'FechaPedido' => $p->FechaPedido?->format('Y-m-d H:i:s'),
                                'TotalGeneral' => (float) $p->TotalGeneral,
                                'TotalUnidades' => (float) $p->TotalUnidades,
                                'TotalContenedores' => (int) $p->TotalContenedores,
                                'TieneIncompletos' => $p->tiene_contenedores_incompletos,
                                'ContenedoresIncompletos' => $p->contenedores_incompletos,
                                'Sucursal' => $p->sucursal ? $p->sucursal->Nombre : null,
                                'Cliente' => $p->cliente ? $p->cliente->Nombre : null,
                            ];
                        }),
                    ];
                })
                ->values();
        };

        $gruposCiudad    = $agruparPorOperador($pedidosCiudad);
        $gruposProvincia = $agruparPorOperador($pedidosProvincia);

        return Inertia::render('Operacion/ClientesMayoristas/PedidosClientes/ReabrirPedido', [
            'tabInicial'      => $tab,
            'busqueda'        => $busqueda,
            'gruposCiudad'    => $gruposCiudad,
            'gruposProvincia' => $gruposProvincia,
            'totales'         => [
                'ciudad'    => [
                    'pedidos'     => $pedidosCiudad->count(),
                    'operadores'  => $gruposCiudad->count(),
                    'incompletos' => $pedidosCiudad->filter(fn($p) => $p->tiene_contenedores_incompletos)->count(),
                ],
                'provincia' => [
                    'pedidos'     => $pedidosProvincia->count(),
                    'operadores'  => $gruposProvincia->count(),
                    'incompletos' => $pedidosProvincia->filter(fn($p) => $p->tiene_contenedores_incompletos)->count(),
                ],
            ],
        ]);
    }
    // ============================================================
    // 🔓 REABRIR PEDIDO (Admin)
    // ============================================================
    public function reabrirPedido(Request $request, $idPedido)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        $conexion = DB::connection('mysql_gestion_comercial_alimentos');

        try {
            $conexion->beginTransaction();

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->where('IdPedidoCliente', $idPedido)
                ->lockForUpdate()
                ->first();

            if (!$pedido) {
                $conexion->rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado o no tienes permiso.'
                ], 404);
            }

            if (!in_array($pedido->EstadoPedido, ['Pendiente', 'Esperando Pago'])) {
                $conexion->rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Solo se pueden reabrir pedidos en estado Pendiente o Esperando Pago. Estado actual: ' . $pedido->EstadoPedido
                ], 422);
            }

            if ($pedido->ActivoInactivo == 0) {
                $conexion->rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Este pedido ya está reabierto (Borrador).'
                ], 422);
            }

            // 🔥 Verificar si el pedido fue pagado por QR (no billetera)
            $pagoQR = \App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClientePago::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                ->where('Estado', 'PAGADO')
                ->exists();

            if ($pagoQR) {
                $conexion->rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No se pueden reabrir pedidos pagados por QR. Solo pedidos pagados con billetera.'
                ], 422);
            }

            $estadoAnterior     = $pedido->EstadoPedido;
            $totalOriginal      = (float) $pedido->TotalGeneral;
            $numeroPedido       = $pedido->NumeroPedido;
            $idOperadorOriginal = $pedido->IdOperador;

            $pedido->update([
                'EstadoPedido'         => 'Borrador',
                'ActivoInactivo'       => 0,
                'IdOperadorActualiza'  => $operadorId,
                'FechaActualiza'       => now(),
            ]);

            try {
                \App\Models\Operacion\Pedidos\ClientesMayoristas\HistorialPedido::create([
                    'IdPedidoCliente' => $pedido->IdPedidoCliente,
                    'EstadoAnterior'  => $estadoAnterior,
                    'EstadoNuevo'     => 'Borrador',
                    'Observacion'     => "Pedido reabierto por admin (operador original: #{$idOperadorOriginal}) para corregir contenedores. Total original: Bs. {$totalOriginal}",
                    'IdOperador'      => $operadorId,
                    'FechaCambio'     => now(),
                ]);
            } catch (\Exception $e) {
                Log::warning('No se pudo registrar historial de reapertura', [
                    'IdPedidoCliente' => $pedido->IdPedidoCliente,
                    'error' => $e->getMessage(),
                ]);
            }

            $conexion->commit();

            return response()->json([
                'success'        => true,
                'message'        => "Pedido #{$numeroPedido} reabierto. El operador #{$idOperadorOriginal} podrá editarlo en su carrito. Al finalizar se cobrará solo la diferencia.",
                'pedido_id'      => $pedido->IdPedidoCliente,
                'numero_pedido'  => $numeroPedido,
                'total_original' => $totalOriginal,
                'id_operador'    => $idOperadorOriginal,
            ]);

        } catch (\Exception $e) {
            $conexion->rollBack();
            Log::error('Error al reabrir pedido', [
                'IdPedidoCliente' => $idPedido,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al reabrir: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function generarQRPedido(Request $request, $idPedido)
    {
        return $this->finalizarPedido($request, $idPedido);
    }

    public function verificarEstadoPago($idPedido)
    {
        $clienteId = session('cliente_id');

        try {
            $pago = PedidoClientePago::where('IdPedidoCliente', $idPedido)
                ->where('IdCliente', $clienteId)
                ->latest('IdPagoPedido')
                ->first();

            if (!$pago) {
                return response()->json([
                    'success' => false,
                    'message' => 'No hay pago asociado a este pedido.',
                    'estado' => 'SIN_PAGO',
                ], 404);
            }

            if ($pago->Estado === 'PAGADO') {
                return response()->json([
                    'success' => true,
                    'estado' => 'PAGADO',
                    'monto_pagado' => (float) $pago->MontoPagado,
                    'fecha_pago' => $pago->FechaPago?->format('Y-m-d H:i:s'),
                    'datos_pago' => $pago->DatosPago,
                ]);
            }

            if ($pago->haExpirado() && $pago->Estado === 'PENDIENTE') {
                $pago->update([
                    'Estado' => 'EXPIRADO',
                    'FechaExpiracion' => now(),
                    'FechaUltimaActualizacion' => now(),
                ]);

                return response()->json([
                    'success' => true,
                    'estado' => 'EXPIRADO',
                    'message' => 'El QR ha expirado. Genera uno nuevo.',
                ]);
            }

            $cacheKey = "pago_pedido_consulta_{$pago->IdPagoPedido}";
            if (Cache::has($cacheKey)) {
                return response()->json([
                    'success' => true,
                    'estado' => $pago->Estado,
                    'segundos_restantes' => $pago->segundosRestantes(),
                ]);
            }
            Cache::put($cacheKey, true, 3);

            $credencial = $pago->credencial;
            if (!$credencial) {
                return response()->json([
                    'success' => false,
                    'message' => 'Credencial no encontrada.',
                    'estado' => 'ERROR',
                ], 500);
            }

            $service = BancoFactory::desdeCredencial($credencial);
            $estadoBanco = $service->consultarEstadoQR($pago->QrId);

            if ($estadoBanco->estaPagado()) {
                $primerPago = $estadoBanco->getPrimerPago();

                DB::beginTransaction();
                try {
                    $pago->update([
                        'Estado' => 'PAGADO',
                        'StatusQrCodeBanco' => 1,
                        'MontoPagado' => $primerPago?->amount ?? $pago->Monto,
                        'FechaPago' => now(),
                        'DatosPago' => $estadoBanco->respuestaCompleta['payment'] ?? [],
                        'FechaUltimaActualizacion' => now(),
                    ]);

                    $pedido = PedidoCliente::find($pago->IdPedidoCliente);
                    if ($pedido && $pedido->EstadoPedido === 'Esperando Pago') {
                        // 🔥 Usar el servicio de secuencias
                        $numeroFormateado = $this->numeroPedidoService->obtenerSiguiente(
                            $pedido->IdCliente,
                            $pedido->IdSucursal
                        );

                        $pedido->update([
                            'EstadoPedido' => 'Pendiente',
                            'ActivoInactivo' => 1,
                            'NumeroPedido' => $numeroFormateado,
                            'IdOperadorActualiza' => session('operador_id'),
                            'FechaActualiza' => now(),
                        ]);
                    }

                    DB::commit();

                    Log::info('✅ Pago confirmado', [
                        'IdPedidoCliente' => $pago->IdPedidoCliente,
                        'IdPagoPedido' => $pago->IdPagoPedido,
                        'Banco' => $credencial->CodigoBanco,
                    ]);

                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }

                return response()->json([
                    'success' => true,
                    'estado' => 'PAGADO',
                    'monto_pagado' => (float) $pago->MontoPagado,
                    'fecha_pago' => $pago->FechaPago?->format('Y-m-d H:i:s'),
                    'datos_pago' => $pago->DatosPago,
                ]);
            }

            if ($estadoBanco->estaAnulado()) {
                $pago->update([
                    'Estado' => 'ANULADO',
                    'StatusQrCodeBanco' => 9,
                    'FechaAnulacion' => now(),
                    'FechaUltimaActualizacion' => now(),
                ]);

                return response()->json([
                    'success' => true,
                    'estado' => 'ANULADO',
                ]);
            }

            return response()->json([
                'success' => true,
                'estado' => 'PENDIENTE',
                'segundos_restantes' => $pago->segundosRestantes(),
            ]);

        } catch (\Exception $e) {
            Log::error('Error verificando estado pago', [
                'IdPedidoCliente' => $idPedido,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al verificar: ' . $e->getMessage(),
                'estado' => 'ERROR',
            ], 500);
        }
    }

    public function cancelarQRPedido($idPedido)
    {
        $clienteId = session('cliente_id');
        $operadorId = session('operador_id');

        try {
            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $idPedido)
                ->first();

            if (!$pedido) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado.'
                ], 404);
            }

            $pago = PedidoClientePago::where('IdPedidoCliente', $pedido->IdPedidoCliente)
                ->where('Estado', 'PENDIENTE')
                ->latest('IdPagoPedido')
                ->first();

            if (!$pago) {
                return response()->json([
                    'success' => false,
                    'message' => 'No hay QR pendiente para cancelar.'
                ], 422);
            }

            try {
                $credencial = $pago->credencial;
                if ($credencial) {
                    $service = BancoFactory::desdeCredencial($credencial);
                    $service->anularQR($pago->QrId);
                }
            } catch (\Exception $e) {
                Log::warning('No se pudo anular QR en el banco', ['error' => $e->getMessage()]);
            }

            $pago->update([
                'Estado' => 'ANULADO',
                'FechaAnulacion' => now(),
                'FechaUltimaActualizacion' => now(),
            ]);

            $pedido->update([
                'EstadoPedido' => 'Borrador',
                'IdOperadorActualiza' => $operadorId,
                'FechaActualiza' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'QR cancelado correctamente.',
            ]);

        } catch (\Exception $e) {
            Log::error('Error cancelando QR', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Error al cancelar: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $clienteId = session('cliente_id');

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->with([
                    'cliente', 
                    'sucursal', 
                    'operador',
                    'detalles.producto', 
                    'detalles.contenedor',
                    'detalles.subClienteOperador.identificador',
                    'envio.transportadora.identificador',
                    'historial'             
                ])
                ->first();

            if (!$pedido) {
                return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                    ->with('error', 'El pedido no existe.');
            }

            // 🔥 VOLVEMOS AL GROUP BY POR CONTENEDOR ORIGINAL
            $detallesAgrupados = $pedido->detalles->groupBy('OrdenContenedor')->map(function($items, $orden) {
                $primerItem = $items->first();
                $contenedor = $primerItem->contenedor;
                $subtotal = $items->sum(function($item) {
                    return $item->Cantidad * $item->Precio;
                });

                $subCliente = $primerItem->subClienteOperador;
                $subClienteNombre = $subCliente
                    ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                    : null;

                return [
                    'IdContenedor' => $primerItem->IdContenedor,
                    'Codigo' => $contenedor ? $contenedor->Codigo : '-',
                    'Orden' => intval($orden),
                    'CapacidadTotal' => $contenedor ? $contenedor->CapacidadTotal : 0,
                    'SubClienteNombre' => $subClienteNombre,
                    'productos' => $items->map(function($item) {
                        return [
                            'IdProducto' => $item->IdProducto,
                            'Codigo' => $item->producto ? $item->producto->Codigo : '-',
                            'Descripcion' => $item->producto ? $item->producto->Descripcion : '-',
                            'Cantidad' => $item->Cantidad,
                            'Precio' => $item->Precio,
                            'Subtotal' => $item->Cantidad * $item->Precio,
                            'IdPedidoClienteDetalle' => $item->IdPedidoClienteDetalle,
                        ];
                    }),
                    'total_unidades' => $items->sum('Cantidad'),
                    'subtotal' => $subtotal,
                ];
            })->values();

            $totalGeneral = $pedido->detalles->sum(function($item) {
                return $item->Cantidad * $item->Precio;
            });

            return Inertia::render('Operacion/ClientesMayoristas/PedidosClientes/ShowPedido', [
                'pedido' => $pedido,
                'detallesAgrupados' => $detallesAgrupados,
                'totalGeneral' => $totalGeneral,
            ]);

        } catch (\Exception $e) {
            Log::error('Error en show: ' . $e->getMessage());
            return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                ->with('error', 'Error al cargar el pedido: ' . $e->getMessage());
        }
    }
    // ============================================================
    // VISTA: Mis Reclamos (Para el cliente)
    // ============================================================
    public function misReclamos()
    {
        $clienteId = session('cliente_id');
        $operadorId = session('operador_id');

        $reclamos = \App\Models\Operacion\Pedidos\ClientesMayoristas\Reclamo::where('IdCliente', $clienteId)
            ->whereHas('pedido', function($query) use ($operadorId) {
                $query->where('IdOperador', $operadorId);
            })
            ->with([
                'pedido.envio.transportadora.identificador', // 🔥 ACTUALIZADO
                'detalles.producto'
            ])
            ->orderBy('FechaCreacion', 'desc')
            ->get();

        // Calculamos el monto devuelto si el reclamo está reembolsado
        $reclamos->each(function ($reclamo) {
            $montoTotal = 0;
            foreach ($reclamo->detalles as $detalle) {
                $precioProducto = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('pedidos_clientes_detalle')
                    ->where('IdPedidoCliente', $reclamo->IdPedidoCliente)
                    ->where('IdProducto', $detalle->IdProducto)
                    ->value('Precio');

                if ($detalle->CantidadAprobada > 0 && $precioProducto) {
                    $montoTotal += ($detalle->CantidadAprobada * $precioProducto);
                }
            }
            $reclamo->monto_a_devolver = round($montoTotal, 2);
        });

        return Inertia::render('Operacion/ClientesMayoristas/PedidosClientes/MisReclamos', [
            'reclamos' => $reclamos,
        ]);
    }

    public function getHistorial($id)
    {
        try {
            $clienteId = session('cliente_id');

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->with(['envio.transportadora.identificador']) // 🔥 ACTUALIZADO
                ->first();

            if (!$pedido) {
                return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            }

            $historial = \App\Models\Operacion\Pedidos\ClientesMayoristas\HistorialPedido::where('IdPedidoCliente', $id)
                ->orderBy('FechaCambio', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'estado_actual' => $pedido->EstadoPedido,
                'historial' => $historial,
                'envio' => $pedido->envio,
            ]);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function getDetalles($id)
    {
        try {
            $clienteId = session('cliente_id');

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->with([
                    'detalles.producto',
                    'detalles.contenedor',
                    'detalles.subClienteOperador.identificador'
                ])
                ->first();

            if (!$pedido) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado'
                ], 404);
            }

            // 🔥 1. AGRUPAR POR CONTENEDOR (Para la vista de ShowPedido)
            $detallesAgrupados = $pedido->detalles->groupBy('OrdenContenedor')->map(function($items, $orden) {
                $primerItem = $items->first();
                $contenedor = $primerItem->contenedor;
                $subtotal = $items->sum(function($item) {
                    return $item->Cantidad * $item->Precio;
                });

                $subCliente = $primerItem->subClienteOperador;
                $subClienteNombre = $subCliente
                    ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                    : null;

                return [
                    'IdContenedor' => $primerItem->IdContenedor,
                    'Codigo' => $contenedor ? $contenedor->Codigo : '-',
                    'Orden' => intval($orden),
                    'CapacidadTotal' => $contenedor ? $contenedor->CapacidadTotal : 0,
                    'SubClienteNombre' => $subClienteNombre,
                    'productos' => $items->map(function($item) {
                        return [
                            'IdProducto' => $item->IdProducto,
                            'Codigo' => $item->producto ? $item->producto->Codigo : '-',
                            'Descripcion' => $item->producto ? $item->producto->Descripcion : '-',
                            'Cantidad' => $item->Cantidad,
                            'Precio' => $item->Precio,
                            'Subtotal' => $item->Cantidad * $item->Precio,
                            'IdPedidoClienteDetalle' => $item->IdPedidoClienteDetalle,
                        ];
                    }),
                    'total_unidades' => $items->sum('Cantidad'),
                    'subtotal' => $subtotal,
                ];
            })->values();

            // 🔥 2. AGRUPAR POR PRODUCTO (Para el modal de Reclamo)
            $productosParaReclamo = $pedido->detalles->groupBy('IdProducto')->map(function($items, $idProducto) {
                $primerItem = $items->first();
                $producto = $primerItem->producto;
                
                return [
                    'IdProducto' => $idProducto,
                    'Codigo' => $producto ? $producto->Codigo : '-',
                    'Descripcion' => $producto ? $producto->Descripcion : '-',
                    // 🔥 Sumamos todas las cantidades de todos los contenedores para este producto
                    'CantidadTotalPedida' => $items->sum('Cantidad'), 
                    'Precio' => $primerItem->Precio,
                ];
            })->values();

            return response()->json([
                'success' => true,
                'detalles' => $detallesAgrupados,
                'productos_reclamo' => $productosParaReclamo // 🔥 Nueva data agrupada
            ]);

        } catch (\Exception $e) {
            Log::error('Error en getDetalles: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al cargar los detalles: ' . $e->getMessage()
            ], 500);
        }
    }

    public function generarPdf($id)
    {
        try {
            if (ob_get_length()) {
                ob_end_clean();
            }

            $clienteId = session('cliente_id');

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->with([
                    'detalles.producto',
                    'detalles.contenedor.tipoContenedor',
                    'detalles.subClienteOperador.identificador'
                ])
                ->first();

            if (!$pedido) {
                return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                    ->with('error', 'El pedido no existe.');
            }

            $totalDetalles = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)->count();
            if ($totalDetalles === 0) {
                return redirect()->route('operacion.pedidos-clientes.pedidos.index')
                    ->with('error', 'El pedido no tiene productos.');
            }

            $empresa = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente')
                ->where('IdCliente', $clienteId)
                ->first(['Nombre', 'NIT', 'Direccion']);

            $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente_sucursal')
                ->where('IdClienteSucursal', $pedido->IdSucursal)
                ->first(['Nombre', 'NumeroSucursal', 'Direccion']);

            $operador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador')
                ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
                ->where('todos_operador.IdOperador', $pedido->IdOperador)
                ->first(['todos_identificador.Nombre as nombre']);

            $configOperador = OperadorPedidoCliente::where('IdOperador', $pedido->IdOperador)
                ->where('ActivoInactivo', 1)
                ->first();

            $destino = null;
            $tipoUbicacion = null;

            if ($configOperador) {
                $ubicaciones = [];
                if ($configOperador->Ciudad == 1) $ubicaciones[] = 'Ciudad';
                if ($configOperador->Provincia == 1) $ubicaciones[] = 'Provincia';

                $tipoUbicacion = !empty($ubicaciones) ? implode(' / ', $ubicaciones) : null;

                $destinoRaw = $configOperador->getAttribute('Destino');
                $destino = trim((string) ($destinoRaw ?? ''));
                if ($destino === '') {
                    $destino = null;
                }
            }

            // 🔥 NUEVO: Obtener el nombre de la sucursal de entrega si aplica
            $nombreSucursalEntrega = null;
            if ($pedido->IdSucursalEntrega) {
                $sucursalEntrega = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('pedidos_clientes_sucursales_entrega')
                    ->where('IdSucursalEntrega', $pedido->IdSucursalEntrega)
                    ->first(['Nombre']);
                
                if ($sucursalEntrega) {
                    $nombreSucursalEntrega = $sucursalEntrega->Nombre;
                }
            }

            // ============================================================
            // ✅ SEPARAR REJILLAS (producto único) DE CONTENEDORES NORMALES
            // ============================================================
            $detallesNormales = collect();
            $detallesRejillas = collect();

            foreach ($pedido->detalles as $detalle) {
                $contenedor = $detalle->contenedor;
                if ($contenedor && $contenedor->EsProductoUnico) {
                    $detallesRejillas->push($detalle);
                } else {
                    $detallesNormales->push($detalle);
                }
            }

            // ============================================================
            // ✅ CONTENEDORES NORMALES: agrupar por OrdenContenedor
            // ============================================================
            $detallesAgrupadosNormales = $detallesNormales
                ->groupBy('OrdenContenedor')
                ->map(function ($items, $orden) {
                    $primerItem = $items->first();
                    $contenedor = $primerItem->contenedor;

                    $totalUnidadesContenedor = $items->sum('Cantidad');
                    $subtotal = $items->sum(function ($item) {
                        return $item->Cantidad * $item->Precio;
                    });

                    $subCliente = $primerItem->subClienteOperador;
                    $subClienteNombre = $subCliente
                        ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                        : null;

                    return [
                        'OrdenContenedor' => intval($orden),
                        'IdContenedor' => $primerItem->IdContenedor,
                        'Codigo' => $contenedor ? $contenedor->Codigo : '-',
                        'CapacidadTotal' => $contenedor ? $contenedor->CapacidadTotal : 0,
                        'EsProductoUnico' => false,
                        'SubClienteNombre' => $subClienteNombre,
                        'CantidadRejillas' => 0,
                        'productos' => $items->map(function ($item) {
                            return [
                                'IdProducto' => $item->IdProducto,
                                'Codigo' => $item->producto ? $item->producto->Codigo : '-',
                                'Descripcion' => $item->producto ? $item->producto->Descripcion : '-',
                                'Cantidad' => $item->Cantidad,
                                'CantidadPorRejilla' => (float) $item->Cantidad,
                                'CantidadRejillas' => 0,
                                'Precio' => $item->Precio,
                                'Subtotal' => $item->Cantidad * $item->Precio,
                            ];
                        })->values()->toArray(),
                        'total_unidades' => $totalUnidadesContenedor,
                        'subtotal' => $subtotal,
                    ];
                })
                ->values();

            // ============================================================
            // ✅ REJILLAS: agrupar por IdContenedor + IdProducto + SubCliente
            // ============================================================
            $detallesAgrupadosRejillas = $detallesRejillas
                ->groupBy(function ($item) {
                    $subClienteId = $item->IdSubClienteOperador ?? 'sin_sub';
                    return $item->IdContenedor . '_' . $item->IdProducto . '_' . $subClienteId;
                })
                ->map(function ($items) {
                    $primerItem = $items->first();
                    $contenedor = $primerItem->contenedor;

                    $producto = $primerItem->producto;
                    $cantidadPorRejilla = (float) $primerItem->Cantidad;
                    $cantidadRejillas = $items->count();
                    $totalUnidades = $items->sum('Cantidad');
                    $precioUnitario = (float) $primerItem->Precio;
                    $subtotal = $items->sum(function ($item) {
                        return $item->Cantidad * $item->Precio;
                    });

                    $subCliente = $primerItem->subClienteOperador;
                    $subClienteNombre = $subCliente
                        ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                        : null;

                    $ordenMin = $items->min('OrdenContenedor');

                    return [
                        'OrdenContenedor' => intval($ordenMin),
                        'IdContenedor' => $primerItem->IdContenedor,
                        'Codigo' => $contenedor ? $contenedor->Codigo : '-',
                        'CapacidadTotal' => 0,
                        'EsProductoUnico' => true,
                        'SubClienteNombre' => $subClienteNombre,
                        'CantidadRejillas' => $cantidadRejillas,
                        'productos' => [[
                            'IdProducto' => $primerItem->IdProducto,
                            'Codigo' => $producto ? $producto->Codigo : '-',
                            'Descripcion' => $producto ? $producto->Descripcion : '-',
                            'Cantidad' => $totalUnidades,
                            'CantidadPorRejilla' => $cantidadPorRejilla,
                            'CantidadRejillas' => $cantidadRejillas,
                            'Precio' => $precioUnitario,
                            'Subtotal' => $subtotal,
                        ]],
                        'total_unidades' => $totalUnidades,
                        'subtotal' => $subtotal,
                    ];
                })
                ->values();

            // ============================================================
            // ✅ UNIR NORMALES + REJILLAS Y ORDENAR POR OrdenContenedor
            // ============================================================
            $detallesAgrupados = $detallesAgrupadosNormales
                ->concat($detallesAgrupadosRejillas)
                ->sortBy('OrdenContenedor')
                ->values();

            // ============================================================
            // ✅ RESUMEN POR TIPO (colapsando rejillas del mismo contenedor)
            // ============================================================
            $resumenPorTipo = $detallesAgrupados
                ->groupBy('Codigo')
                ->map(function ($items, $codigo) {
                    $esRejilla = $items->first()['EsProductoUnico'] ?? false;

                    $cantidadContenedores = $esRejilla
                        ? $items->sum(function ($item) {
                            return (int) ($item['CantidadRejillas'] ?? 1);
                        })
                        : $items->count();

                    return [
                        'Codigo' => $codigo,
                        'cantidad_contenedores' => $cantidadContenedores,
                        'es_rejilla' => $esRejilla,
                        'total_unidades' => $items->sum('total_unidades'),
                        'subtotal' => $items->sum('subtotal'),
                    ];
                })
                ->sortBy('Codigo')
                ->values();

            $totalUnidades = $pedido->detalles->sum('Cantidad');
            $totalContenedores = $detallesAgrupados->count();
            $totalGeneral = $pedido->detalles->sum(function ($item) {
                return $item->Cantidad * $item->Precio;
            });

            // 🔥 NUEVO: Sumar el envío al total general del PDF
            $totalConEnvio = $totalGeneral + (float)$pedido->CostoEnvio;

            $pdf = new \TCPDF('P', 'mm', 'LETTER', true, 'UTF-8', false);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(10, 10, 10);
            $pdf->SetAutoPageBreak(true, 12);
            $pdf->AddPage();

            $y = 8;

            // ============ HEADER ============
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 5, mb_strtoupper($empresa->Nombre ?? 'EMPRESA', 'UTF-8'), 0, 1, 'C');
            $y += 5;

            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 3.5, $sucursal->Nombre ?? '', 0, 1, 'C');
            $y += 3.5;

            if (!empty($sucursal->Direccion)) {
                $pdf->SetXY(10, $y);
                $pdf->Cell(196, 3.5, $sucursal->Direccion, 0, 1, 'C');
                $y += 3.5;
            }

            if (!empty($empresa->NIT)) {
                $pdf->SetXY(10, $y);
                $pdf->Cell(196, 3.5, "NIT: " . $empresa->NIT, 0, 1, 'C');
                $y += 3.5;
            }

            $y += 2;
            $pdf->SetDrawColor(180, 180, 180);
            $pdf->Line(10, $y, 206, $y);
            $y += 5;

            $pdf->SetFont('helvetica', 'B', 14);
            $pdf->SetTextColor(30, 60, 120);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 7, 'PEDIDO DE PRODUCTOS', 0, 1, 'C');
            $y += 7;

            $pdf->SetFont('helvetica', 'B', 11);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 5, 'N° ' . ($pedido->NumeroPedido ?? '000000'), 0, 1, 'C');
            $y += 8;

            $colIzq_label = 12;
            $colIzq_valor = 45;
            $colDer_label = 108;
            $colDer_valor = 138;
            $yInfo = $y;
            $altoFila = 5;

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colIzq_label, $yInfo);
            $pdf->Cell(33, $altoFila, 'Fecha Pedido:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($colIzq_valor, $yInfo);
            $pdf->Cell(60, $altoFila, Carbon::parse($pedido->FechaPedido)->format('d/m/Y H:i'), 0, 0, 'L');
            $yInfo += $altoFila;

            if ($pedido->FechaEntrega) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetXY($colIzq_label, $yInfo);
                $pdf->Cell(33, $altoFila, 'Fecha Entrega:', 0, 0, 'L');
                $pdf->SetFont('helvetica', '', 8);
                $pdf->SetXY($colIzq_valor, $yInfo);
                $pdf->Cell(60, $altoFila, Carbon::parse($pedido->FechaEntrega)->format('d/m/Y'), 0, 0, 'L');
                $yInfo += $altoFila;
            }

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colIzq_label, $yInfo);
            $pdf->Cell(33, $altoFila, 'Operador:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($colIzq_valor, $yInfo);
            $pdf->Cell(60, $altoFila, $operador->nombre ?? 'Sin operador', 0, 0, 'L');
            $yInfo += $altoFila;

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colIzq_label, $yInfo);
            $pdf->Cell(33, $altoFila, 'Sucursal:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($colIzq_valor, $yInfo);
            $pdf->Cell(60, $altoFila, $sucursal->Nombre ?? 'Sin sucursal', 0, 0, 'L');
            $yInfo += $altoFila;

            // ============ CABECERA DERECHA ============
            $yInfoDer = $y;

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colDer_label, $yInfoDer);
            $pdf->Cell(30, $altoFila, 'Estado:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($colDer_valor, $yInfoDer);
            $pdf->Cell(58, $altoFila, $pedido->EstadoPedido ?? 'Pendiente', 0, 0, 'L');
            $yInfoDer += $altoFila;

            // ✅ TIPO PRECIO (CF / SF EN NEGRILLA Y MAYÚSCULA)
            $tipoPrecioLabel = ($pedido->TipoPrecio === 'con_factura') ? 'CF' : 'SF';

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colDer_label, $yInfoDer);
            $pdf->Cell(30, $altoFila, 'Documento:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 8); 
            $pdf->SetXY($colDer_valor, $yInfoDer);
            $pdf->Cell(58, $altoFila, $tipoPrecioLabel, 0, 0, 'L'); 
            $yInfoDer += $altoFila;

            if (!empty($destino)) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetXY($colDer_label, $yInfoDer);
                $pdf->Cell(30, $altoFila, 'Destino:', 0, 0, 'L');
                $pdf->SetFont('helvetica', '', 8);
                $pdf->SetXY($colDer_valor, $yInfoDer);
                $pdf->Cell(68, $altoFila, $destino, 0, 0, 'L');
                $yInfoDer += $altoFila;
            }

            if (!empty($tipoUbicacion)) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetXY($colDer_label, $yInfoDer);
                $pdf->Cell(30, $altoFila, 'Tipo:', 0, 0, 'L');
                $pdf->SetFont('helvetica', '', 8);
                $pdf->SetXY($colDer_valor, $yInfoDer);
                $pdf->Cell(58, $altoFila, $tipoUbicacion, 0, 0, 'L');
                $yInfoDer += $altoFila;
            }

            // 🔥 NUEVO: TIPO DE ENTREGA
            $tipoEntregaTexto = ($pedido->TipoEntrega === 'recojo_fabrica') ? 'RECOJO EN FÁBRICA' : 'ENVÍO';
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colDer_label, $yInfoDer);
            $pdf->Cell(30, $altoFila, 'Entrega:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 8); 
            $pdf->SetXY($colDer_valor, $yInfoDer);
            $pdf->Cell(58, $altoFila, $tipoEntregaTexto, 0, 0, 'L'); 
            $yInfoDer += $altoFila;

            // 🔥 NUEVO: SUCURSAL DE ENTREGA (solo si hay)
            if ($pedido->TipoEntrega === 'envio' && $nombreSucursalEntrega) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetXY($colDer_label, $yInfoDer);
                $pdf->Cell(30, $altoFila, 'Suc. Entrega:', 0, 0, 'L');
                $pdf->SetFont('helvetica', '', 8);
                $pdf->SetXY($colDer_valor, $yInfoDer);
                $pdf->Cell(58, $altoFila, $nombreSucursalEntrega, 0, 0, 'L');
                $yInfoDer += $altoFila;
            }

            $y = max($yInfo, $yInfoDer) + 3;

            // ============ OBSERVACIONES ============
            if (!empty($pedido->Observaciones)) {
                $pdf->SetDrawColor(251, 191, 36);
                $pdf->SetFillColor(255, 251, 235);

                $pdf->SetFont('helvetica', '', 7.5);
                $alturaTexto = $pdf->getStringHeight(180, $pedido->Observaciones);
                $alturaCaja = max(12, 6 + $alturaTexto + 3);

                $pdf->RoundedRect(10, $y, 196, $alturaCaja, 1.5, '1111', 'DF');

                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetTextColor(146, 64, 14);
                $pdf->SetXY(12, $y + 2);
                $pdf->Cell(100, 4, 'OBSERVACIONES:', 0, 0, 'L');

                $pdf->SetFont('helvetica', '', 7.5);
                $pdf->SetTextColor(80, 40, 10);
                $pdf->SetXY(12, $y + 6.5);
                $pdf->MultiCell(192, 3, $pedido->Observaciones, 0, 'L');

                $y += $alturaCaja + 4;

                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetDrawColor(0, 0, 0);
                $pdf->SetFillColor(255, 255, 255);
            }

            // ============================================================
            // ✅ CABECERA TABLA CON VERIFICACIÓN DE SALTO
            // ============================================================
            if ((270 - $y) < 20) {
                $pdf->AddPage();
                $y = 15;
            }

            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->SetFillColor(240, 240, 240);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetDrawColor(180, 180, 180);

            $pdf->SetXY(10, $y);
            $pdf->Cell(8, 5, '#', 'TB', 0, 'C', 1);
            $pdf->Cell(72, 5, 'PRODUCTO', 'TB', 0, 'L', 1);
            $pdf->Cell(24, 5, 'CANTIDAD', 'TB', 0, 'C', 1);
            $pdf->Cell(30, 5, 'PRECIO UNIT.', 'TB', 0, 'C', 1);
            $pdf->Cell(62, 5, 'SUBTOTAL', 'TB', 1, 'C', 1);
            $y += 5;

            // ============ DETALLE ============
            $pdf->SetFont('helvetica', '', 7);
            $contador = 0;

            foreach ($detallesAgrupados as $index => $grupo) {
                $esRejilla = !empty($grupo['EsProductoUnico']);

                $espacioNecesario = 6 + 4 + 4.5;

                if ((270 - $y) < $espacioNecesario) {
                    $pdf->AddPage();
                    $y = 15;

                    $pdf->SetFont('helvetica', 'B', 7);
                    $pdf->SetFillColor(240, 240, 240);
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetDrawColor(180, 180, 180);

                    $pdf->SetXY(10, $y);
                    $pdf->Cell(8, 5, '#', 'TB', 0, 'C', 1);
                    $pdf->Cell(72, 5, 'PRODUCTO', 'TB', 0, 'L', 1);
                    $pdf->Cell(24, 5, 'CANTIDAD', 'TB', 0, 'C', 1);
                    $pdf->Cell(30, 5, 'PRECIO UNIT.', 'TB', 0, 'C', 1);
                    $pdf->Cell(62, 5, 'SUBTOTAL', 'TB', 1, 'C', 1);
                    $y += 5;

                    $pdf->SetFont('helvetica', '', 7);
                }

                if ($index > 0 && (270 - $y) > $espacioNecesario) {
                    $y += 3;
                }

                // ============ HEADER DEL CONTENEDOR ============
                $pdf->SetFont('helvetica', 'B', 8.5);

                if ($esRejilla) {
                    $pdf->SetFillColor(237, 233, 254);
                    $pdf->SetTextColor(88, 28, 135);
                } else {
                    $pdf->SetFillColor(225, 238, 255);
                    $pdf->SetTextColor(20, 50, 110);
                }

                $pdf->SetXY(10, $y);
                $pdf->Cell(196, 6, '', 'LTR', 1, 'L', 1);

                $pdf->SetXY(10, $y);

                if ($esRejilla) {
                    $pdf->Cell(110, 6, '  [' . $grupo['Codigo'] . ']', 'L', 0, 'L', 1);
                    $pdf->Cell(86, 6, '  ' . $grupo['CantidadRejillas'] . ' rejilla(s)   ', 'R', 1, 'R', 1);
                } else {
                    $pdf->Cell(110, 6, '  [' . $grupo['Codigo'] . ']  #' . $grupo['OrdenContenedor'], 'L', 0, 'L', 1);
                    $pdf->Cell(86, 6, 'Cap: ' . number_format($grupo['CapacidadTotal'], 0, ',', '.') . ' und   ', 'R', 1, 'R', 1);
                }
                $y += 6;

                // Subcliente
                if (!empty($grupo['SubClienteNombre'])) {
                    $pdf->SetFont('helvetica', 'I', 7);
                    $pdf->SetTextColor(80, 80, 80);
                    $pdf->SetXY(10, $y);
                    $pdf->Cell(196, 4, '  Subcliente: ' . $grupo['SubClienteNombre'], 'LR', 1, 'L', 1);
                    $y += 4;
                    $pdf->SetFont('helvetica', '', 7);
                    $pdf->SetTextColor(0, 0, 0);
                }

                // ============ FILAS ============
                $pdf->SetFont('helvetica', '', 7);
                $fill = false;

                foreach ($grupo['productos'] as $producto) {
                    if ((270 - $y) < 8) {
                        $pdf->AddPage();
                        $y = 15;

                        $pdf->SetFont('helvetica', 'B', 7);
                        $pdf->SetFillColor(240, 240, 240);
                        $pdf->SetTextColor(0, 0, 0);
                        $pdf->SetDrawColor(180, 180, 180);

                        $pdf->SetXY(10, $y);
                        $pdf->Cell(8, 5, '#', 'TB', 0, 'C', 1);
                        $pdf->Cell(72, 5, 'PRODUCTO', 'TB', 0, 'L', 1);
                        $pdf->Cell(24, 5, 'CANTIDAD', 'TB', 0, 'C', 1);
                        $pdf->Cell(30, 5, 'PRECIO UNIT.', 'TB', 0, 'C', 1);
                        $pdf->Cell(62, 5, 'SUBTOTAL', 'TB', 1, 'C', 1);
                        $y += 5;

                        $pdf->SetFont('helvetica', '', 7);
                        $fill = false;
                    }

                    $contador++;
                    $nombreProducto = $producto['Descripcion'] ?? '-';
                    if (mb_strlen($nombreProducto, 'UTF-8') > 42) {
                        $nombreProducto = mb_substr($nombreProducto, 0, 40, 'UTF-8') . '...';
                    }

                    if ($esRejilla) {
                        $nombreProducto = $nombreProducto . '  (' . $producto['CantidadRejillas'] . ' rej. x ' . number_format($producto['CantidadPorRejilla'], 0, ',', '.') . ')';
                    }

                    $pdf->SetXY(10, $y);
                    $pdf->Cell(8, 4, $contador . '.', 'LR', 0, 'C', $fill);
                    $pdf->Cell(72, 4, ' ' . $nombreProducto, 'LR', 0, 'L', $fill);
                    $pdf->Cell(24, 4, number_format($producto['Cantidad'], 0, ',', '.'), 'LR', 0, 'C', $fill);
                    $pdf->Cell(30, 4, number_format($producto['Precio'], 2, ',', '.'), 'LR', 0, 'C', $fill);
                    $pdf->Cell(62, 4, number_format($producto['Subtotal'], 2, ',', '.'), 'LR', 1, 'C', $fill);
                    $y += 4;
                    $fill = !$fill;
                }

                // ============ TOTAL DEL CONTENEDOR ============
                if ((270 - $y) < 8) {
                    $pdf->AddPage();
                    $y = 15;
                }

                $pdf->SetFont('helvetica', 'B', 7);

                if ($esRejilla) {
                    $pdf->SetFillColor(237, 233, 254);
                } else {
                    $pdf->SetFillColor(235, 245, 255);
                }

                $textoTotal = $esRejilla
                    ? 'TOTAL ' . $grupo['Codigo']
                    : 'TOTAL ' . $grupo['Codigo'] . ' #' . $grupo['OrdenContenedor'];

                $pdf->SetXY(10, $y);
                $pdf->Cell(8, 4.5, '', 'LRB', 0, 'C', 1);
                $pdf->Cell(72, 4.5, $textoTotal, 'LRB', 0, 'R', 1);
                $pdf->Cell(24, 4.5, number_format($grupo['total_unidades'], 0, ',', '.'), 'LRB', 0, 'C', 1);
                $pdf->Cell(30, 4.5, '', 'LRB', 0, 'C', 1);
                $pdf->Cell(62, 4.5, 'Bs. ' . number_format($grupo['subtotal'], 2, ',', '.'), 'LRB', 1, 'C', 1);
                $y += 4.5;
            }

            $y += 5;

            // ============ TOTALES ============
            if ((270 - $y) < 30) {
                $pdf->AddPage();
                $y = 15;
            }

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetTextColor(0, 0, 0);

            $pdf->SetXY(10, $y);
            $pdf->Cell(98, 5, 'Total Contenedores: ' . number_format($totalContenedores, 0, ',', '.'), 0, 0, 'L');
            $pdf->Cell(98, 5, 'Total Unidades: ' . number_format($totalUnidades, 0, ',', '.'), 0, 0, 'L');
            $y += 6;

            $pdf->SetDrawColor(180, 180, 180);
            $pdf->Line(10, $y, 206, $y);
            $y += 4;

            // 🔥 NUEVO: Desglose de envío
            if ($pedido->TipoEntrega === 'envio' && (float)$pedido->CostoEnvio > 0) {
                $pdf->SetFont('helvetica', 'B', 10);
                $pdf->SetTextColor(100, 100, 100);
                $pdf->SetXY(10, $y);
                $pdf->Cell(136, 7, 'SUBTOTAL PRODUCTOS', 0, 0, 'R');
                $pdf->SetXY(146, $y);
                $pdf->Cell(60, 7, 'Bs. ' . number_format($totalGeneral, 2, ',', '.'), 0, 1, 'R');
                $y += 6;

                $pdf->SetFont('helvetica', 'B', 10);
                $pdf->SetXY(10, $y);
                $pdf->Cell(136, 7, 'COSTO DE ENVÍO (' . $nombreSucursalEntrega . ')', 0, 0, 'R');
                $pdf->SetXY(146, $y);
                $pdf->Cell(60, 7, 'Bs. ' . number_format($pedido->CostoEnvio, 2, ',', '.'), 0, 1, 'R');
                $y += 8;
            }

            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->SetTextColor(20, 50, 110);
            $pdf->SetXY(10, $y);
            $pdf->Cell(136, 7, 'TOTAL GENERAL DEL PEDIDO', 0, 0, 'R');
            $pdf->SetXY(146, $y);
            // 🔥 Usamos el total que incluye el costo de envío
            $pdf->Cell(60, 7, 'Bs. ' . number_format($totalConEnvio, 2, ',', '.'), 0, 1, 'R');
            $y += 10;

            // ============ RESUMEN POR TIPO ============
            if ((270 - $y) < 30) {
                $pdf->AddPage();
                $y = 15;
            }

            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->SetTextColor(30, 60, 120);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 6, 'RESUMEN POR TIPO DE CONTENEDOR', 0, 1, 'C');
            $y += 7;

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetFillColor(240, 240, 240);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetDrawColor(180, 180, 180);

            $pdf->SetXY(10, $y);
            $pdf->Cell(90, 5, 'CONTENEDOR', 'TB', 0, 'L', 1);
            $pdf->Cell(30, 5, 'CANT.', 'TB', 0, 'C', 1);
            $pdf->Cell(30, 5, 'UNIDADES', 'TB', 0, 'C', 1);
            $pdf->Cell(46, 5, 'SUBTOTAL', 'TB', 1, 'C', 1);
            $y += 5;

            $pdf->SetFont('helvetica', '', 8);
            $fill = false;

            foreach ($resumenPorTipo as $item) {
                if ((270 - $y) < 10) {
                    $pdf->AddPage();
                    $y = 15;

                    $pdf->SetFont('helvetica', 'B', 8);
                    $pdf->SetFillColor(240, 240, 240);
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetDrawColor(180, 180, 180);

                    $pdf->SetXY(10, $y);
                    $pdf->Cell(90, 5, 'CONTENEDOR', 'TB', 0, 'L', 1);
                    $pdf->Cell(30, 5, 'CANT.', 'TB', 0, 'C', 1);
                    $pdf->Cell(30, 5, 'UNIDADES', 'TB', 0, 'C', 1);
                    $pdf->Cell(46, 5, 'SUBTOTAL', 'TB', 1, 'C', 1);
                    $y += 5;

                    $pdf->SetFont('helvetica', '', 8);
                }

                $pdf->SetXY(10, $y);
                $pdf->Cell(90, 5, '  ' . $item['Codigo'], 'LR', 0, 'L', $fill);
                $pdf->Cell(30, 5, $item['cantidad_contenedores'] . ' cont.', 'LR', 0, 'C', $fill);
                $pdf->Cell(30, 5, number_format($item['total_unidades'], 0, ',', '.') . ' und', 'LR', 0, 'C', $fill);
                $pdf->Cell(46, 5, 'Bs. ' . number_format($item['subtotal'], 2, ',', '.'), 'LR', 1, 'C', $fill);
                $y += 5;
                $fill = !$fill;
            }

            if ((270 - $y) < 10) {
                $pdf->AddPage();
                $y = 15;
            }

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetFillColor(235, 245, 255);
            $pdf->SetXY(10, $y);
            $pdf->Cell(90, 5, '  TOTAL GENERAL', 'LRB', 0, 'R', 1);
            $pdf->Cell(30, 5, $totalContenedores . ' cont.', 'LRB', 0, 'C', 1);
            $pdf->Cell(30, 5, number_format($totalUnidades, 0, ',', '.') . ' und', 'LRB', 0, 'C', 1);
            $pdf->Cell(46, 5, 'Bs. ' . number_format($totalGeneral, 2, ',', '.'), 'LRB', 1, 'C', 1);
            $y += 10;

            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetFillColor(255, 255, 255);

            $y += 5;

            // ============ RESUMEN POR PRODUCTO ============
            $productosPedido = [];
            foreach ($pedido->detalles as $det) {
                $idProd = $det->IdProducto;
                if (!isset($productosPedido[$idProd])) {
                    $productosPedido[$idProd] = [
                        'nombre' => $det->producto->Descripcion ?? 'Sin nombre',
                        'cantidad' => 0,
                        'orden' => $det->producto->OrdenInformes ?? 0,
                    ];
                }
                $productosPedido[$idProd]['cantidad'] += floatval($det->Cantidad);
            }

            uasort($productosPedido, function ($a, $b) {
                return $a['orden'] <=> $b['orden'];
            });

            $productosPedido = array_values($productosPedido);
            $cantidadProductos = count($productosPedido);

            if ($cantidadProductos > 0) {
                $alturaMinima = 24;

                if ((270 - $y) < $alturaMinima) {
                    $pdf->AddPage();
                    $y = 15;
                }

                $pdf->SetFont('helvetica', 'B', 9);
                $pdf->SetTextColor(30, 60, 120);
                $pdf->SetXY(10, $y);
                $pdf->Cell(196, 6, 'RESUMEN DE PRODUCTOS DEL PEDIDO', 0, 1, 'C');
                $y += 7;

                $anchoNum = 10;
                $anchoProducto = 156;
                $anchoCantidad = 30;

                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetFillColor(217, 225, 242);
                $pdf->SetTextColor(26, 35, 126);
                $pdf->SetDrawColor(120, 120, 120);
                $pdf->SetLineWidth(0.2);

                $pdf->SetXY(10, $y);
                $pdf->Cell($anchoNum, 6, '#', 1, 0, 'C', 1);
                $pdf->Cell($anchoProducto, 6, 'PRODUCTO', 1, 0, 'L', 1);
                $pdf->Cell($anchoCantidad, 6, 'CANTIDAD', 1, 1, 'C', 1);
                $y += 6;

                $pdf->SetFont('helvetica', '', 7.5);
                $pdf->SetTextColor(40, 40, 40);

                $sumaTotal = 0;
                $contadorProd = 0;
                $alturaFila = 5;

                foreach ($productosPedido as $prod) {
                    if ((270 - $y) < ($alturaFila + 8)) {
                        $pdf->AddPage();
                        $y = 15;

                        $pdf->SetFont('helvetica', 'B', 9);
                        $pdf->SetTextColor(30, 60, 120);
                        $pdf->SetXY(10, $y);
                        $pdf->Cell(196, 6, 'RESUMEN DE PRODUCTOS DEL PEDIDO (continuación)', 0, 1, 'C');
                        $y += 7;

                        $pdf->SetFont('helvetica', 'B', 8);
                        $pdf->SetFillColor(217, 225, 242);
                        $pdf->SetTextColor(26, 35, 126);
                        $pdf->SetDrawColor(120, 120, 120);
                        $pdf->SetXY(10, $y);
                        $pdf->Cell($anchoNum, 6, '#', 1, 0, 'C', 1);
                        $pdf->Cell($anchoProducto, 6, 'PRODUCTO', 1, 0, 'L', 1);
                        $pdf->Cell($anchoCantidad, 6, 'CANTIDAD', 1, 1, 'C', 1);
                        $y += 6;

                        $pdf->SetFont('helvetica', '', 7.5);
                        $pdf->SetTextColor(40, 40, 40);
                    }

                    $contadorProd++;

                    $nombre = $prod['nombre'];
                    if (mb_strlen($nombre, 'UTF-8') > 90) {
                        $nombre = mb_substr($nombre, 0, 87, 'UTF-8') . '...';
                    }

                    $pdf->SetXY(10, $y);
                    $pdf->Cell($anchoNum, $alturaFila, $contadorProd, 1, 0, 'C', 0);
                    $pdf->Cell($anchoProducto, $alturaFila, ' ' . $nombre, 1, 0, 'L', 0);
                    $pdf->Cell($anchoCantidad, $alturaFila, number_format($prod['cantidad'], 2, ',', '.'), 1, 1, 'C', 0);

                    $sumaTotal += $prod['cantidad'];
                    $y += $alturaFila;
                }

                if ((270 - $y) < 8) {
                    $pdf->AddPage();
                    $y = 15;
                }

                $pdf->SetFont('helvetica', 'B', 8.5);
                $pdf->SetFillColor(255, 243, 224);
                $pdf->SetTextColor(230, 81, 0);
                $pdf->SetDrawColor(120, 120, 120);

                $pdf->SetXY(10, $y);
                $pdf->Cell($anchoNum + $anchoProducto, 6, 'TOTAL GENERAL DE PRODUCTOS', 1, 0, 'R', 1);
                $pdf->Cell($anchoCantidad, 6, number_format($sumaTotal, 2, ',', '.'), 1, 1, 'C', 1);
                $y += 6;

                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetFillColor(255, 255, 255);
                $pdf->SetDrawColor(0, 0, 0);
            }

            $y += 15;

            // ============ FIRMAS ============
            if ((270 - $y) < 12) {
                $pdf->AddPage();
                $y = 20;
            }

            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('helvetica', '', 8);

            $pdf->SetXY(25, $y);
            $pdf->Cell(70, 0.3, '', 'T', 0, 'C');
            $pdf->SetXY(115, $y);
            $pdf->Cell(70, 0.3, '', 'T', 1, 'C');

            $pdf->SetXY(25, $y + 1);
            $pdf->Cell(70, 4, 'Firma Operador', 0, 0, 'C');
            $pdf->SetXY(115, $y + 1);
            $pdf->Cell(70, 4, 'Firma Recibido', 0, 1, 'C');

            // ============ OUTPUT ============
            $nombreArchivo = 'Pedido_' . ($pedido->NumeroPedido ?? '000000') . '.pdf';

            if (ob_get_length()) {
                ob_end_clean();
            }

            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $nombreArchivo . '"');
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');

            $pdf->Output($nombreArchivo, 'I');
            exit;

        } catch (\Exception $e) {
            Log::error('Error generando PDF: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());

            return response()->json([
                'success' => false,
                'message' => 'Error al generar el PDF: ' . $e->getMessage()
            ], 500);
        }
    }

    private function calcularTotales($idPedido)
    {
        $detalles = PedidoClienteDetalle::where('IdPedidoCliente', $idPedido)->get();

        $totalUnidades = $detalles->sum('Cantidad');
        $totalContenedores = $detalles->groupBy('OrdenContenedor')->count();
        $totalGeneral = $detalles->sum(function($item) {
            return $item->Cantidad * $item->Precio;
        });

        return [
            'total_unidades' => $totalUnidades,
            'total_contenedores' => $totalContenedores,
            'total_general' => $totalGeneral,
        ];
    }

    public function recalcularTipoPrecio(Request $request, $id)
    {
        $request->validate([
            'TipoPrecio' => 'required|in:sin_factura,con_factura',
        ]);

        $clienteId = session('cliente_id');

        try {
            $grupoCliente = $this->getGrupoDelOperador();

            if (!$grupoCliente) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tu usuario no tiene un Grupo de Clientes asignado.'
                ], 400);
            }

            $pedido = PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdPedidoCliente', $id)
                ->where('ActivoInactivo', 0)
                ->first();

            if (!$pedido) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado o ya finalizado.'
                ], 404);
            }

            $tipoPrecioNuevo = $request->TipoPrecio;

            if ($pedido->TipoPrecio === $tipoPrecioNuevo) {
                $pedido->load(['detalles.producto', 'detalles.contenedor', 'detalles.subClienteOperador.identificador']);
            } else {
                DB::beginTransaction();

                try {
                    $preciosGrupo = GrupoClienteProducto::where('IdGrupoCliente', $grupoCliente->IdGrupoCliente)
                        ->where('ActivoInactivo', 1)
                        ->get()
                        ->keyBy('IdProducto');

                    $detalles = PedidoClienteDetalle::where('IdPedidoCliente', $pedido->IdPedidoCliente)->get();
                    $totalGeneral = 0;

                    foreach ($detalles as $detalle) {
                        $precioGrupo = $preciosGrupo[$detalle->IdProducto] ?? null;

                        if (!$precioGrupo) continue;

                        $nuevoPrecio = $tipoPrecioNuevo === 'con_factura'
                            ? $precioGrupo->PrecioConFactura
                            : $precioGrupo->PrecioSinFactura;

                        if ($nuevoPrecio === null || $nuevoPrecio <= 0) continue;

                        $detalle->update(['Precio' => $nuevoPrecio]);
                        $totalGeneral += $detalle->Cantidad * $nuevoPrecio;
                    }

                    $pedido->update([
                        'TipoPrecio' => $tipoPrecioNuevo,
                        'TotalGeneral' => $totalGeneral,
                    ]);

                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            }

            $pedido->load(['detalles.producto', 'detalles.contenedor', 'detalles.subClienteOperador.identificador']);

            $detallesAgrupados = $pedido->detalles->groupBy('OrdenContenedor')->map(function($items, $orden) {
                $primerItem = $items->first();
                $contenedor = $primerItem->contenedor;
                $total = $items->sum('Cantidad');
                $subtotal = $items->sum(function($item) {
                    return $item->Cantidad * $item->Precio;
                });

                $subCliente = $primerItem->subClienteOperador;
                $subClienteNombre = $subCliente
                    ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                    : null;

                return [
                    'IdContenedor' => $primerItem->IdContenedor,
                    'Codigo' => $contenedor ? $contenedor->Codigo : '-',
                    'Orden' => intval($orden),
                    'CapacidadTotal' => $contenedor ? $contenedor->CapacidadTotal : 0,
                    'IdSubClienteOperador' => $primerItem->IdSubClienteOperador,
                    'SubClienteNombre' => $subClienteNombre,
                    'productos' => $items->map(function($item) {
                        return [
                            'IdProducto' => $item->IdProducto,
                            'Codigo' => $item->producto ? $item->producto->Codigo : '-',
                            'Descripcion' => $item->producto ? $item->producto->Descripcion : '-',
                            'Cantidad' => (float) $item->Cantidad,
                            'Precio' => (float) $item->Precio,
                            'Subtotal' => (float) ($item->Cantidad * $item->Precio),
                            'IdGrupoAnalisis' => $item->producto ? $item->producto->IdGrupoAnalisis : null,
                            'IdPedidoClienteDetalle' => $item->IdPedidoClienteDetalle,
                        ];
                    }),
                    'total_unidades' => (float) $total,
                    'subtotal' => (float) $subtotal,
                ];
            })->values();

            $totalGeneralFinal = $pedido->detalles->sum(function($item) {
                return $item->Cantidad * $item->Precio;
            });

            $this->invalidarCacheProgreso($pedido->IdPedidoCliente);
            $this->invalidarCacheProductosSinMinimo($pedido->IdPedidoCliente);

            return response()->json([
                'success' => true,
                'message' => 'Precios recalculados correctamente',
                'tipo_precio' => $pedido->TipoPrecio,
                'detalles_agrupados' => $detallesAgrupados,
                'total_general' => (float) $totalGeneralFinal,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al recalcular tipo precio: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al recalcular: ' . $e->getMessage()
            ], 500);
        }
    }

    public function apiValidarHoraLimite(Request $request)
    {
        $request->validate([
            'FechaEntrega' => 'required|date',
        ]);

        $fechaManana = Carbon::now('America/La_Paz')->addDay()->format('Y-m-d');

        if ($request->FechaEntrega !== $fechaManana) {
            return response()->json([
                'success' => true,
                'valido' => true,
                'fecha_manana' => false,
            ]);
        }

        $horaLimite = HoraLimite::obtenerHoraActiva(
            HoraLimite::TIPO_PEDIDO_CLIENTE_MAYORISTA
        );

        $horaActual = (int) Carbon::now('America/La_Paz')->format('H');
        $valido = !$horaLimite || $horaActual < $horaLimite->Hora;

        return response()->json([
            'success' => true,
            'valido' => $valido,
            'fecha_manana' => true,
            'hora_actual' => $horaActual,
            'hora_limite' => $horaLimite ? $horaLimite->Hora : null,
            'hora_limite_formateada' => $horaLimite ? $horaLimite->HoraFormateada : null,
            'mensaje' => $valido
                ? null
                : "Hora máxima para finalizar pedido es {$horaLimite->Hora}:00!",
        ]);
    }
    // ============================================================
    // HELPERS DE LÍMITE DE PEDIDOS PENDIENTES
    // ============================================================

    /**
     * Cuenta los pedidos en estado "Pendiente" del operador actual,
     * en el contexto cliente/sucursal de la sesión.
     */
    private function contarPedidosPendientesDelOperador(): int
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        \Log::info('contarPendientes', [
            'cliente_id' => $clienteId,
            'sucursal_id' => $sucursalId,
            'operador_id' => $operadorId,
            'count' => PedidoCliente::where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->where('IdOperador', $operadorId)
                ->whereRaw('TRIM(EstadoPedido) = ?', ['Pendiente'])
                ->count(),
        ]);

        return PedidoCliente::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdOperador', $operadorId)
            ->whereRaw('TRIM(EstadoPedido) = ?', ['Pendiente'])
            ->count();
    }

    /**
     * Límite de pedidos pendientes del grupo del operador.
     * 0 = sin límite.
     */
    private function obtenerLimitePendientesDelGrupo(?GrupoCliente $grupo = null): int
    {
        $grupo = $grupo ?? $this->getGrupoDelOperador();
        if (!$grupo) {
            return 0;
        }
        return (int) ($grupo->MaxPedidosPendientes ?? 0);
    }

    /**
     * True si el operador ya alcanzó el límite de pedidos pendientes.
     */
    private function operadorAlcanzoLimitePendientes(?GrupoCliente $grupo = null): bool
    {
        $limite = $this->obtenerLimitePendientesDelGrupo($grupo);
        if ($limite <= 0) {
            return false;
        }
        return $this->contarPedidosPendientesDelOperador() >= $limite;
    }

    /**
     * Mensaje estándar de alerta para el operador.
     */
    private function mensajeLimitePendientes(int $cantidadActual, int $limite): string
    {
        return "Ya tienes {$cantidadActual} pedidos en estado Pendiente (el máximo permitido para tu grupo es {$limite}).\n\n"
            . "Para poder realizar un nuevo pedido, primero deben ser procesados en Cámara/Distribución.\n\n"
            . "Si necesitas generar más pedidos, comunícate con administración.";
    }
    private function operadorEsCiudad(): bool
    {
        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');

        if (!$clienteId || !$operadorId) return false;

        return DB::connection('mysql_gestion_comercial_alimentos')
            ->table('operacion_pedidos_operadores_clientes')
            ->where('IdOperador', $operadorId)
            ->where('IdCliente', $clienteId)
            ->where('Ciudad', 1)
            ->exists();
    }
    // ============================================================
    // VERIFICAR SI UNA FECHA DE ENTREGA ES DÍA GRATIS O NO
    // ============================================================
    public function verificarFechaEnvio(Request $request)
    {
        $clienteId  = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $idIdentificador = $this->getIdIdentificadorOperador();
        $esCiudad = $this->operadorEsCiudad();

        $fechaEntrega = $request->input('FechaEntrega');
        $tipoEntrega = $request->input('TipoEntrega', 'envio');
        
        // 🔥 Casteamos a entero (si viene null o vacío, será 0)
        $idSucursalEntrega = $request->input('IdSucursalEntrega') ? (int) $request->input('IdSucursalEntrega') : null;

        if (!$esCiudad || $tipoEntrega === 'recojo_fabrica') {
            return response()->json([
                'success' => true,
                'es_gratis' => false,
                'costo_envio' => 0,
                'costo_envio_actual' => 0,
                'subtotal' => 0,
                'total_con_envio' => 0,
            ]);
        }

        // Si no hay sucursal elegida aún, no calculamos envío para evitar errores
        if (!$idSucursalEntrega) {
            return response()->json([
                'success' => true,
                'es_gratis' => false,
                'costo_envio' => 0,
                'costo_envio_actual' => 0,
                'mensaje' => 'Seleccione una sucursal de entrega'
            ]);
        }

        $carbon = \Carbon\Carbon::parse($fechaEntrega);
        $diaSemana = (int) $carbon->format('N');
        $diaNombre = PedidoClienteEnvioGratis::dias()[$diaSemana] ?? '';

        // 🔥 AHORA PASAMOS EL ENTERO A LAS FUNCIONES
        $esGratis = PedidoClienteEnvioGratis::esFechaGratis(
            $clienteId,
            $sucursalId,
            (int) $idIdentificador,
            $idSucursalEntrega,
            $fechaEntrega
        );

        $costoEnvio = 0;
        if (!$esGratis) {
            $costoEnvio = PedidoClienteCobroEnvio::montoDe(
                $clienteId,
                $sucursalId,
                (int) $idIdentificador,
                $idSucursalEntrega
            );
        }

        $pedido = PedidoCliente::find($request->input('IdPedidoCliente'));
        $subtotal = $pedido ? (float) $pedido->TotalGeneral : 0;

        return response()->json([
            'success' => true,
            'dia_nombre' => $diaNombre,
            'es_gratis' => $esGratis,
            'costo_envio' => $costoEnvio,
            'costo_envio_actual' => $costoEnvio,
            'subtotal' => $subtotal,
            'total_con_envio' => round($subtotal + $costoEnvio, 2),
        ]);
    }
    // ============================================================
    // HELPERS DE CONTRATO VIGENTE DEL OPERADOR
    // ============================================================
    private function getContratoVigenteDelOperador(): ?\App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContrato
    {
        $idIdentificador = $this->getIdIdentificadorOperador();
        $clienteId       = session('cliente_id');

        if (!$idIdentificador || !$clienteId) {
            return null;
        }

        return \App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContrato::vigenteActual(
            (int) $clienteId,
            (int) $idIdentificador
        );
    }

    private function operadorTieneContratoVigente(): bool
    {
        return $this->getContratoVigenteDelOperador() !== null;
    }

    private function mensajeContratoVencido(): string
    {
        $clienteId       = session('cliente_id');
        $idIdentificador = $this->getIdIdentificadorOperador();

        $contratos = \App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContrato::porCliente($clienteId)
            ->porIdentificador((int) $idIdentificador)
            ->get();

        if ($contratos->isEmpty()) {
            return "No tienes un contrato registrado con la empresa.\n\n📞 Contacta al administrador para crear uno.";
        }

        // Calcular la fecha de terminación real de cada contrato
        $ultimo = $contratos->map(function ($c) {
            if ($c->Estado === \App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContrato::ESTADO_CANCELADO && $c->FechaCancelacion) {
                $fechaTermino = $c->FechaCancelacion;
            } else {
                $fechaTermino = $c->FechaFin;
            }
            return [
                'contrato'     => $c,
                'fechaTermino' => $fechaTermino,
            ];
        })
        ->sortByDesc(fn($item) => $item['fechaTermino'])
        ->first();

        $fecha = $ultimo['fechaTermino']?->format('d/m/Y') ?? 'sin fecha';

        if ($ultimo['contrato']->Estado === \App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContrato::ESTADO_CANCELADO) {
            return "Tu contrato con la empresa fue cancelado el {$fecha}.\n\n📞 Contacta al administrador para renovarlo.";
        }

        return "Tu contrato con la empresa terminó el {$fecha}.\n\n📞 Contacta al administrador para renovarlo.";
    }
}