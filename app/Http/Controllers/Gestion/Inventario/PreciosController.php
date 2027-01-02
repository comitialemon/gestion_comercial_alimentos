<?php

namespace App\Http\Controllers\Gestion\Inventario;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Inventario\PrecioBitacora;
use App\Models\Gestion\Inventario\PrecioSolicitud;
use App\Models\Gestion\Inventario\PrecioSolicitudDetalle;
use App\Models\Gestion\Inventario\PrecioSolicitudVoto;
use App\Services\Inventario\PrecioSolicitudService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PreciosController extends Controller
{
    protected PrecioSolicitudService $service;

    public function __construct(PrecioSolicitudService $service)
    {
        $this->service = $service;
    }

    /**
     * Listado de productos para cambiar precios.
     */
    public function index(Request $request)
    {
        $clienteId = (int) session('cliente_id');

        $query = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_relacion_ventainventario as p')
            ->where('p.IdCliente', $clienteId)
            ->where('p.ActivoInactivo', 0)
            ->select('p.IdDetalleProducto', 'p.Codigo', 'p.Detalle', 'p.PrecioVenta');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('p.Codigo', 'like', "%{$s}%")
                ->orWhere('p.Detalle', 'like', "%{$s}%");
            });
        }

        $productos = $query->orderBy('p.Detalle')->paginate(20)->withQueryString();

        // 🔥 VERIFICAR CUÁLES TIENEN SOLICITUDES PENDIENTES O FUTURAS
        $productosConSolicitud = \App\Models\Gestion\Inventario\PrecioSolicitud::where('IdCliente', $clienteId)
            ->whereIn('Estado', ['pendiente', 'aprobada'])
            ->pluck('IdProductoVenta')
            ->toArray();

        foreach ($productos as $p) {
            $p->tiene_tramite = in_array($p->IdDetalleProducto, $productosConSolicitud);
        }

        return Inertia::render('Gestion/Inventario/Precios/Index', [
            'productos' => $productos,
            'filtros' => ['search' => $request->search],
        ]);
    }

    /**
     * Formulario de cambio de precios (3 secciones + crear nuevos).
     */
    public function editar(Request $request, $idProducto)
    {
        $clienteId = (int) session('cliente_id');

        $data = $this->service->getPreciosActuales($clienteId, (int) $idProducto);

        $sucursales = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre as nombre', 'NumeroSucursal as numero']);

        $comisionistas = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_identificador')
            ->orderBy('Nombre')
            ->limit(500)
            ->get(['IdIdentificador as id', 'CI_NIT as ci', 'Nombre as nombre']);

        // Solicitudes pendientes de este producto
        $pendientes = PrecioSolicitud::where('IdCliente', $clienteId)
            ->where('IdProductoVenta', $idProducto)
            ->where('Estado', PrecioSolicitud::ESTADO_PENDIENTE)
            ->with('detalles')
            ->orderByDesc('FechaSolicitud')
            ->get();

        return Inertia::render('Gestion/Inventario/Precios/Editar', [
            'producto' => $data['producto'],
            'precioBase' => $data['precio_base'],
            'preciosSucursal' => $data['precios_sucursal'],
            'preciosMayorista' => $data['precios_mayorista'],
            'sucursales' => $sucursales,
            'comisionistas' => $comisionistas,
            'solicitudesPendientes' => $pendientes,
        ]);
    }

    /**
     * POST: crear la solicitud de cambio.
     */
    public function solicitar(Request $request, $idProducto)
    {
        $request->validate([
            'cambios' => 'required|array|min:1',
            'cambios.*.tipo' => 'required|in:BASE,SUCURSAL,MAYORISTA',
            'cambios.*.sucursal' => 'nullable|integer',
            'cambios.*.identificador' => 'nullable|integer',
            'cambios.*.anterior' => 'required|numeric|min:0',
            'cambios.*.nuevo' => 'required|numeric|gt:0', // 🔥 gt:0 significa "mayor a 0" (no acepta 0 ni negativos)
            'cambios.*.accion' => 'required|in:ACTUALIZAR,CREAR',
            'motivo' => 'nullable|string|max:500',
            'observacion' => 'nullable|string|max:500',
            'fecha_vigencia' => 'required|date',
        ], [
            'cambios.*.nuevo.gt' => 'Los precios deben ser mayores a 0.',
        ]);

        try {
            $solicitud = $this->service->crearSolicitud(
                (int) session('cliente_id'),
                (int) session('cliente_sucursal_id'),
                (int) $idProducto,
                (int) session('operador_id'),
                $request->cambios,
                $request->motivo,
                $request->observacion,
                $request->fecha_vigencia // 👈 Pasar la fecha
            );

            return response()->json([
                'success' => true,
                'message' => 'Solicitud enviada a aprobación.',
                'id_solicitud' => $solicitud->IdSolicitud,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Historial de un producto (bitácora).
     */
    public function historial($idProducto)
    {
        $clienteId = (int) session('cliente_id');

        $producto = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('inventario_relacion_ventainventario')
            ->where('IdCliente', $clienteId)
            ->where('IdDetalleProducto', $idProducto)
            ->first(['IdDetalleProducto', 'Codigo', 'Detalle', 'PrecioVenta']);

        $getNombreOperador = function($idOperador) {
            if (!$idOperador) return 'Sistema';
            $op = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('o.IdOperador', $idOperador)
                ->first(['i.Nombre as nombre']);
            return $op->nombre ?? 'Sistema';
        };

        // 1. HISTORIAL REAL (Bitácora - Lo que ya se aplicó)
        $bitacora = \App\Models\Gestion\Inventario\PrecioBitacora::where('IdCliente', $clienteId)
            ->where('IdProductoVenta', $idProducto)
            ->with(['sucursalAfectada', 'comisionistaAfectado'])
            ->orderByDesc('FechaAplicado')
            ->get();

        $bitacora->each(function ($b) use ($getNombreOperador) {
            $b->nombre_solicita = $getNombreOperador($b->IdOperadorSolicita);
            $b->nombre_aprueba = $getNombreOperador($b->IdOperadorAprueba);
        });

        // 2. PRÓXIMOS CAMBIOS (Estrictamente para MAÑANA en adelante)
        // Si es para hoy, NO debe salir aquí, ya que debe estar aplicado o se aplicará en breve.
        $cambiosFuturos = \App\Models\Gestion\Inventario\PrecioSolicitud::where('IdCliente', $clienteId)
            ->where('IdProductoVenta', $idProducto)
            ->whereIn('Estado', [
                \App\Models\Gestion\Inventario\PrecioSolicitud::ESTADO_PENDIENTE,
                \App\Models\Gestion\Inventario\PrecioSolicitud::ESTADO_APROBADA
            ])
            ->whereDate('FechaVigencia', '>', \Carbon\Carbon::today()) // 🔥 SOLO FUTUROS ESTRICTOS
            ->with(['detalles.sucursalAfectada', 'detalles.comisionistaAfectado'])
            ->orderBy('FechaVigencia')
            ->get();

        $cambiosFuturos->each(function ($s) use ($getNombreOperador) {
            $s->nombre_solicita = $getNombreOperador($s->IdOperadorSolicita);
            $s->nombre_aprueba = $s->Estado === 'aprobada' ? $getNombreOperador($s->IdOperadorActualiza) : null;
        });

        // 3. PENDIENTES DE HOY O DEL PASADO (Si aprobaron hoy pero no se ha aplicado)
        // Los agregamos a la bitácora "virtualmente" para que salgan juntos.
        $aprobadosHoy = \App\Models\Gestion\Inventario\PrecioSolicitud::where('IdCliente', $clienteId)
            ->where('IdProductoVenta', $idProducto)
            ->whereIn('Estado', [
                \App\Models\Gestion\Inventario\PrecioSolicitud::ESTADO_PENDIENTE,
                \App\Models\Gestion\Inventario\PrecioSolicitud::ESTADO_APROBADA
            ])
            ->whereDate('FechaVigencia', '<=', \Carbon\Carbon::today()) // HOY O PASADO
            ->with(['detalles.sucursalAfectada', 'detalles.comisionistaAfectado'])
            ->get();

        return \Inertia\Inertia::render('Gestion/Inventario/Precios/Historial', [
            'producto' => $producto,
            'bitacora' => $bitacora,
            'aprobadosFuturos' => $cambiosFuturos,
            'pendientes' => $aprobadosHoy, // Los pasamos aquí para mostrarlos abajo
        ]);
    }

    /**
     * Solicitudes pendientes del aprobador actual.
     */
    public function pendientes()
    {
        $operadorId = (int) session('operador_id');
        $clienteId = (int) session('cliente_id');

        // 🔥 SOLICITUDES PENDIENTES DE APROBAR (Paginadas)
        $solicitudes = PrecioSolicitud::where('IdCliente', $clienteId)
            ->whereHas('votos', function ($q) use ($operadorId) {
                $q->where('IdOperadorAprobador', $operadorId)->where('Estado', 'pendiente');
            })
            ->with([
                'producto',
                'detalles.sucursalAfectada', // 🔥 Nombre Sucursal
                'detalles.comisionistaAfectado', // 🔥 Nombre Comisionista
                'votos' => function ($q) use ($operadorId) {
                    $q->where('IdOperadorAprobador', $operadorId);
                }
            ])
            ->orderByDesc('FechaSolicitud')
            ->paginate(10, ['*'], 'page_pendientes');

        // Agregar nombre del solicitante
        $solicitudes->getCollection()->transform(function ($s) {
            $op = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('o.IdOperador', $s->IdOperadorSolicita)
                ->first(['i.Nombre as nombre']);
            $s->solicitante_nombre = $op->nombre ?? 'Desconocido';
            return $s;
        });

        // 🔥 APROBADAS ESPERANDO VIGENCIA (Paginadas)
        $aprobadasEsperando = PrecioSolicitud::where('IdCliente', $clienteId)
            ->where('Estado', 'aprobada')
            ->whereDate('FechaVigencia', '>', \Carbon\Carbon::today())
            ->whereHas('votos', function ($q) use ($operadorId) {
                $q->where('IdOperadorAprobador', $operadorId);
            })
            ->with([
                'producto', 
                'detalles.sucursalAfectada', 
                'detalles.comisionistaAfectado'
            ])
            ->orderBy('FechaVigencia')
            ->paginate(10, ['*'], 'page_aprobadas');

        $aprobadasEsperando->getCollection()->transform(function ($s) {
            $op = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('o.IdOperador', $s->IdOperadorSolicita)
                ->first(['i.Nombre as nombre']);
            $s->solicitante_nombre = $op->nombre ?? 'Desconocido';
            return $s;
        });

        return Inertia::render('Gestion/Inventario/Precios/Pendientes', [
            'solicitudes' => $solicitudes,
            'aprobadasEsperando' => $aprobadasEsperando,
        ]);
    }

    /**
     * POST: votar.
     */
    public function votar(Request $request, $idVoto)
    {
        $request->validate([
            'estado' => 'required|in:aprobado,rechazado',
            'comentario' => 'nullable|string|max:500',
        ]);

        try {
            $solicitud = $this->service->votar(
                (int) $idVoto,
                (int) session('operador_id'),
                $request->estado,
                $request->comentario
            );

            return response()->json([
                'success' => true,
                'message' => 'Voto registrado.',
                'estado_solicitud' => $solicitud->Estado,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * POST: cancelar solicitud propia.
     */
    public function cancelar($idSolicitud)
    {
        try {
            $this->service->cancelar(
                (int) $idSolicitud,
                (int) session('operador_id')
            );

            return response()->json([
                'success' => true,
                'message' => 'Solicitud cancelada.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
    //REPORTE VIGENCIA
    public function reportePdf(Request $request)
    {
        $request->validate(['fecha' => 'required|date']);
        $clienteId = (int) session('cliente_id');
        $fechaStr = \Carbon\Carbon::parse($request->fecha)->format('Y-m-d');

        $solicitudes = \App\Models\Gestion\Inventario\PrecioSolicitud::where('IdCliente', $clienteId)
            ->whereRaw("FechaVigencia = ?", [$fechaStr])
            ->with(['producto', 'detalles', 'detalles.sucursalAfectada', 'detalles.comisionistaAfectado'])
            ->orderBy('FechaVigencia')
            ->get();

        if ($solicitudes->isEmpty()) {
            $solicitudes = \App\Models\Gestion\Inventario\PrecioSolicitud::whereRaw("FechaVigencia = ?", [$fechaStr])
                ->with(['producto', 'detalles', 'detalles.sucursalAfectada', 'detalles.comisionistaAfectado'])
                ->orderBy('FechaVigencia')
                ->get();
        }

        if ($solicitudes->isEmpty()) {
            $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetPrintHeader(false);
            $pdf->SetPrintFooter(false);
            $pdf->SetMargins(15, 15, 15);
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->Cell(0, 10, 'No se encontraron cambios con vigencia para el: ' . date('d/m/Y', strtotime($fechaStr)), 0, 1, 'C');
            $pdf->Output('Reporte_Vacio.pdf', 'I');
            exit;
        }

        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(TRUE, 15);
        $pdf->AddPage();
        
        // Encabezado
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(0, 5, 'Generado por plataforma', 0, 1, 'R');
        $pdf->Ln(8);

        // Carta
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 5, 'De: Comercial', 0, 1);
        $pdf->Cell(0, 5, 'Para: Comiti', 0, 1);
        $pdf->Ln(2);
        $pdf->MultiCell(0, 5, 'REF.: SOLICITUD DE ACTUALIZACIÓN DE PRECIOS Y COMBOS EN AGENCIAS', 0, 'L');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->MultiCell(0, 5, 'Por medio de la presente, se detallan los precios que entrarán en vigencia a partir del ' . date('d/m/Y', strtotime($fechaStr)) . ':', 0, 'L');
        $pdf->Ln(8);

        // ... resto igual (tablas, totales, estados, firmas)
        $colWidth = 88;
        $xStart = 15;
        $yStart = $pdf->GetY();
        $maxY = $yStart;
        $contador = 0;

        foreach ($solicitudes as $s) {
            $nuevoPrecio = $s->producto ? $s->producto->PrecioVenta : 0;
            $lineaBase = $s->detalles->where('TipoPrecio', 'BASE')->first();
            if ($lineaBase) $nuevoPrecio = $lineaBase->PrecioNuevo;

            $textoAprobacion = 'SIN APROBACIÓN';
            $colorAprobacion = [255, 165, 0];
            if ($s->Estado === 'aprobada') { $textoAprobacion = 'APROBADO'; $colorAprobacion = [0, 128, 0]; }
            elseif ($s->Estado === 'rechazada') { $textoAprobacion = 'RECHAZADO'; $colorAprobacion = [255, 0, 0]; }

            $textoVigencia = 'PROGRAMADO';
            $colorVigencia = [0, 0, 255];
            if (\Carbon\Carbon::parse($s->FechaVigencia)->lte(\Carbon\Carbon::today())) {
                $textoVigencia = 'APLICADO'; $colorVigencia = [0, 128, 0];
            }

            $composicion = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_detalle as d')
                ->join('inventario_productodetalle as p', 'd.IdProducto', '=', 'p.IdProducto')
                ->where('d.IdDetalleProducto', $s->IdProductoVenta)
                ->get(['p.Descripcion as nombre', 'd.Porcion as cantidad']);

            if ($contador > 0 && $contador % 2 == 0) {
                $pdf->SetY($maxY + 8); $yStart = $pdf->GetY();
                if ($yStart > 240) { $pdf->AddPage(); $yStart = $pdf->GetY(); }
            }

            $x = ($contador % 2 == 0) ? $xStart : $xStart + $colWidth + 4;
            $pdf->SetXY($x, $yStart);

            $detallePrincipal = $s->detalles->first();
            $tipoPrecio = $detallePrincipal ? $detallePrincipal->TipoPrecio : 'BASE';
            $textoCabecera = 'Precio General';
            $colorCabecera = [237, 125, 49];

            if ($tipoPrecio === 'SUCURSAL') {
                $colorCabecera = [142, 169, 219];
                $textoCabecera = 'Sucursal: ' . ($detallePrincipal->sucursalAfectada->Nombre ?? 'N/A');
            } elseif ($tipoPrecio === 'MAYORISTA') {
                $colorCabecera = [142, 169, 219];
                $sucursalNombre = $detallePrincipal->sucursalAfectada->Nombre ?? 'N/A';
                $comisionistaNombre = $detallePrincipal->comisionistaAfectado->Nombre ?? 'N/A';
                $textoCabecera = $sucursalNombre . ' - ' . $comisionistaNombre;
            }

            // 1. Cabecera
            $pdf->SetFillColor($colorCabecera[0], $colorCabecera[1], $colorCabecera[2]);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell($colWidth, 4, mb_strtoupper($textoCabecera, 'UTF-8'), 0, 1, 'C', true);

            // 2. Franja oscura
            $pdf->SetX($x);
            $pdf->SetFillColor(38, 38, 38);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell($colWidth, 6, mb_strtoupper($s->producto->Detalle ?? 'PRODUCTO', 'UTF-8'), 0, 1, 'C', true);

            // 3. Título de tabla
            $pdf->SetX($x);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->Cell($colWidth, 5, mb_strtoupper($s->producto->Detalle ?? 'COMBO', 'UTF-8'), 'LR', 1, 'C');

            // 4. Cabecera Columnas
            $pdf->SetX($x);
            $pdf->SetFillColor(153, 51, 51);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 6);
            $pdf->Cell(8, 4, 'N°', 1, 0, 'C', true);
            $pdf->Cell(60, 4, 'COMPOSICIÓN', 1, 0, 'C', true);
            $pdf->Cell(20, 4, 'CANTIDAD', 1, 1, 'C', true);

            // 5. Filas
            $pdf->SetX($x);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('helvetica', '', 7);
            if ($composicion->isEmpty()) {
                $pdf->Cell(8, 5, '1', 'LBR', 0, 'C');
                $pdf->Cell(60, 5, mb_strtoupper($s->producto->Detalle ?? 'PRODUCTO', 'UTF-8'), 'BR', 0, 'L');
                $pdf->Cell(20, 5, '1', 'BR', 1, 'C');
            } else {
                foreach ($composicion as $index => $comp) {
                    $pdf->SetX($x);
                    $pdf->Cell(8, 4, $index + 1, 'LR', 0, 'C');
                    $pdf->Cell(60, 4, mb_strtoupper($comp->nombre, 'UTF-8'), 'R', 0, 'L');
                    $pdf->Cell(20, 4, $comp->cantidad, 'R', 1, 'C');
                }
            }

            // 6. Total
            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell(68, 4, 'TOTAL', 'LBR', 0, 'R');
            $pdf->Cell(20, 4, 'Bs ' . number_format($nuevoPrecio, 2, ',', '.'), 'BR', 1, 'C');

            // 🔥 7. Fila de Fechas (AMBAS)
            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'I', 5);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->Cell($colWidth, 3.5, 'Solicitado el: ' . date('d/m/Y', strtotime($s->FechaSolicitud)), 'LR', 1, 'L');

            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'I', 5);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->Cell($colWidth, 3.5, 'Vigencia: ' . date('d/m/Y', strtotime($s->FechaVigencia)), 'LR', 1, 'L');

            // 🔥 8. Fila de Estados
            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'B', 5);
            $pdf->SetTextColor($colorAprobacion[0], $colorAprobacion[1], $colorAprobacion[2]);
            $pdf->Cell(44, 3.5, 'APROBACIÓN: ' . $textoAprobacion, 'L', 0, 'L');

            $pdf->SetTextColor($colorVigencia[0], $colorVigencia[1], $colorVigencia[2]);
            $pdf->Cell(44, 3.5, 'VIGENCIA: ' . $textoVigencia, 'R', 1, 'R');
            $pdf->SetTextColor(0, 0, 0);

            if ($pdf->GetY() > $maxY) $maxY = $pdf->GetY();
            $contador++;
        }

        // Firmas
        $pdf->SetY($maxY + 15);
        if ($pdf->GetY() > 250) { $pdf->AddPage(); $pdf->SetY(50); }
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetX(20);
        $pdf->Cell(70, 5, '_____________________________', 0, 0, 'C');
        $pdf->Cell(10, 5, '', 0, 0);
        $pdf->Cell(70, 5, '_____________________________', 0, 1, 'C');
        $pdf->SetX(20);
        $pdf->Cell(70, 5, 'GERENTE DE VENTA', 0, 0, 'C');
        $pdf->Cell(10, 5, '', 0, 0);
        $pdf->Cell(70, 5, 'JEFE DE OPERACIONES', 0, 1, 'C');

        $pdf->Output('Reporte_Precios_' . $fechaStr . '.pdf', 'I');
        exit;
    }
    //REPORTE FECHA SOLICITUD
    public function reportePdfPorSolicitud(Request $request)
    {
        $request->validate(['fecha' => 'required|date']);
        $clienteId = (int) session('cliente_id');
        $fechaStr = \Carbon\Carbon::parse($request->fecha)->format('Y-m-d');

        // 🔥 BUSCAR SOLO POR FECHA DE SOLICITUD
        $solicitudes = \App\Models\Gestion\Inventario\PrecioSolicitud::where('IdCliente', $clienteId)
            ->whereRaw("DATE(FechaSolicitud) = ?", [$fechaStr])
            ->with(['producto', 'detalles', 'detalles.sucursalAfectada', 'detalles.comisionistaAfectado'])
            ->orderBy('FechaSolicitud')
            ->get();

        if ($solicitudes->isEmpty()) {
            $solicitudes = \App\Models\Gestion\Inventario\PrecioSolicitud::whereRaw("DATE(FechaSolicitud) = ?", [$fechaStr])
                ->with(['producto', 'detalles', 'detalles.sucursalAfectada', 'detalles.comisionistaAfectado'])
                ->orderBy('FechaSolicitud')
                ->get();
        }

        if ($solicitudes->isEmpty()) {
            $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetPrintHeader(false);
            $pdf->SetPrintFooter(false);
            $pdf->SetMargins(15, 15, 15);
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->Cell(0, 10, 'No se encontraron solicitudes para la fecha: ' . date('d/m/Y', strtotime($fechaStr)), 0, 1, 'C');
            $pdf->Output('Reporte_Vacio.pdf', 'I');
            exit;
        }

        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(TRUE, 15);
        $pdf->AddPage();
        
        // Encabezado
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(0, 5, 'Generado por plataforma', 0, 1, 'R');
        $pdf->Ln(8);

        // Carta
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 5, 'De: Comercial', 0, 1);
        $pdf->Cell(0, 5, 'Para: Comiti', 0, 1);
        $pdf->Ln(2);
        $pdf->MultiCell(0, 5, 'REF.: SOLICITUD DE ACTUALIZACIÓN DE PRECIOS Y COMBOS EN AGENCIAS', 0, 'L');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->MultiCell(0, 5, 'Por medio de la presente, se detallan los cambios solicitados el día ' . date('d/m/Y', strtotime($fechaStr)) . ':', 0, 'L');
        $pdf->Ln(8);

        // Tablas
        $colWidth = 88;
        $xStart = 15;
        $yStart = $pdf->GetY();
        $maxY = $yStart;
        $contador = 0;

        foreach ($solicitudes as $s) {
            $nuevoPrecio = $s->producto ? $s->producto->PrecioVenta : 0;
            $lineaBase = $s->detalles->where('TipoPrecio', 'BASE')->first();
            if ($lineaBase) $nuevoPrecio = $lineaBase->PrecioNuevo;

            $textoAprobacion = 'SIN APROBACIÓN';
            $colorAprobacion = [255, 165, 0];
            if ($s->Estado === 'aprobada') { $textoAprobacion = 'APROBADO'; $colorAprobacion = [0, 128, 0]; }
            elseif ($s->Estado === 'rechazada') { $textoAprobacion = 'RECHAZADO'; $colorAprobacion = [255, 0, 0]; }

            $textoVigencia = 'PROGRAMADO';
            $colorVigencia = [0, 0, 255];
            if (\Carbon\Carbon::parse($s->FechaVigencia)->lte(\Carbon\Carbon::today())) {
                $textoVigencia = 'APLICADO'; $colorVigencia = [0, 128, 0];
            }

            $composicion = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_relacion_ventainventario_detalle as d')
                ->join('inventario_productodetalle as p', 'd.IdProducto', '=', 'p.IdProducto')
                ->where('d.IdDetalleProducto', $s->IdProductoVenta)
                ->get(['p.Descripcion as nombre', 'd.Porcion as cantidad']);

            if ($contador > 0 && $contador % 2 == 0) {
                $pdf->SetY($maxY + 8); $yStart = $pdf->GetY();
                if ($yStart > 240) { $pdf->AddPage(); $yStart = $pdf->GetY(); }
            }

            $x = ($contador % 2 == 0) ? $xStart : $xStart + $colWidth + 4;
            $pdf->SetXY($x, $yStart);

            $detallePrincipal = $s->detalles->first();
            $tipoPrecio = $detallePrincipal ? $detallePrincipal->TipoPrecio : 'BASE';
            $textoCabecera = 'Precio General';
            $colorCabecera = [237, 125, 49];

            if ($tipoPrecio === 'SUCURSAL') {
                $colorCabecera = [142, 169, 219];
                $textoCabecera = 'Sucursal: ' . ($detallePrincipal->sucursalAfectada->Nombre ?? 'N/A');
            } elseif ($tipoPrecio === 'MAYORISTA') {
                $colorCabecera = [142, 169, 219];
                $sucursalNombre = $detallePrincipal->sucursalAfectada->Nombre ?? 'N/A';
                $comisionistaNombre = $detallePrincipal->comisionistaAfectado->Nombre ?? 'N/A';
                $textoCabecera = $sucursalNombre . ' - ' . $comisionistaNombre;
            }

            // 1. Cabecera
            $pdf->SetFillColor($colorCabecera[0], $colorCabecera[1], $colorCabecera[2]);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell($colWidth, 4, mb_strtoupper($textoCabecera, 'UTF-8'), 0, 1, 'C', true);

            // 2. Franja oscura
            $pdf->SetX($x);
            $pdf->SetFillColor(38, 38, 38);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell($colWidth, 6, mb_strtoupper($s->producto->Detalle ?? 'PRODUCTO', 'UTF-8'), 0, 1, 'C', true);

            // 3. Título de tabla
            $pdf->SetX($x);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->Cell($colWidth, 5, mb_strtoupper($s->producto->Detalle ?? 'COMBO', 'UTF-8'), 'LR', 1, 'C');

            // 4. Cabecera Columnas
            $pdf->SetX($x);
            $pdf->SetFillColor(153, 51, 51);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 6);
            $pdf->Cell(8, 4, 'N°', 1, 0, 'C', true);
            $pdf->Cell(60, 4, 'COMPOSICIÓN', 1, 0, 'C', true);
            $pdf->Cell(20, 4, 'CANTIDAD', 1, 1, 'C', true);

            // 5. Filas
            $pdf->SetX($x);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('helvetica', '', 7);
            if ($composicion->isEmpty()) {
                $pdf->Cell(8, 5, '1', 'LBR', 0, 'C');
                $pdf->Cell(60, 5, mb_strtoupper($s->producto->Detalle ?? 'PRODUCTO', 'UTF-8'), 'BR', 0, 'L');
                $pdf->Cell(20, 5, '1', 'BR', 1, 'C');
            } else {
                foreach ($composicion as $index => $comp) {
                    $pdf->SetX($x);
                    $pdf->Cell(8, 4, $index + 1, 'LR', 0, 'C');
                    $pdf->Cell(60, 4, mb_strtoupper($comp->nombre, 'UTF-8'), 'R', 0, 'L');
                    $pdf->Cell(20, 4, $comp->cantidad, 'R', 1, 'C');
                }
            }

            // 6. Total
            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell(68, 4, 'TOTAL', 'LBR', 0, 'R');
            $pdf->Cell(20, 4, 'Bs ' . number_format($nuevoPrecio, 2, ',', '.'), 'BR', 1, 'C');

            // 🔥 7. Fila de Fechas (AMBAS)
            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'I', 5);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->Cell($colWidth, 3.5, 'Solicitado el: ' . date('d/m/Y', strtotime($s->FechaSolicitud)), 'LR', 1, 'L');

            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'I', 5);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->Cell($colWidth, 3.5, 'Vigencia: ' . date('d/m/Y', strtotime($s->FechaVigencia)), 'LR', 1, 'L');

            // 🔥 8. Fila de Estados
            $pdf->SetX($x);
            $pdf->SetFont('helvetica', 'B', 5);
            $pdf->SetTextColor($colorAprobacion[0], $colorAprobacion[1], $colorAprobacion[2]);
            $pdf->Cell(44, 3.5, 'APROBACIÓN: ' . $textoAprobacion, 'L', 0, 'L');

            $pdf->SetTextColor($colorVigencia[0], $colorVigencia[1], $colorVigencia[2]);
            $pdf->Cell(44, 3.5, 'VIGENCIA: ' . $textoVigencia, 'R', 1, 'R');
            $pdf->SetTextColor(0, 0, 0);

            if ($pdf->GetY() > $maxY) $maxY = $pdf->GetY();
            $contador++;
        }

        // Firmas
        $pdf->SetY($maxY + 15);
        if ($pdf->GetY() > 250) { $pdf->AddPage(); $pdf->SetY(50); }
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetX(20);
        $pdf->Cell(70, 5, '_____________________________', 0, 0, 'C');
        $pdf->Cell(10, 5, '', 0, 0);
        $pdf->Cell(70, 5, '_____________________________', 0, 1, 'C');
        $pdf->SetX(20);
        $pdf->Cell(70, 5, 'GERENTE DE VENTA', 0, 0, 'C');
        $pdf->Cell(10, 5, '', 0, 0);
        $pdf->Cell(70, 5, 'JEFE DE OPERACIONES', 0, 1, 'C');

        $pdf->Output('Reporte_Precios_Solicitud_' . $fechaStr . '.pdf', 'I');
        exit;
    }
    public function misSolicitudes(Request $request)
    {
        $clienteId = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');
        $search = $request->search;

        // Consulta base con relaciones cargadas
        $query = \App\Models\Gestion\Inventario\PrecioSolicitud::where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->with([
                'producto', 
                'detalles.sucursalAfectada', 
                'detalles.comisionistaAfectado'
            ]);

        if ($search) {
            $query->whereHas('producto', function($q) use ($search) {
                $q->where('Detalle', 'like', "%{$search}%")
                ->orWhere('Codigo', 'like', "%{$search}%");
            });
        }

        // 1. Pestaña: Pendientes y Rechazadas
        $pendientes = (clone $query)
            ->whereIn('Estado', ['pendiente', 'rechazada'])
            ->orderByDesc('FechaSolicitud')
            ->paginate(10, ['*'], 'page_pendientes')
            ->withQueryString();

        // 2. Pestaña: Aprobadas
        $aprobadas = (clone $query)
            ->where('Estado', 'aprobada')
            ->orderByDesc('FechaSolicitud')
            ->paginate(10, ['*'], 'page_aprobadas')
            ->withQueryString();

        // Enriquecer con el nombre del solicitante
        $operadoresIds = collect($pendientes->items())->pluck('IdOperadorSolicita')
            ->merge(collect($aprobadas->items())->pluck('IdOperadorSolicita'))
            ->unique()->filter()->toArray();

        $nombresOperadores = [];
        if (!empty($operadoresIds)) {
            $ops = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->whereIn('o.IdOperador', $operadoresIds)
                ->pluck('i.Nombre', 'o.IdOperador')->toArray();
            $nombresOperadores = $ops;
        }

        $formatear = function($paginados) use ($nombresOperadores) {
            $paginados->getCollection()->transform(function($s) use ($nombresOperadores) {
                $s->solicitante_nombre = $nombresOperadores[$s->IdOperadorSolicita] ?? 'Desconocido';
                return $s;
            });
            return $paginados;
        };

        return \Inertia\Inertia::render('Gestion/Inventario/Precios/MisSolicitudes', [
            'pendientes' => $formatear($pendientes),
            'aprobadas' => $formatear($aprobadas),
            'filtros' => ['search' => $search],
        ]);
    }
}