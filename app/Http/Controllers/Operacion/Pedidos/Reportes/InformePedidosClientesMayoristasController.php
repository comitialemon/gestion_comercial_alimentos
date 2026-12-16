<?php

namespace App\Http\Controllers\Operacion\Pedidos\Reportes;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoCliente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;

class InformePedidosClientesMayoristasController extends Controller
{
    public function index(Request $request)
    {
        $clienteId = session('cliente_id');
        $operadorId = session('operador_id');

        $operador = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador')
            ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
            ->where('todos_operador.IdOperador', $operadorId)
            ->first(['todos_identificador.Nombre as nombre']);

        $empresa = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT', 'Direccion', 'Fono']);

        $fechaSeleccionada = $request->get('fecha', Carbon::now('America/La_Paz')->format('Y-m-d'));
        $operadorFiltro    = $request->get('operador_id');
        $tipoUbicacion     = $request->get('tipo_ubicacion'); // 'ciudad' | 'provincia' | null

        $operadorFiltroNombre = null;
        if ($operadorFiltro) {
            $op = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as op')
                ->join('todos_identificador as iden', 'iden.IdIdentificador', '=', 'op.IdIdentificador')
                ->where('op.IdOperador', $operadorFiltro)
                ->first(['iden.Nombre as nombre']);
            $operadorFiltroNombre = $op ? $op->nombre : null;
        }

        $matriz = null;
        $detalle = null;
        $resumen = null;

        if ($fechaSeleccionada) {
            $datos = $this->obtenerDatosCombinados(
                $clienteId,
                $fechaSeleccionada,
                $operadorFiltro,
                $tipoUbicacion
            );
            $matriz = $datos['matriz'] ?? null;
            $detalle = $datos['detalle'] ?? null;
            $resumen = $datos['resumen'] ?? null;
        }

        return Inertia::render('Operacion/Pedidos/Reportes/InformePedidosClientesMayoristas', [
            'empresa'              => $empresa,
            'operador'             => $operador,
            'fechaSeleccionada'    => $fechaSeleccionada,
            'operadorFiltro'       => $operadorFiltro,
            'operadorFiltroNombre' => $operadorFiltroNombre,
            'tipoUbicacion'        => $tipoUbicacion,
            'matriz'               => $matriz,
            'detalle'              => $detalle,
            'resumen'              => $resumen,
        ]);
    }

    private function obtenerOperadoresConPedidos($clienteId, $fecha)
    {
        return DB::connection('mysql_gestion_comercial_alimentos')
            ->table('pedidos_clientes as pc')
            ->join('todos_operador as op', 'op.IdOperador', '=', 'pc.IdOperador')
            ->join('todos_identificador as iden', 'iden.IdIdentificador', '=', 'op.IdIdentificador')
            ->where('pc.IdCliente', $clienteId)
            ->whereDate('pc.FechaEntrega', $fecha)
            ->where('pc.ActivoInactivo', 1)
            ->whereNotNull('pc.IdOperador')
            ->groupBy('op.IdOperador', 'iden.Nombre')
            ->orderBy('iden.Nombre')
            ->get([
                'op.IdOperador as id',
                'iden.Nombre as nombre',
            ]);
    }

    public function buscarOperadores(Request $request)
    {
        $clienteId = session('cliente_id');
        $fecha = $request->get('fecha');
        $termino = $request->get('q', '');

        $query = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('pedidos_clientes as pc')
            ->join('todos_operador as op', 'op.IdOperador', '=', 'pc.IdOperador')
            ->join('todos_identificador as iden', 'iden.IdIdentificador', '=', 'op.IdIdentificador')
            ->where('pc.IdCliente', $clienteId)
            ->where('pc.ActivoInactivo', 1)
            ->whereNotNull('pc.IdOperador');

        if (!empty($fecha)) {
            $query->whereDate('pc.FechaEntrega', $fecha);
        }

        if (!empty($termino)) {
            $query->where('iden.Nombre', 'LIKE', '%' . $termino . '%');
        }

        $operadores = $query
            ->groupBy('op.IdOperador', 'iden.Nombre')
            ->orderBy('iden.Nombre')
            ->limit(20)
            ->get([
                'op.IdOperador as id',
                'iden.Nombre as nombre',
            ]);

        return response()->json([
            'success' => true,
            'operadores' => $operadores,
        ]);
    }

    /**
     * Aplica el filtro de Ciudad/Provincia a una query de PedidoCliente.
     * Criterio: si el usuario eligió "ciudad", solo se incluyen pedidos cuyo
     * IdOperador tenga Ciudad = 1 en operacion_pedidos_operadores_clientes
     * (mismo criterio que la pantalla). Igual para provincia.
     */
    private function filtrarPorUbicacion($query, $tipoUbicacion, $clienteId)
    {
        if ($tipoUbicacion !== 'ciudad' && $tipoUbicacion !== 'provincia') {
            return $query;
        }

        $campo = $tipoUbicacion === 'ciudad' ? 'Ciudad' : 'Provincia';

        $operadoresPermitidos = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('operacion_pedidos_operadores_clientes')
            ->where($campo, 1)
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->whereNotNull('IdOperador')
            ->pluck('IdOperador')
            ->unique()
            ->values()
            ->toArray();

        if (empty($operadoresPermitidos)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('IdOperador', $operadoresPermitidos);
    }

    private function obtenerDatosCombinados($clienteId, $fecha, $operadorFiltro = null, $tipoUbicacion = null)
    {
        $query = PedidoCliente::where('IdCliente', $clienteId)
            ->whereDate('FechaEntrega', $fecha)
            ->where('ActivoInactivo', 1)
            ->with([
                'sucursal',
                'operador.identificador',
                'detalles.contenedor',
                'detalles.producto'
            ]);

        if (!empty($operadorFiltro)) {
            $query->where('IdOperador', $operadorFiltro);
        }

        // ✅ FILTRO CIUDAD / PROVINCIA (centralizado)
        $query = $this->filtrarPorUbicacion($query, $tipoUbicacion, $clienteId);

        $pedidos = $query
            ->orderBy('IdSucursal')
            ->orderBy('NumeroPedido')
            ->get();

        if ($pedidos->isEmpty()) {
            return ['matriz' => null, 'detalle' => null, 'resumen' => null];
        }

        $productosUnicos = [];
        foreach ($pedidos as $pedido) {
            foreach ($pedido->detalles as $detalle) {
                $id = $detalle->IdProducto;
                if (!isset($productosUnicos[$id])) {
                    $productosUnicos[$id] = [
                        'id' => $id,
                        'nombre' => $detalle->producto->Descripcion ?? 'Sin nombre',
                        'orden' => $detalle->producto->OrdenInformes ?? 0
                    ];
                }
            }
        }

        usort($productosUnicos, function($a, $b) {
            return $a['orden'] <=> $b['orden'];
        });
        $productosUnicos = array_values($productosUnicos);

        $matriz = $this->construirMatrizJerarquica($pedidos, $productosUnicos);
        $detalle = $this->construirDetalleCompleto($pedidos);
        $resumen = $this->calcularResumenGeneral($pedidos);

        return ['matriz' => $matriz, 'detalle' => $detalle, 'resumen' => $resumen];
    }

    private function construirMatrizJerarquica($pedidos, $productos)
    {
        $sucursales = [];
        $numProductos = count($productos);
        $totalesGenerales = array_fill(0, $numProductos, 0);
        $totalGeneral = 0;
        
        foreach ($pedidos as $pedido) {
            $sucursalNombre = $pedido->sucursal->Nombre ?? 'Sin sucursal';
            $operadorNombre = $pedido->operador->identificador->Nombre ?? 'Sin operador';
            
            if (!isset($sucursales[$sucursalNombre])) {
                $sucursales[$sucursalNombre] = [
                    'nombre' => $sucursalNombre,
                    'operadores' => [],
                    'subtotal' => array_fill(0, $numProductos, 0),
                    'total_sucursal' => 0
                ];
            }
            
            if (!isset($sucursales[$sucursalNombre]['operadores'][$operadorNombre])) {
                $sucursales[$sucursalNombre]['operadores'][$operadorNombre] = [
                    'nombre' => $operadorNombre,
                    'valores' => array_fill(0, $numProductos, 0),
                    'total' => 0
                ];
            }
            
            foreach ($pedido->detalles as $detalle) {
                $indice = array_search($detalle->IdProducto, array_column($productos, 'id'));
                if ($indice !== false) {
                    $cantidad = floatval($detalle->Cantidad);
                    
                    $sucursales[$sucursalNombre]['operadores'][$operadorNombre]['valores'][$indice] += $cantidad;
                    $sucursales[$sucursalNombre]['operadores'][$operadorNombre]['total'] += $cantidad;
                    $sucursales[$sucursalNombre]['subtotal'][$indice] += $cantidad;
                    $sucursales[$sucursalNombre]['total_sucursal'] += $cantidad;
                    $totalesGenerales[$indice] += $cantidad;
                    $totalGeneral += $cantidad;
                }
            }
        }
        
        foreach ($sucursales as &$sucursal) {
            $sucursal['operadores'] = array_values($sucursal['operadores']);
        }
        
        return [
            'productos' => $productos,
            'sucursales' => array_values($sucursales),
            'totales_generales' => $totalesGenerales,
            'total_general' => $totalGeneral
        ];
    }

    private function construirDetalleCompleto($pedidos)
    {
        $detalle = [];
        
        foreach ($pedidos as $pedido) {
            $sucursalNombre = $pedido->sucursal->Nombre ?? 'Sin sucursal';
            $operadorNombre = $pedido->operador->identificador->Nombre ?? 'Sin operador';
            
            if (!isset($detalle[$sucursalNombre])) {
                $detalle[$sucursalNombre] = [
                    'sucursal' => $sucursalNombre,
                    'operadores' => [],
                    'total_sucursal' => 0
                ];
            }
            
            if (!isset($detalle[$sucursalNombre]['operadores'][$operadorNombre])) {
                $detalle[$sucursalNombre]['operadores'][$operadorNombre] = [
                    'nombre' => $operadorNombre,
                    'pedidos' => [],
                    'total_operador' => 0
                ];
            }
            
            $pedidoData = [
                'numero' => $pedido->NumeroPedido ?? '000000',
                'fecha_pedido' => $pedido->FechaPedido ? Carbon::parse($pedido->FechaPedido)->format('d/m/Y H:i') : 'No definida',
                'fecha_entrega' => $pedido->FechaEntrega ? Carbon::parse($pedido->FechaEntrega)->format('d/m/Y') : 'No definida',
                'operador' => $pedido->operador->identificador->Nombre ?? 'Sin operador',
                'contenedores' => [],
                'total_pedido' => 0
            ];
            
            $detallesAgrupados = $pedido->detalles
                ->groupBy('OrdenContenedor')
                ->sortKeys();
            
            foreach ($detallesAgrupados as $orden => $items) {
                $primerItem = $items->first();
                $contenedor = $primerItem->contenedor;
                
                $totalContenedor = $items->sum(function ($it) {
                    return floatval($it->Cantidad);
                });
                
                $pedidoData['contenedores'][] = [
                    'orden' => intval($orden),
                    'codigo' => $contenedor->Codigo ?? '-',
                    'nombre' => $contenedor->Nombre ?? ('Contenedor ' . ($contenedor->Codigo ?? '-')),
                    'capacidad' => $contenedor->CapacidadTotal ?? 0,
                    'productos' => $items->map(function ($item) {
                        return [
                            'nombre' => $item->producto->Descripcion ?? 'Sin nombre',
                            'cantidad' => floatval($item->Cantidad),
                        ];
                    })->values()->toArray(),
                    'total' => $totalContenedor,
                ];
                
                $pedidoData['total_pedido'] += $totalContenedor;
            }
            
            $detalle[$sucursalNombre]['operadores'][$operadorNombre]['pedidos'][] = $pedidoData;
            $detalle[$sucursalNombre]['operadores'][$operadorNombre]['total_operador'] += $pedidoData['total_pedido'];
            $detalle[$sucursalNombre]['total_sucursal'] += $pedidoData['total_pedido'];
        }
        
        foreach ($detalle as &$sucursal) {
            $sucursal['operadores'] = array_values($sucursal['operadores']);
        }
        
        return array_values($detalle);
    }

    private function calcularResumenGeneral($pedidos)
    {
        $totalUnidades = 0;
        $totalSucursales = [];
        $totalOperadores = [];
        $totalPedidos = 0;
        $totalContenedores = [];
        
        foreach ($pedidos as $pedido) {
            $totalUnidades += $pedido->detalles->sum('Cantidad');
            $totalSucursales[$pedido->IdSucursal] = true;
            $totalOperadores[$pedido->IdOperador] = true;
            $totalPedidos++;
            
            foreach ($pedido->detalles as $detalle) {
                $totalContenedores[$detalle->IdContenedor] = true;
            }
        }
        
        return [
            'total_unidades' => $totalUnidades,
            'total_sucursales' => count($totalSucursales),
            'total_operadores' => count($totalOperadores),
            'total_pedidos' => $totalPedidos,
            'total_contenedores' => count($totalContenedores),
        ];
    }

    // =============================================
    // PDF - SOLO RESUMEN (MATRIZ)
    // =============================================
    public function exportarPdfResumen(Request $request)
    {
        $request->validate([
            'fecha'          => 'required|date',
            'operador_id'    => 'nullable|integer',
            'tipo_ubicacion' => 'nullable|in:ciudad,provincia',
        ]);

        $clienteId      = session('cliente_id');
        $operadorId     = session('operador_id');
        $fecha          = $request->fecha;
        $operadorFiltro = $request->operador_id;
        $tipoUbicacion  = $request->tipo_ubicacion;

        $datos = $this->obtenerDatosCombinados(
            $clienteId,
            $fecha,
            $operadorFiltro,
            $tipoUbicacion
        );
        
        if (!$datos['matriz']) {
            return redirect()->back()->with('error', 'No hay datos para la fecha seleccionada.');
        }

        $empresa = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT', 'Direccion', 'Fono']);

        $operador = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador')
            ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
            ->where('todos_operador.IdOperador', $operadorId)
            ->first(['todos_identificador.Nombre as nombre']);

        $pdf = new \TCPDF('L', 'mm', 'Legal', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();

        $primerPedido = $datos['detalle'][0]['operadores'][0]['pedidos'][0] ?? null;
        $fechaPedido = $primerPedido ? $primerPedido['fecha_pedido'] : Carbon::parse($fecha)->format('d/m/Y H:i');
        $fechaEntrega = $primerPedido ? $primerPedido['fecha_entrega'] : Carbon::parse($fecha)->format('d/m/Y');
        $fechaImpresion = Carbon::now('America/La_Paz')->format('d/m/Y H:i');

        $html = '
        <!DOCTYPE html>
        <html>
        <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: helvetica, sans-serif; font-size: 9px; color: #333; }
            .header {
                border-bottom: 3px solid #1a237e;
                padding-bottom: 6px;
                margin-bottom: 8px;
                width: 100%;
            }
            .header-table {
                width: 100%;
                border-collapse: collapse;
            }
            .header-table td {
                vertical-align: top;
                padding: 0;
                margin: 0;
            }
            .header-left {
                text-align: left;
                width: 45%;
            }
            .header-right {
                text-align: right;
                width: 55%;
            }
            .header-left .fecha-item {
                font-size: 8.5px;
                color: #333;
                padding: 1.5px 0;
                line-height: 1.2;
            }
            .header-left .fecha-item strong {
                color: #1a237e;
                font-weight: bold;
            }
            .header-right h1 {
                font-size: 18px;
                font-weight: bold;
                margin: 0;
                padding: 0;
                color: #1a237e;
                letter-spacing: 1px;
                line-height: 1.1;
            }
            .header-right .empresa {
                font-size: 12px;
                font-weight: bold;
                margin: 2px 0 0 0;
                padding: 0;
                color: #333;
                line-height: 1.1;
            }
            .seccion-titulo {
                font-size: 12px;
                font-weight: bold;
                background: #e3f2fd;
                padding: 3px 8px;
                margin: 10px 0 5px 0;
                border-left: 4px solid #1a237e;
                color: #0d47a1;
                border-radius: 2px;
                clear: both;
            }
            .matriz-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 7px;
                margin: 4px 0;
            }
            .matriz-table th {
                background: #d9e1f2;
                border: 1px solid #999;
                padding: 4px 3px;
                text-align: center;
                font-weight: bold;
                font-size: 6.5px;
                color: #1a237e;
            }
            .matriz-table td {
                border: 1px solid #999;
                padding: 3px 2px;
                text-align: center;
            }
            .matriz-table .sucursal-titulo {
                background: #e8eaf6;
                font-weight: bold;
                font-size: 10px;
                padding: 5px 8px;
                text-align: left;
                color: #1a237e;
                border-left: 3px solid #1a237e;
            }
            .matriz-table .operador-fila td {
                border-top: none;
            }
            .matriz-table .operador-nombre {
                text-align: left;
                padding-left: 20px;
                font-weight: normal;
                font-size: 7.5px;
                border-top: none;
                color: #555;
                background: #fafafa;
            }
            .matriz-table .operador-cantidad {
                border-top: none;
                font-size: 7px;
                background: #fafafa;
            }
            .matriz-table .operador-total {
                border-top: none;
                font-weight: bold;
                font-size: 7px;
                background: #fafafa;
            }
            .matriz-table .subtotal td {
                background: #e8f5e9;
                font-weight: bold;
                font-size: 7.5px;
                color: #1b5e20;
            }
            .matriz-table .total td {
                background: #fff3e0;
                font-weight: bold;
                font-size: 8px;
                color: #e65100;
            }
            .pie-pagina {
                font-size: 7px;
                text-align: center;
                margin-top: 10px;
                color: #999;
                border-top: 1px solid #ddd;
                padding-top: 5px;
            }
        </style>
        </head>
        <body>
        
        <div class="header">
            <table class="header-table">
                <tr>
                    <td class="header-left">
                        <div class="fecha-item"><strong>Fecha Pedido:</strong> ' . $fechaPedido . '</div>
                        <div class="fecha-item"><strong>Fecha Entrega:</strong> ' . $fechaEntrega . '</div>
                        <div class="fecha-item"><strong>Fecha Impresion:</strong> ' . $fechaImpresion . '</div>
                    </td>
                    <td class="header-right">
                        <h1>PEDIDO DE PRODUCTOS</h1>
                        <div class="empresa">' . htmlspecialchars($empresa->Nombre ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                    </td>
                </tr>
            </table>
        </div>
        ';

        $html .= '<div class="seccion-titulo">RESUMEN POR SUCURSAL Y OPERADOR</div>';
        $html .= $this->generarHTMLMatriz($datos['matriz']);
        $html .= '<div class="pie-pagina">Documento generado automaticamente por el sistema - ' . $fechaImpresion . '</div>';

        $html .= '</body></html>';

        $pdf->writeHTML($html, true, false, true, false, '');

        $nombreArchivo = 'Resumen_Pedidos_' . $fecha . '.pdf';
        $pdf->Output($nombreArchivo, 'D');
        exit();
    }

    // =============================================
    // PDF - DETALLE
    // =============================================
    public function exportarPdfDetalle(Request $request)
    {
        $request->validate([
            'fecha'          => 'required|date',
            'operador_id'    => 'nullable|integer',
            'tipo_ubicacion' => 'nullable|in:ciudad,provincia',
        ]);

        $clienteId      = session('cliente_id');
        $operadorId     = session('operador_id');
        $fecha          = $request->fecha;
        $operadorFiltro = $request->operador_id;
        $tipoUbicacion  = $request->tipo_ubicacion;

        $query = PedidoCliente::where('IdCliente', $clienteId)
            ->whereDate('FechaEntrega', $fecha)
            ->where('ActivoInactivo', 1)
            ->with([
                'sucursal',
                'operador.identificador',
                'detalles.producto',
                'detalles.contenedor.tipoContenedor',
                'detalles.subClienteOperador.identificador',
            ]);

        if (!empty($operadorFiltro)) {
            $query->where('IdOperador', $operadorFiltro);
        }

        // ✅ FILTRO CIUDAD / PROVINCIA
        $query = $this->filtrarPorUbicacion($query, $tipoUbicacion, $clienteId);

        $pedidos = $query
            ->orderBy('IdSucursal')
            ->orderBy('NumeroPedido')
            ->get();

        if ($pedidos->isEmpty()) {
            return redirect()->back()->with('error', 'No hay datos para los filtros seleccionados.');
        }

        $empresa = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT', 'Direccion', 'Fono']);

        $pdf = new \TCPDF('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 12);

        // ============================================================
        // RECORRER CADA PEDIDO
        // ============================================================
        foreach ($pedidos as $index => $pedido) {

            $pdf->AddPage();

            // ============================================================
            // HEADER EMPRESA
            // ============================================================
            $y = 8;

            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 5, mb_strtoupper($empresa->Nombre ?? 'EMPRESA', 'UTF-8'), 0, 1, 'C');
            $y += 5;

            $pdf->SetFont('helvetica', '', 7.5);
            if (!empty($pedido->sucursal->Nombre)) {
                $pdf->SetXY(10, $y);
                $pdf->Cell(196, 3.5, $pedido->sucursal->Nombre, 0, 1, 'C');
                $y += 3.5;
            }
            if (!empty($pedido->sucursal->Direccion)) {
                $pdf->SetXY(10, $y);
                $pdf->Cell(196, 3.5, $pedido->sucursal->Direccion, 0, 1, 'C');
                $y += 3.5;
            }
            if (!empty($empresa->NIT)) {
                $pdf->SetXY(10, $y);
                $pdf->Cell(196, 3.5, 'NIT: ' . $empresa->NIT, 0, 1, 'C');
                $y += 3.5;
            }

            $y += 2;
            $pdf->SetDrawColor(180, 180, 180);
            $pdf->Line(10, $y, 206, $y);
            $y += 5;

            // ============================================================
            // TÍTULO
            // ============================================================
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

            // ============================================================
            // INFO PEDIDO EN 2 COLUMNAS
            // ============================================================
            $pdf->SetFont('helvetica', '', 8);

            $colIzq_label = 12;
            $colIzq_valor = 45;
            $colDer_label = 108;
            $colDer_valor = 138;
            $yInfo = $y;
            $altoFila = 5;

            // COLUMNA IZQUIERDA
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colIzq_label, $yInfo);
            $pdf->Cell(33, $altoFila, 'Fecha Pedido:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($colIzq_valor, $yInfo);
            $pdf->Cell(60, $altoFila, $pedido->FechaPedido ? Carbon::parse($pedido->FechaPedido)->format('d/m/Y H:i') : '-', 0, 0, 'L');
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
            $pdf->Cell(60, $altoFila, $pedido->operador->identificador->Nombre ?? 'Sin operador', 0, 0, 'L');
            $yInfo += $altoFila;

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colIzq_label, $yInfo);
            $pdf->Cell(33, $altoFila, 'Sucursal:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($colIzq_valor, $yInfo);
            $pdf->Cell(60, $altoFila, $pedido->sucursal->Nombre ?? 'Sin sucursal', 0, 0, 'L');
            $yInfo += $altoFila;

            // ============================================================
            // COLUMNA DERECHA
            // ============================================================
            $yInfoDer = $y;

            // Estado
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colDer_label, $yInfoDer);
            $pdf->Cell(30, $altoFila, 'Estado:', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetXY($colDer_valor, $yInfoDer);
            $pdf->Cell(58, $altoFila, $pedido->EstadoPedido ?? 'Pendiente', 0, 0, 'L');
            $yInfoDer += $altoFila;

            // TIPO PRECIO (CF / SF EN NEGRILLA Y MAYÚSCULA)
            $tipoPrecioLabel = ($pedido->TipoPrecio === 'con_factura') ? 'CF' : 'SF';

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colDer_label, $yInfoDer);
            $pdf->Cell(30, $altoFila, 'Documento:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colDer_valor, $yInfoDer);
            $pdf->Cell(58, $altoFila, $tipoPrecioLabel, 0, 0, 'L');
            $yInfoDer += $altoFila;

            // ============================================================
            // CONFIG OPERADOR (Destino / Ciudad / Provincia)
            // ============================================================
            $configOperador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('operacion_pedidos_operadores_clientes')
                ->where('IdOperador', $pedido->IdOperador)
                ->first();

            $destino = null;
            $tipoUbicacionTexto = null;

            if ($configOperador) {
                $ubicaciones = [];
                if ($configOperador->Ciudad == 1) $ubicaciones[] = 'Ciudad';
                if ($configOperador->Provincia == 1) $ubicaciones[] = 'Provincia';

                $tipoUbicacionTexto = !empty($ubicaciones) ? implode(' / ', $ubicaciones) : null;

                $destinoRaw = $configOperador->Destino ?? null;
                $destino = trim((string) ($destinoRaw ?? ''));
                if ($destino === '') {
                    $destino = null;
                }
            }

            // DESTINO
            if (!empty($destino)) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetXY($colDer_label, $yInfoDer);
                $pdf->Cell(30, $altoFila, 'Destino:', 0, 0, 'L');
                $pdf->SetFont('helvetica', '', 8);
                $pdf->SetXY($colDer_valor, $yInfoDer);
                $pdf->Cell(68, $altoFila, $destino, 0, 0, 'L');
                $yInfoDer += $altoFila;
            }

            // TIPO (CIUDAD / PROVINCIA)
            if (!empty($tipoUbicacionTexto)) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetXY($colDer_label, $yInfoDer);
                $pdf->Cell(30, $altoFila, 'Tipo:', 0, 0, 'L');
                $pdf->SetFont('helvetica', '', 8);
                $pdf->SetXY($colDer_valor, $yInfoDer);
                $pdf->Cell(58, $altoFila, $tipoUbicacionTexto, 0, 0, 'L');
                $yInfoDer += $altoFila;
            }

            // TIPO DE ENTREGA
            $tipoEntregaTexto = ($pedido->TipoEntrega === 'recojo_fabrica') ? 'RECOJO EN FÁBRICA' : 'ENVÍO';
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($colDer_label, $yInfoDer);
            $pdf->Cell(30, $altoFila, 'Entrega:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 8); 
            $pdf->SetXY($colDer_valor, $yInfoDer);
            $pdf->Cell(58, $altoFila, $tipoEntregaTexto, 0, 0, 'L'); 
            $yInfoDer += $altoFila;

            // SUCURSAL DE ENTREGA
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

            // ============================================================
            // OBSERVACIONES
            // ============================================================
            if (!empty($pedido->Observaciones)) {
                $pdf->SetDrawColor(251, 191, 36);
                $pdf->SetFillColor(255, 251, 235);

                $pdf->SetFont('helvetica', '', 7.5);
                $alturaTexto = $pdf->getStringHeight(180, $pedido->Observaciones);
                $alturaCaja  = max(12, 6 + $alturaTexto + 3);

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
            // SEPARAR REJILLAS DE CONTENEDORES NORMALES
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

            // NORMALES
            $detallesAgrupadosNormales = $detallesNormales
                ->groupBy('OrdenContenedor')
                ->map(function ($items, $orden) {
                    $primerItem = $items->first();
                    $contenedor = $primerItem->contenedor;

                    $totalUnidadesContenedor = $items->sum('Cantidad');
                    $subtotal = $items->sum(fn ($item) => $item->Cantidad * $item->Precio);

                    $subCliente = $primerItem->subClienteOperador;
                    $subClienteNombre = $subCliente
                        ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                        : null;

                    return [
                        'OrdenContenedor' => intval($orden),
                        'IdContenedor'    => $primerItem->IdContenedor,
                        'Codigo'          => $contenedor ? $contenedor->Codigo : '-',
                        'CapacidadTotal'  => $contenedor ? $contenedor->CapacidadTotal : 0,
                        'EsProductoUnico' => false,
                        'SubClienteNombre'=> $subClienteNombre,
                        'CantidadRejillas'=> 0,
                        'productos' => $items->map(function ($item) {
                            return [
                                'IdProducto'         => $item->IdProducto,
                                'Codigo'             => $item->producto ? $item->producto->Codigo : '-',
                                'Descripcion'        => $item->producto ? $item->producto->Descripcion : '-',
                                'Cantidad'           => $item->Cantidad,
                                'CantidadPorRejilla' => (float) $item->Cantidad,
                                'CantidadRejillas'   => 0,
                                'Precio'             => $item->Precio,
                                'Subtotal'           => $item->Cantidad * $item->Precio,
                            ];
                        })->values()->toArray(),
                        'total_unidades' => $totalUnidadesContenedor,
                        'subtotal'       => $subtotal,
                    ];
                })
                ->values();

            // REJILLAS
            $detallesAgrupadosRejillas = $detallesRejillas
                ->groupBy(function ($item) {
                    $subClienteId = $item->IdSubClienteOperador ?? 'sin_sub';
                    return $item->IdContenedor . '_' . $item->IdProducto . '_' . $subClienteId;
                })
                ->map(function ($items) {
                    $primerItem = $items->first();
                    $contenedor = $primerItem->contenedor;

                    $producto            = $primerItem->producto;
                    $cantidadPorRejilla  = (float) $primerItem->Cantidad;
                    $cantidadRejillas    = $items->count();
                    $totalUnidades       = $items->sum('Cantidad');
                    $precioUnitario      = (float) $primerItem->Precio;
                    $subtotal            = $items->sum(fn ($item) => $item->Cantidad * $item->Precio);

                    $subCliente = $primerItem->subClienteOperador;
                    $subClienteNombre = $subCliente
                        ? ($subCliente->Alias ?: ($subCliente->identificador->Nombre ?? null))
                        : null;

                    $ordenMin = $items->min('OrdenContenedor');

                    return [
                        'OrdenContenedor' => intval($ordenMin),
                        'IdContenedor'    => $primerItem->IdContenedor,
                        'Codigo'          => $contenedor ? $contenedor->Codigo : '-',
                        'CapacidadTotal'  => 0,
                        'EsProductoUnico' => true,
                        'SubClienteNombre'=> $subClienteNombre,
                        'CantidadRejillas'=> $cantidadRejillas,
                        'productos' => [[
                            'IdProducto'         => $primerItem->IdProducto,
                            'Codigo'             => $producto ? $producto->Codigo : '-',
                            'Descripcion'        => $producto ? $producto->Descripcion : '-',
                            'Cantidad'           => $totalUnidades,
                            'CantidadPorRejilla' => $cantidadPorRejilla,
                            'CantidadRejillas'   => $cantidadRejillas,
                            'Precio'             => $precioUnitario,
                            'Subtotal'           => $subtotal,
                        ]],
                        'total_unidades' => $totalUnidades,
                        'subtotal'       => $subtotal,
                    ];
                })
                ->values();

            $detallesAgrupados = $detallesAgrupadosNormales
                ->concat($detallesAgrupadosRejillas)
                ->sortBy('OrdenContenedor')
                ->values();

            // ============================================================
            // CABECERA TABLA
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
            $pdf->Cell(8,  5, '#',            'TB', 0, 'C', 1);
            $pdf->Cell(72, 5, 'PRODUCTO',     'TB', 0, 'L', 1);
            $pdf->Cell(24, 5, 'CANTIDAD',     'TB', 0, 'C', 1);
            $pdf->Cell(30, 5, 'PRECIO UNIT.', 'TB', 0, 'C', 1);
            $pdf->Cell(62, 5, 'SUBTOTAL',     'TB', 1, 'C', 1);
            $y += 5;

            $pdf->SetFont('helvetica', '', 7);
            $contador = 0;

            // ============================================================
            // LISTA POR CONTENEDOR
            // ============================================================
            foreach ($detallesAgrupados as $idx => $grupo) {
                $esRejilla = !empty($grupo['EsProductoUnico']);
                $espacioNecesario = 6 + 4 + 4 + 4.5;

                if ((270 - $y) < $espacioNecesario) {
                    $pdf->AddPage();
                    $y = 15;

                    $pdf->SetFont('helvetica', 'B', 7);
                    $pdf->SetFillColor(240, 240, 240);
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetDrawColor(180, 180, 180);

                    $pdf->SetXY(10, $y);
                    $pdf->Cell(8,  5, '#',            'TB', 0, 'C', 1);
                    $pdf->Cell(72, 5, 'PRODUCTO',     'TB', 0, 'L', 1);
                    $pdf->Cell(24, 5, 'CANTIDAD',     'TB', 0, 'C', 1);
                    $pdf->Cell(30, 5, 'PRECIO UNIT.', 'TB', 0, 'C', 1);
                    $pdf->Cell(62, 5, 'SUBTOTAL',     'TB', 1, 'C', 1);
                    $y += 5;

                    $pdf->SetFont('helvetica', '', 7);
                }

                if ($idx > 0 && (270 - $y) > $espacioNecesario) {
                    $y += 3;
                }

                // HEADER CONTENEDOR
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
                    $pdf->Cell(86,  6, '  ' . $grupo['CantidadRejillas'] . ' rejilla(s)   ', 'R', 1, 'R', 1);
                } else {
                    $pdf->Cell(110, 6, '  [' . $grupo['Codigo'] . ']  #' . $grupo['OrdenContenedor'], 'L', 0, 'L', 1);
                    $pdf->Cell(86,  6, 'Cap: ' . number_format($grupo['CapacidadTotal'], 0, ',', '.') . ' und   ', 'R', 1, 'R', 1);
                }
                $y += 6;

                if (!empty($grupo['SubClienteNombre'])) {
                    $pdf->SetFont('helvetica', 'I', 7);
                    $pdf->SetTextColor(80, 80, 80);
                    $pdf->SetXY(10, $y);
                    $pdf->Cell(196, 4, '  Subcliente: ' . $grupo['SubClienteNombre'], 'LR', 1, 'L', 1);
                    $y += 4;
                    $pdf->SetFont('helvetica', '', 7);
                    $pdf->SetTextColor(0, 0, 0);
                }

                // FILAS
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
                        $pdf->Cell(8,  5, '#',            'TB', 0, 'C', 1);
                        $pdf->Cell(72, 5, 'PRODUCTO',     'TB', 0, 'L', 1);
                        $pdf->Cell(24, 5, 'CANTIDAD',     'TB', 0, 'C', 1);
                        $pdf->Cell(30, 5, 'PRECIO UNIT.', 'TB', 0, 'C', 1);
                        $pdf->Cell(62, 5, 'SUBTOTAL',     'TB', 1, 'C', 1);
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
                        $nombreProducto .= '  (' . $producto['CantidadRejillas'] . ' rej. x ' . number_format($producto['CantidadPorRejilla'], 0, ',', '.') . ')';
                    }

                    $pdf->SetXY(10, $y);
                    $pdf->Cell(8,  4, $contador . '.',                                       'LR', 0, 'C', $fill);
                    $pdf->Cell(72, 4, ' ' . $nombreProducto,                                 'LR', 0, 'L', $fill);
                    $pdf->Cell(24, 4, number_format($producto['Cantidad'], 0, ',', '.'),     'LR', 0, 'C', $fill);
                    $pdf->Cell(30, 4, number_format($producto['Precio'], 2, ',', '.'),       'LR', 0, 'C', $fill);
                    $pdf->Cell(62, 4, number_format($producto['Subtotal'], 2, ',', '.'),     'LR', 1, 'C', $fill);
                    $y += 4;
                    $fill = !$fill;
                }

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
                $pdf->Cell(8,  4.5, '',                                            'LRB', 0, 'C', 1);
                $pdf->Cell(72, 4.5, $textoTotal,                                   'LRB', 0, 'R', 1);
                $pdf->Cell(24, 4.5, number_format($grupo['total_unidades'], 0, ',', '.'), 'LRB', 0, 'C', 1);
                $pdf->Cell(30, 4.5, '',                                            'LRB', 0, 'C', 1);
                $pdf->Cell(62, 4.5, 'Bs. ' . number_format($grupo['subtotal'], 2, ',', '.'), 'LRB', 1, 'C', 1);
                $y += 4.5;
            }

            $y += 5;

            // ============================================================
            // TOTALES DEL PEDIDO
            // ============================================================
            if ((270 - $y) < 30) {
                $pdf->AddPage();
                $y = 15;
            }

            $totalUnidades    = $pedido->detalles->sum('Cantidad');
            $totalContenedores= $detallesAgrupados->count();
            $totalGeneral     = $pedido->detalles->sum(fn ($item) => $item->Cantidad * $item->Precio);
            
            $totalConEnvio    = $totalGeneral + (float)$pedido->CostoEnvio;

            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetTextColor(0, 0, 0);

            $pdf->SetXY(10, $y);
            $pdf->Cell(98, 5, 'Total Contenedores: ' . number_format($totalContenedores, 0, ',', '.'), 0, 0, 'L');
            $pdf->Cell(98, 5, 'Total Unidades: ' . number_format($totalUnidades, 0, ',', '.'), 0, 0, 'L');
            $y += 6;

            $pdf->SetDrawColor(180, 180, 180);
            $pdf->Line(10, $y, 206, $y);
            $y += 4;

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
            $pdf->Cell(60, 7, 'Bs. ' . number_format($totalConEnvio, 2, ',', '.'), 0, 1, 'R');
            $y += 10;

            // ============================================================
            // RESUMEN POR TIPO
            // ============================================================
            if ((270 - $y) < 30) {
                $pdf->AddPage();
                $y = 15;
            }

            $resumenPorTipo = $detallesAgrupados
                ->groupBy('Codigo')
                ->map(function ($items, $codigo) {
                    $esRejilla = $items->first()['EsProductoUnico'] ?? false;

                    $cantidadContenedores = $esRejilla
                        ? $items->sum(fn ($item) => (int) ($item['CantidadRejillas'] ?? 1))
                        : $items->count();

                    return [
                        'Codigo'                => $codigo,
                        'cantidad_contenedores' => $cantidadContenedores,
                        'es_rejilla'            => $esRejilla,
                        'total_unidades'        => $items->sum('total_unidades'),
                        'subtotal'              => $items->sum('subtotal'),
                    ];
                })
                ->sortBy('Codigo')
                ->values();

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
            $pdf->Cell(30, 5, 'CANT.',      'TB', 0, 'C', 1);
            $pdf->Cell(30, 5, 'UNIDADES',   'TB', 0, 'C', 1);
            $pdf->Cell(46, 5, 'SUBTOTAL',   'TB', 1, 'C', 1);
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
                    $pdf->Cell(30, 5, 'CANT.',      'TB', 0, 'C', 1);
                    $pdf->Cell(30, 5, 'UNIDADES',   'TB', 0, 'C', 1);
                    $pdf->Cell(46, 5, 'SUBTOTAL',   'TB', 1, 'C', 1);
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

            // ============================================================
            // RESUMEN POR PRODUCTO
            // ============================================================
            $productosPedido = [];
            foreach ($pedido->detalles as $det) {
                $idProd = $det->IdProducto;
                if (!isset($productosPedido[$idProd])) {
                    $productosPedido[$idProd] = [
                        'nombre'   => $det->producto->Descripcion ?? 'Sin nombre',
                        'cantidad' => 0,
                        'orden'    => $det->producto->OrdenInformes ?? 0,
                    ];
                }
                $productosPedido[$idProd]['cantidad'] += floatval($det->Cantidad);
            }

            uasort($productosPedido, fn ($a, $b) => $a['orden'] <=> $b['orden']);
            $productosPedido   = array_values($productosPedido);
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

                $anchoNum       = 10;
                $anchoProducto  = 156;
                $anchoCantidad  = 30;

                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetFillColor(217, 225, 242);
                $pdf->SetTextColor(26, 35, 126);
                $pdf->SetDrawColor(120, 120, 120);
                $pdf->SetLineWidth(0.2);

                $pdf->SetXY(10, $y);
                $pdf->Cell($anchoNum,      6, '#',        1, 0, 'C', 1);
                $pdf->Cell($anchoProducto, 6, 'PRODUCTO', 1, 0, 'L', 1);
                $pdf->Cell($anchoCantidad, 6, 'CANTIDAD', 1, 1, 'C', 1);
                $y += 6;

                $pdf->SetFont('helvetica', '', 7.5);
                $pdf->SetTextColor(40, 40, 40);

                $sumaTotal     = 0;
                $contadorProd  = 0;
                $alturaFila    = 5;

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
                        $pdf->Cell($anchoNum,      6, '#',        1, 0, 'C', 1);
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
                    $pdf->Cell($anchoNum,      $alturaFila, $contadorProd,                                     1, 0, 'C', 0);
                    $pdf->Cell($anchoProducto, $alturaFila, ' ' . $nombre,                                     1, 0, 'L', 0);
                    $pdf->Cell($anchoCantidad, $alturaFila, number_format($prod['cantidad'], 2, ',', '.'),      1, 1, 'C', 0);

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

            // ============================================================
            // FIRMAS
            // ============================================================
            $y += 15;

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
        }

        // ============================================================
        // SALIDA
        // ============================================================
        if (ob_get_length()) {
            ob_end_clean();
        }

        $nombreArchivo = 'Detalle_Pedidos_' . $fecha . '.pdf';
        $pdf->Output($nombreArchivo, 'D');
        exit;
    }

    private function generarHTMLMatriz($matriz)
    {
        $numProductos = count($matriz['productos']);

        // Ancho útil real de la tabla (Legal horizontal 355.6 - márgenes 10+10) = 335.6
        $anchoUtil = 334;

        // 🔽 REDUCIDO 5mm respecto a la versión anterior
        $anchoSucursal = 37;   // antes 42  (-5mm)

        // 🔽 REDUCIDO 5mm respecto a la versión anterior
        $anchoColumna = 17;    // antes 22  (-5mm)

        // Si hay muchos productos, reducimos proporcionalmente para no desbordar
        if ($numProductos > 0) {
            $disponible = $anchoUtil - $anchoSucursal - $anchoColumna;
            $anchoProductoCalculado = floor(($disponible / $numProductos) * 10) / 10;
            $anchoProducto = min($anchoColumna, $anchoProductoCalculado);
        } else {
            $anchoProducto = $anchoColumna;
        }

        // TOTAL siempre igual al ancho de cada producto
        $anchoTotal = $anchoProducto;

        // Ancho real que ocupará la tabla (evita que TCPDF reparta sobrante)
        $anchoTablaReal = $anchoSucursal + ($anchoProducto * $numProductos) + $anchoTotal;

        $html = '<table class="matriz-table" style="width:' . $anchoTablaReal . 'mm; border-collapse:collapse; table-layout:fixed;">';

        // ================= ENCABEZADO =================
        $html .= '<thead><tr>';
        $html .= '<th style="width:' . $anchoSucursal . 'mm; text-align:left;">SUCURSAL</th>';

        foreach ($matriz['productos'] as $p) {
            $nombre = htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8');
            $nombre = str_replace(' ', '<br>', $nombre); // multilínea forzada

            $html .= '<th style="width:' . $anchoProducto . 'mm; '
                . 'word-wrap:break-word; white-space:normal; '
                . 'line-height:1.05; vertical-align:middle; text-align:center; font-size:6px;">'
                . $nombre . '</th>';
        }

        $html .= '<th style="width:' . $anchoTotal . 'mm; text-align:center;">TOTAL</th>';
        $html .= '</tr></thead><tbody>';

        $fechaFiltro = request('fecha');
        $esCiudad = (request('tipo_ubicacion') === 'ciudad');

        foreach ($matriz['sucursales'] as $sucursal) {
            $html .= '<tr><td class="sucursal-titulo" colspan="' . ($numProductos + 2) . '" style="width:' . $anchoTablaReal . 'mm;">'
                . htmlspecialchars($sucursal['nombre'], ENT_QUOTES, 'UTF-8') . '</td></tr>';

            foreach ($sucursal['operadores'] as $operador) {
                $html .= '<tr class="operador-fila">';
                $html .= '<td class="operador-nombre" style="width:' . $anchoSucursal . 'mm; word-wrap:break-word; white-space:normal;">'
                    . '<strong>- ' . htmlspecialchars($operador['nombre'], ENT_QUOTES, 'UTF-8') . '</strong></td>';

                foreach ($operador['valores'] as $valor) {
                    $html .= '<td class="operador-cantidad" style="width:' . $anchoProducto . 'mm;">'
                        . number_format($valor, 2) . '</td>';
                }

                $html .= '<td class="operador-total" style="width:' . $anchoTotal . 'mm;">'
                    . number_format($operador['total'], 2) . '</td>';
                $html .= '</tr>';

                // 🔥 SI ES CIUDAD, BUSCAMOS LAS SUCURSALES EN LA BD
                if ($esCiudad) {
                    $nombreOperador = trim($operador['nombre']);

                    $query = DB::connection('mysql_gestion_comercial_alimentos')
                        ->table('pedidos_clientes as p')
                        ->join('todos_operador as op', 'p.IdOperador', '=', 'op.IdOperador')
                        ->join('todos_identificador as iden', 'op.IdIdentificador', '=', 'iden.IdIdentificador')
                        ->join('pedidos_clientes_sucursales_entrega as s', 'p.IdSucursalEntrega', '=', 's.IdSucursalEntrega')
                        ->join('pedidos_clientes_detalle as d', 'p.IdPedidoCliente', '=', 'd.IdPedidoCliente')
                        ->join('inventario_productodetalle as prod', 'd.IdProducto', '=', 'prod.IdProducto')
                        ->where('iden.Nombre', 'LIKE', '%' . $nombreOperador . '%')
                        ->where('p.IdCliente', session('cliente_id'))
                        ->where('p.ActivoInactivo', 1)
                        ->where('p.TipoEntrega', 'envio');

                    if ($fechaFiltro) {
                        $query->whereDate('p.FechaEntrega', $fechaFiltro);
                    }

                    $sucursalesRaw = $query
                        ->select('s.Nombre as SucursalNombre', 'prod.IdProducto', 'prod.Descripcion as ProductoNombre', DB::raw('SUM(d.Cantidad) as TotalCantidad'))
                        ->groupBy('s.IdSucursalEntrega', 's.Nombre', 'prod.IdProducto', 'prod.Descripcion')
                        ->get();

                    $sucursalesAgrupadas = [];
                    foreach ($sucursalesRaw as $item) {
                        $sucursalesAgrupadas[$item->SucursalNombre][$item->ProductoNombre] = (float) $item->TotalCantidad;
                    }

                    foreach ($sucursalesAgrupadas as $nomSucursal => $productosCantidades) {
                        $html .= '<tr style="background-color:#fafafa;">';
                        $html .= '<td class="operador-nombre" style="width:' . $anchoSucursal . 'mm; padding-left:30px; font-style:italic; font-size:7px; color:#555; word-wrap:break-word; white-space:normal;">';
                        $html .= '↳ ' . htmlspecialchars($nomSucursal, ENT_QUOTES, 'UTF-8');
                        $html .= '</td>';

                        $totalSubSucursal = 0;
                        foreach ($matriz['productos'] as $p) {
                            $pNombre = $p['nombre'];
                            $cantidad = $productosCantidades[$pNombre] ?? 0;
                            $html .= '<td class="operador-cantidad" style="width:' . $anchoProducto . 'mm; font-style:italic; font-size:7px; color:#555;">'
                                . ($cantidad > 0 ? number_format($cantidad, 2) : '-') . '</td>';
                            $totalSubSucursal += $cantidad;
                        }
                        $html .= '<td class="operador-total" style="width:' . $anchoTotal . 'mm; font-style:italic; font-size:7px; color:#555;">'
                            . number_format($totalSubSucursal, 2) . '</td>';
                        $html .= '</tr>';
                    }
                }
            }

            $html .= '<tr class="subtotal">';
            $html .= '<td style="width:' . $anchoSucursal . 'mm; text-align:right;padding-right:10px;">SUBTOTAL</td>';
            foreach ($sucursal['subtotal'] as $valor) {
                $html .= '<td style="width:' . $anchoProducto . 'mm;">' . number_format($valor, 2) . '</td>';
            }
            $html .= '<td style="width:' . $anchoTotal . 'mm;">' . number_format($sucursal['total_sucursal'], 2) . '</td>';
            $html .= '</tr>';
        }

        $html .= '<tr class="total">';
        $html .= '<td style="width:' . $anchoSucursal . 'mm; text-align:right;padding-right:10px;">TOTAL GENERAL</td>';
        foreach ($matriz['totales_generales'] as $valor) {
            $html .= '<td style="width:' . $anchoProducto . 'mm;">' . number_format($valor, 2) . '</td>';
        }
        $html .= '<td style="width:' . $anchoTotal . 'mm;">' . number_format($matriz['total_general'], 2) . '</td>';
        $html .= '</tr>';

        $html .= '</tbody></table>';

        return $html;
    }

    private function generarHTMLDetalle($detalle)
    {
        $html = '';
        foreach ($detalle as $s) {
            $html .= '<div class="detalle-sucursal">SUCURSAL: ' . htmlspecialchars($s['sucursal'], ENT_QUOTES, 'UTF-8') . ' - Total: ' . number_format($s['total_sucursal'], 2) . ' und</div>';
            
            foreach ($s['operadores'] as $op) {
                $html .= '<div class="detalle-operador">OPERADOR: ' . htmlspecialchars($op['nombre'], ENT_QUOTES, 'UTF-8') . ' - Total: ' . number_format($op['total_operador'], 2) . ' und</div>';
                
                foreach ($op['pedidos'] as $p) {
                    $html .= '<div class="detalle-pedido">';
                    $html .= 'Pedido #' . $p['numero'];
                    $html .= ' | Fecha Pedido: ' . $p['fecha_pedido'];
                    $html .= ' | Fecha Entrega: ' . $p['fecha_entrega'];
                    $html .= ' | Total: ' . number_format($p['total_pedido'], 2) . ' und';
                    $html .= '</div>';
                    
                    foreach ($p['contenedores'] as $con) {
                        $html .= '<div class="detalle-contenedor">';
                        $html .= '<b>' . htmlspecialchars($con['nombre'], ENT_QUOTES, 'UTF-8') . '</b> (Cod: ' . $con['codigo'] . ' | Cap: ' . number_format($con['capacidad'], 0) . ' und)';
                        
                        foreach ($con['productos'] as $prod) {
                            $html .= '<div class="detalle-producto">- ' . htmlspecialchars($prod['nombre'], ENT_QUOTES, 'UTF-8') . ' <span class="cantidad">' . number_format($prod['cantidad'], 2) . ' und</span></div>';
                        }
                        
                        $html .= '<div class="detalle-total">TOTAL CONTENEDOR: ' . number_format($con['total'], 2) . ' und</div>';
                        $html .= '</div>';
                    }
                }
            }
        }
        return $html;
    }
    // =============================================
    // PDF - RESUMEN DE PRODUCTOS POR OPERADOR
    // =============================================
    public function exportarPdfResumenProductos(Request $request)
    {
        $request->validate([
            'fecha'          => 'required|date',
            'operador_id'    => 'nullable|integer',
            'tipo_ubicacion' => 'nullable|in:ciudad,provincia',
        ]);

        $clienteId      = session('cliente_id');
        $operadorId     = session('operador_id');
        $fecha          = $request->fecha;
        $operadorFiltro = $request->operador_id;
        $tipoUbicacion  = $request->tipo_ubicacion;

        $query = PedidoCliente::where('IdCliente', $clienteId)
            ->whereDate('FechaEntrega', $fecha)
            ->where('ActivoInactivo', 1)
            ->with([
                'sucursal',
                'operador.identificador',
                'detalles.producto',
            ]);

        if (!empty($operadorFiltro)) {
            $query->where('IdOperador', $operadorFiltro);
        }

        // ✅ FILTRO CIUDAD / PROVINCIA
        $query = $this->filtrarPorUbicacion($query, $tipoUbicacion, $clienteId);

        $pedidos = $query
            ->orderBy('IdSucursal')
            ->orderBy('IdOperador')
            ->orderBy('NumeroPedido')
            ->get();

        if ($pedidos->isEmpty()) {
            return redirect()->back()->with('error', 'No hay datos para los filtros seleccionados.');
        }

        $empresa = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT', 'Direccion', 'Fono']);

        $operadorLogueado = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador')
            ->join('todos_identificador', 'todos_operador.IdIdentificador', '=', 'todos_identificador.IdIdentificador')
            ->where('todos_operador.IdOperador', $operadorId)
            ->first(['todos_identificador.Nombre as nombre']);

        $pdf = new \TCPDF('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 12);

        $fechaImpresion = Carbon::now('America/La_Paz')->format('d/m/Y H:i');

        // ============================================================
        // AGRUPAR POR SUCURSAL + OPERADOR -> PRODUCTOS CONSOLIDADOS
        // ============================================================
        $agrupado = [];
        foreach ($pedidos as $pedido) {
            $sucNombre = $pedido->sucursal->Nombre ?? 'Sin sucursal';
            $opNombre  = $pedido->operador->identificador->Nombre ?? 'Sin operador';
            $opId      = $pedido->IdOperador;

            if (!isset($agrupado[$sucNombre])) {
                $agrupado[$sucNombre] = [];
            }
            if (!isset($agrupado[$sucNombre][$opId])) {
                $agrupado[$sucNombre][$opId] = [
                    'operador' => $opNombre,
                    'pedidos'  => 0,
                    'productos' => [],
                ];
            }

            $agrupado[$sucNombre][$opId]['pedidos']++;

            foreach ($pedido->detalles as $det) {
                $idProd = $det->IdProducto;
                if (!isset($agrupado[$sucNombre][$opId]['productos'][$idProd])) {
                    $agrupado[$sucNombre][$opId]['productos'][$idProd] = [
                        'nombre'   => $det->producto->Descripcion ?? 'Sin nombre',
                        'cantidad' => 0,
                        'orden'    => $det->producto->OrdenInformes ?? 0,
                    ];
                }
                $agrupado[$sucNombre][$opId]['productos'][$idProd]['cantidad'] += floatval($det->Cantidad);
            }
        }

        // Ordenar productos dentro de cada operador por OrdenInformes
        foreach ($agrupado as $sucNombre => &$operadores) {
            foreach ($operadores as &$op) {
                uasort($op['productos'], function ($a, $b) {
                    return $a['orden'] <=> $b['orden'];
                });
                $op['productos'] = array_values($op['productos']);
                $op['total'] = array_sum(array_column($op['productos'], 'cantidad'));
            }
        }
        unset($operadores, $op);

        // ============================================================
        // RENDER
        // ============================================================
        $pdf->AddPage();
        $y = 10;

        // -------- HEADER EMPRESA --------
        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->SetTextColor(26, 35, 126);
        $pdf->SetXY(10, $y);
        $pdf->Cell(196, 6, mb_strtoupper($empresa->Nombre ?? 'EMPRESA', 'UTF-8'), 0, 1, 'C');
        $y += 6;

        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(60, 60, 60);
        if (!empty($empresa->NIT)) {
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 4, 'NIT: ' . $empresa->NIT, 0, 1, 'C');
            $y += 4;
        }

        $y += 2;
        $pdf->SetDrawColor(26, 35, 126);
        $pdf->SetLineWidth(0.4);
        $pdf->Line(10, $y, 206, $y);
        $y += 6;

        // -------- TÍTULO --------
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(30, 60, 120);
        $pdf->SetXY(10, $y);
        $pdf->Cell(196, 7, 'RESUMEN DE PRODUCTOS POR OPERADOR', 0, 1, 'C');
        $y += 7;

        // -------- FILTROS / FECHA --------
        $pdf->SetFont('helvetica', '', 8.5);
        $pdf->SetTextColor(60, 60, 60);
        $pdf->SetXY(10, $y);
        $pdf->Cell(98, 4.5, 'Fecha Entrega: ' . Carbon::parse($fecha)->format('d/m/Y'), 0, 0, 'L');

        if (!empty($operadorFiltro)) {
            $opFiltroNombre = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as op')
                ->join('todos_identificador as iden', 'iden.IdIdentificador', '=', 'op.IdIdentificador')
                ->where('op.IdOperador', $operadorFiltro)
                ->value('iden.Nombre');
            $pdf->Cell(98, 4.5, 'Operador: ' . $opFiltroNombre, 0, 1, 'R');
        } else {
            $pdf->Cell(98, 4.5, 'Operador: Todos', 0, 1, 'R');
        }
        $y += 5;

        // ✅ Indicar ubicación en el PDF si aplica
        if (!empty($tipoUbicacion)) {
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 4, 'Ubicación: ' . ucfirst($tipoUbicacion), 0, 1, 'L');
            $y += 5;
        }

        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY(10, $y);
        $pdf->Cell(196, 4, 'Fecha Impresion: ' . $fechaImpresion, 0, 1, 'L');
        $y += 6;

        // ============================================================
        // POR CADA SUCURSAL -> POR CADA OPERADOR -> TABLA PRODUCTOS
        // ============================================================
        $anchoNum = 10;
        $anchoProducto = 156;
        $anchoCantidad = 30;

        foreach ($agrupado as $sucNombre => $operadores) {
            // Título de sucursal
            if ((270 - $y) < 20) {
                $pdf->AddPage();
                $y = 15;
            }

            $pdf->SetFont('helvetica', 'B', 11);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFillColor(26, 35, 126);
            $pdf->SetXY(10, $y);
            $pdf->Cell(196, 7, '  ' . mb_strtoupper($sucNombre, 'UTF-8'), 0, 1, 'L', 1);
            $y += 9;

            foreach ($operadores as $opId => $op) {
                // Espacio mínimo: título operador (7) + header (6) + 1 fila (5) + total (6) = 24
                $alturaMinima = 26;
                if ((270 - $y) < $alturaMinima) {
                    $pdf->AddPage();
                    $y = 15;
                }

                // Subtítulo operador
                $pdf->SetFont('helvetica', 'B', 10);
                $pdf->SetTextColor(20, 50, 110);
                $pdf->SetFillColor(225, 238, 255);
                $pdf->SetXY(10, $y);
                $pdf->Cell(140, 6, '  Operador: ' . $op['operador'], 'LTR', 0, 'L', 1);
                $pdf->Cell(56, 6, $op['pedidos'] . ' pedido' . ($op['pedidos'] !== 1 ? 's' : '') . '  ', 'LTR', 1, 'R', 1);
                $y += 6;

                // Cabecera tabla
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetFillColor(217, 225, 242);
                $pdf->SetTextColor(26, 35, 126);
                $pdf->SetDrawColor(120, 120, 120);
                $pdf->SetLineWidth(0.2);

                $pdf->SetXY(10, $y);
                $pdf->Cell($anchoNum,      6, '#',        1, 0, 'C', 1);
                $pdf->Cell($anchoProducto, 6, 'PRODUCTO', 1, 0, 'L', 1);
                $pdf->Cell($anchoCantidad, 6, 'CANTIDAD', 1, 1, 'C', 1);
                $y += 6;

                // Filas
                $pdf->SetFont('helvetica', '', 7.5);
                $pdf->SetTextColor(40, 40, 40);

                $contador = 0;
                $alturaFila = 5;

                foreach ($op['productos'] as $prod) {
                    if ((270 - $y) < ($alturaFila + 8)) {
                        $pdf->AddPage();
                        $y = 15;

                        // Reimprimir cabecera de operador en nueva página
                        $pdf->SetFont('helvetica', 'B', 9);
                        $pdf->SetTextColor(20, 50, 110);
                        $pdf->SetFillColor(225, 238, 255);
                        $pdf->SetXY(10, $y);
                        $pdf->Cell(196, 6, '  Operador: ' . $op['operador'] . ' (continuación)', 'LTR', 1, 'L', 1);
                        $y += 6;

                        $pdf->SetFont('helvetica', 'B', 8);
                        $pdf->SetFillColor(217, 225, 242);
                        $pdf->SetTextColor(26, 35, 126);
                        $pdf->SetDrawColor(120, 120, 120);
                        $pdf->SetXY(10, $y);
                        $pdf->Cell($anchoNum,      6, '#',        1, 0, 'C', 1);
                        $pdf->Cell($anchoProducto, 6, 'PRODUCTO', 1, 0, 'L', 1);
                        $pdf->Cell($anchoCantidad, 6, 'CANTIDAD', 1, 1, 'C', 1);
                        $y += 6;

                        $pdf->SetFont('helvetica', '', 7.5);
                        $pdf->SetTextColor(40, 40, 40);
                    }

                    $contador++;

                    $nombre = $prod['nombre'];
                    if (mb_strlen($nombre, 'UTF-8') > 90) {
                        $nombre = mb_substr($nombre, 0, 87, 'UTF-8') . '...';
                    }

                    $pdf->SetXY(10, $y);
                    $pdf->Cell($anchoNum,      $alturaFila, $contador,                                    1, 0, 'C', 0);
                    $pdf->Cell($anchoProducto, $alturaFila, ' ' . $nombre,                                1, 0, 'L', 0);
                    $pdf->Cell($anchoCantidad, $alturaFila, number_format($prod['cantidad'], 2, ',', '.'), 1, 1, 'C', 0);
                    $y += $alturaFila;
                }

                // Fila TOTAL operador
                if ((270 - $y) < 8) {
                    $pdf->AddPage();
                    $y = 15;
                }

                $pdf->SetFont('helvetica', 'B', 8.5);
                $pdf->SetFillColor(255, 243, 224);
                $pdf->SetTextColor(230, 81, 0);
                $pdf->SetDrawColor(120, 120, 120);

                $pdf->SetXY(10, $y);
                $pdf->Cell($anchoNum + $anchoProducto, 6, 'TOTAL ' . mb_strtoupper($op['operador'], 'UTF-8'), 1, 0, 'R', 1);
                $pdf->Cell($anchoCantidad, 6, number_format($op['total'], 2, ',', '.'), 1, 1, 'C', 1);
                $y += 8;

                // Reset
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetFillColor(255, 255, 255);
                $pdf->SetDrawColor(0, 0, 0);
            }
        }

        // ============================================================
        // SALIDA
        // ============================================================
        if (ob_get_length()) {
            ob_end_clean();
        }

        $nombreArchivo = 'Resumen_Productos_' . $fecha . '.pdf';
        $pdf->Output($nombreArchivo, 'D');
        exit;
    }
}