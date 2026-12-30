<?php

namespace App\Services\Impuestos;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class VentaExternaReporteService
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }

    /**
     * Genera el PDF del recibo de importación y lo envía al navegador.
     */
    public function generarReciboPdf(array $filtros = []): void
    {
        set_time_limit(0);

        $clienteId  = $filtros['cliente_id']  ?? (int) session('cliente_id');
        $sucursalId = $filtros['sucursal_id'] ?? (int) session('cliente_sucursal_id');
        $operadorId = $filtros['operador_id'] ?? (int) session('operador_id');
        $archivo    = $filtros['archivo']     ?? null;
        $fechaImp   = $filtros['fecha_importacion'] ?? null;

        if (!$archivo) {
            abort(404, 'No se especificó archivo');
        }

        $q = $this->g()
            ->table('impuestos_ventas_externas_importacion')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId)
            ->where('ArchivoOrigen', $archivo);

        if ($fechaImp) {
            $q->where('FechaImportacion', $fechaImp);
        }

        $resumen = $q
            ->selectRaw('
                COUNT(*) as total_registros,
                SUM(Cantidad) as total_cantidad,
                SUM(PrecioNeto) as total_monto,
                MIN(FechaImportacion) as fecha_importacion
            ')
            ->first();

        if (!$resumen || !$resumen->total_registros) {
            abort(404, 'No se encontró la importación');
        }

        $operador = $this->g()
            ->table('todos_operador as o')
            ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
            ->where('o.IdOperador', $operadorId)
            ->first(['o.Iniciales', 'i.Nombre as NombreCompleto', 'i.CI_NIT']);

        $empresa = $this->g()
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT']);

        $sucursal = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdClienteSucursal', $sucursalId)
            ->first(['Nombre', 'NumeroSucursal']);

        $qTurnos = $this->g()
            ->table('impuestos_ventas_externas_importacion as i')
            ->leftJoin('todos_turno as t', 't.IdTurno', '=', 'i.IdTurno')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->where('i.ArchivoOrigen', $archivo);

        if ($fechaImp) {
            $qTurnos->where('i.FechaImportacion', $fechaImp);
        }

        $porTurno = $qTurnos
            ->groupBy('i.IdTurno', 't.Nombre')
            ->selectRaw('
                i.IdTurno,
                t.Nombre as turno,
                COUNT(*) as registros,
                SUM(i.Cantidad) as unidades,
                SUM(i.PrecioNeto) as monto
            ')
            ->orderBy('t.Nombre')
            ->get();

        // Construir PDF
        $pdf = new \TCPDF('P', 'mm', array(80, 200));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(4, 4, 4);
        $pdf->SetAutoPageBreak(true, 5);
        $pdf->AddPage();

        $x = 4;
        $y = 4;
        $w = 72;

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 5, $empresa->Nombre ?? '', 0, 1, 'C');
        $y += 5;

        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'SUCURSAL: ' . ($sucursal->Nombre ?? ''), 0, 1, 'C');
        $y += 4;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'RECIBO DE IMPORTACION DE VENTAS EXTERNAS', 0, 1, 'C');
        $y += 5;

        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Fecha: ' . date('d/m/Y H:i:s', strtotime($resumen->fecha_importacion)), 0, 1, 'L');
        $y += 4;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Archivo: ' . $archivo, 0, 1, 'L');
        $y += 4;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Importado por: ' . ($operador->NombreCompleto ?? $operador->Iniciales ?? ''), 0, 1, 'L');
        $y += 4;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'CI/NIT: ' . ($operador->CI_NIT ?? ''), 0, 1, 'L');
        $y += 5;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 1, '________________________________________', 0, 1, 'C');
        $y += 3;

        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'RESUMEN GENERAL', 0, 1, 'L');
        $y += 5;

        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Registros importados: ' . number_format($resumen->total_registros, 0, ',', '.'), 0, 1, 'L');
        $y += 4;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Unidades totales: ' . number_format($resumen->total_cantidad, 0, ',', '.'), 0, 1, 'L');
        $y += 4;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Monto total: Bs ' . number_format($resumen->total_monto, 2, '.', ','), 0, 1, 'L');
        $y += 6;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 1, '________________________________________', 0, 1, 'C');
        $y += 3;

        if ($porTurno->isNotEmpty()) {
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, 4, 'DETALLE POR TURNO', 0, 1, 'L');
            $y += 5;

            $pdf->SetFont('helvetica', '', 7);
            foreach ($porTurno as $t) {
                $nombreTurno = $t->turno ?: 'Sin turno';
                $pdf->SetXY($x, $y);
                $pdf->Cell($w, 4, $nombreTurno, 0, 1, 'L');
                $y += 4;

                $pdf->SetXY($x + 3, $y);
                $pdf->Cell($w - 3, 4, 'Registros: ' . number_format($t->registros, 0, ',', '.') .
                    ' | Unidades: ' . number_format($t->unidades, 0, ',', '.') .
                    ' | Monto: Bs ' . number_format($t->monto, 2, '.', ','), 0, 1, 'L');
                $y += 5;
            }
        }

        $y += 2;
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 1, '________________________________________', 0, 1, 'C');
        $y += 3;

        $pdf->SetFont('helvetica', '', 6);
        $pdf->SetXY($x, $y);
        $pdf->MultiCell($w, 3, 'Este recibo confirma la importación de ventas externas en el sistema. ' .
            'Cualquier duda contacte al administrador. Generado: ' . date('d/m/Y H:i:s'), 0, 'C');

        $pdf->Output('ReciboImportacion_' . date('Ymd_His') . '.pdf', 'I');
        exit();
    }

    /**
     * Genera el Excel de revisión (SOLO productos seleccionados)
     */
    public function generarRevisionExcel(array $filtros = []): void
    {
        set_time_limit(0);

        $clienteId  = $filtros['cliente_id']  ?? (int) session('cliente_id');
        $sucursalId = $filtros['sucursal_id'] ?? (int) session('cliente_sucursal_id');
        $operadorId = $filtros['operador_id'] ?? null;
        $archivo    = $filtros['archivo']     ?? null;
        $fechaImp   = $filtros['fecha_importacion'] ?? null;

        // Productos detalle seleccionados de la EMPRESA
        $productosSeleccionados = $this->g()
            ->table('impuestos_ventas_externas_productos')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->pluck('IdProductoDetalle')
            ->map(fn($id) => (int) $id)
            ->all();

        $productosVentaRelacionados = [];
        if (!empty($productosSeleccionados)) {
            $productosVentaRelacionados = $this->g()
                ->table('inventario_relacion_ventainventario_detalle')
                ->whereIn('IdProducto', $productosSeleccionados)
                ->pluck('IdDetalleProducto')
                ->map(fn($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        // Productos
        $qProd = $this->g()
            ->table('impuestos_ventas_externas_importacion')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId);

        if ($archivo) $qProd->where('ArchivoOrigen', $archivo);
        if ($fechaImp) $qProd->where('FechaImportacion', $fechaImp);
        if ($operadorId) $qProd->where('IdOperadorImporta', $operadorId);
        if (!empty($productosVentaRelacionados)) {
            $qProd->whereIn('IdProductoMapeado', $productosVentaRelacionados);
        }

        $productos = $qProd
            ->groupBy('CodigoProducto', 'NombreProducto', 'ProductoEncontrado', 'IdProductoMapeado', 'DescripcionMapeada')
            ->selectRaw('
                CodigoProducto as codigo,
                NombreProducto as nombre_excel,
                ProductoEncontrado,
                IdProductoMapeado,
                DescripcionMapeada as nombre_catalogo,
                COUNT(*) as total_registros,
                SUM(Cantidad) as total_cantidad,
                SUM(PrecioNeto) as total_monto
            ')
            ->orderBy('ProductoEncontrado')
            ->orderBy('CodigoProducto')
            ->get();

        // Componentes
        $qComp = $this->g()
            ->table('impuestos_ventas_externas_importacion_detalle as d')
            ->join('impuestos_ventas_externas_importacion as i', 'i.IdImportacion', '=', 'd.IdImportacion')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->whereNotNull('i.IdProductoMapeado');

        if ($archivo) $qComp->where('i.ArchivoOrigen', $archivo);
        if ($fechaImp) $qComp->where('i.FechaImportacion', $fechaImp);
        if ($operadorId) $qComp->where('i.IdOperadorImporta', $operadorId);
        if (!empty($productosSeleccionados)) {
            $qComp->whereIn('d.IdProductoDetalle', $productosSeleccionados);
        }

        $componentesPorProducto = $qComp
            ->groupBy('i.IdProductoMapeado', 'd.IdProductoDetalle', 'd.DescripcionProductoDetalle')
            ->selectRaw('
                i.IdProductoMapeado,
                d.IdProductoDetalle,
                d.DescripcionProductoDetalle,
                SUM(d.CantidadTotal) as total_unidades,
                COUNT(DISTINCT d.IdImportacion) as total_ventas,
                MAX(d.Porcion) as porcion
            ')
            ->orderBy('d.IdProductoDetalle')
            ->get()
            ->groupBy('IdProductoMapeado');

        // Resumen por componente (con código del producto detalle)
        $qRes = $this->g()
            ->table('impuestos_ventas_externas_importacion_detalle as d')
            ->join('impuestos_ventas_externas_importacion as i', 'i.IdImportacion', '=', 'd.IdImportacion')
            ->leftJoin('inventario_productodetalle as pd', 'pd.IdProducto', '=', 'd.IdProductoDetalle')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId);

        if ($archivo) $qRes->where('i.ArchivoOrigen', $archivo);
        if ($fechaImp) $qRes->where('i.FechaImportacion', $fechaImp);
        if ($operadorId) $qRes->where('i.IdOperadorImporta', $operadorId);
        if (!empty($productosSeleccionados)) {
            $qRes->whereIn('d.IdProductoDetalle', $productosSeleccionados);
        }

        $resumenComponentes = $qRes
            ->groupBy('d.IdProductoDetalle', 'd.DescripcionProductoDetalle', 'pd.Codigo')
            ->selectRaw('
                d.IdProductoDetalle as id_producto,
                pd.Codigo as codigo,
                d.DescripcionProductoDetalle as nombre,
                SUM(d.CantidadTotal) as total_unidades,
                COUNT(DISTINCT d.IdImportacion) as total_registros,
                COUNT(DISTINCT i.IdProductoMapeado) as total_productos_padre
            ')
            ->orderBy('d.DescripcionProductoDetalle')
            ->get();

        // 🔥 Precio unitario del producto base (desde el Excel importado)
        $qPrecios = $this->g()
            ->table('impuestos_ventas_externas_importacion_detalle as d')
            ->join('impuestos_ventas_externas_importacion as i', 'i.IdImportacion', '=', 'd.IdImportacion')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->where('i.ProductoEncontrado', 1)
            ->where('d.Porcion', 1)
            ->where('i.Cantidad', '>', 0)
            ->where('i.PrecioNeto', '>', 0);

        if ($archivo) $qPrecios->where('i.ArchivoOrigen', $archivo);
        if ($fechaImp) $qPrecios->where('i.FechaImportacion', $fechaImp);
        if ($operadorId) $qPrecios->where('i.IdOperadorImporta', $operadorId);
        if (!empty($productosSeleccionados)) {
            $qPrecios->whereIn('d.IdProductoDetalle', $productosSeleccionados);
        }

        $qPrecios->whereRaw('(
            SELECT COUNT(*) 
            FROM impuestos_ventas_externas_importacion_detalle d2 
            WHERE d2.IdImportacion = d.IdImportacion
        ) = 1');

        $preciosUnitarios = $qPrecios
            ->groupBy('d.IdProductoDetalle')
            ->selectRaw('
                d.IdProductoDetalle as id_producto,
                MAX(i.PrecioNeto / i.Cantidad) as precio_unitario
            ')
            ->get()
            ->pluck('precio_unitario', 'id_producto')
            ->map(fn($v) => (float) $v)
            ->all();

        // Excel
        $spreadsheet = new Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();

        $worksheet->setCellValue('A1', 'Revisión de códigos importados vs catálogo (solo seleccionados)');
        $worksheet->mergeCells('A1:F1');
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $worksheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Cabeceras Tabla 1
        $headers = ['Código', 'Nombre', 'Nombre Catálogo', 'Unidades Vendidas', 'Monto', 'Porción / Info'];
        foreach ($headers as $idx => $h) {
            $worksheet->setCellValue(chr(65 + $idx) . '3', $h);
        }
        $worksheet->getStyle('A3:F3')->getFont()->setBold(true);
        $worksheet->getStyle('A3:F3')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $worksheet->getStyle('A3:F3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
        $worksheet->getStyle('A3:F3')->getAlignment()->setWrapText(true);
        $worksheet->getRowDimension(3)->setRowHeight(30);

        $fila = 4;
        $totalUnidades = 0;
        $totalMonto = 0;
        $totalComponentes = 0;

        foreach ($productos as $p) {
            $tieneComp = isset($componentesPorProducto[$p->IdProductoMapeado]) && $componentesPorProducto[$p->IdProductoMapeado]->isNotEmpty();

            $worksheet->setCellValue("A{$fila}", $p->codigo);
            $worksheet->setCellValue("B{$fila}", $p->nombre_excel);
            $worksheet->setCellValue("C{$fila}", $p->nombre_catalogo);
            $worksheet->setCellValue("D{$fila}", $p->total_cantidad);
            $worksheet->setCellValue("E{$fila}", $p->total_monto);
            $worksheet->setCellValue("F{$fila}", $tieneComp ? 'SÍ' : 'NO');

            $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $worksheet->getStyle("A{$fila}:F{$fila}")->getFont()->setBold(true);
            $worksheet->getStyle("B{$fila}")->getAlignment()->setWrapText(true);
            $worksheet->getStyle("C{$fila}")->getAlignment()->setWrapText(true);

            if (!$p->ProductoEncontrado) {
                $worksheet->getStyle("C{$fila}")->getFont()->getColor()->setRGB('CC0000');
            }

            $totalUnidades += (float) $p->total_cantidad;
            $totalMonto += (float) $p->total_monto;
            $fila++;

            if ($tieneComp) {
                foreach ($componentesPorProducto[$p->IdProductoMapeado] as $comp) {
                    $worksheet->setCellValue("A{$fila}", '');
                    $worksheet->setCellValue("B{$fila}", '   ↳ ' . ($comp->DescripcionProductoDetalle ?? 'Producto #' . $comp->IdProductoDetalle));
                    $worksheet->setCellValue("C{$fila}", 'Componente');
                    $worksheet->setCellValue("D{$fila}", $comp->total_unidades);
                    $worksheet->setCellValue("E{$fila}", '');
                    $worksheet->setCellValue("F{$fila}", 'Porción: ' . $comp->porcion);

                    $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                    $worksheet->getStyle("B{$fila}")->getFont()->getColor()->setRGB('555555');
                    $worksheet->getStyle("B{$fila}")->getFont()->setItalic(true);
                    $worksheet->getStyle("C{$fila}:F{$fila}")->getFont()->getColor()->setRGB('555555');
                    $worksheet->getStyle("C{$fila}:F{$fila}")->getFont()->setItalic(true);

                    // 🔥 wrapText en el nombre del componente para que no se corte
                    $worksheet->getStyle("B{$fila}")->getAlignment()->setWrapText(true);

                    $totalComponentes += (float) $comp->total_unidades;
                    $fila++;
                }
            }
        }

        $fila++;
        $worksheet->setCellValue("B{$fila}", 'TOTALES GENERALES');
        $worksheet->setCellValue("D{$fila}", $totalUnidades);
        $worksheet->setCellValue("E{$fila}", $totalMonto);
        $worksheet->getStyle("B{$fila}:F{$fila}")->getFont()->setBold(true);
        $fila++;

        $worksheet->setCellValue("B{$fila}", 'Total unidades reales (componentes):');
        $worksheet->setCellValue("D{$fila}", $totalComponentes);
        $worksheet->getStyle("B{$fila}")->getFont()->setItalic(true);
        $worksheet->getStyle("D{$fila}")->getFont()->setBold(true);

        // ====================================================
        // TABLA 2: RESUMEN POR COMPONENTE (con código)
        // ====================================================
        $fila += 3;
        $worksheet->setCellValue("A{$fila}", 'RESUMEN TOTAL POR COMPONENTE');
        $worksheet->mergeCells("A{$fila}:F{$fila}");
        $worksheet->getStyle("A{$fila}")->getFont()->setBold(true)->setSize(12);
        $worksheet->getStyle("A{$fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $fila++;

        $headersResumen = [
            'Código',
            'Nombre Componente',
            'Total Unidades Reales',
            'Precio Unitario',
            'Monto Total',
            'Aparece en N productos'
        ];
        foreach ($headersResumen as $idx => $h) {
            $worksheet->setCellValue(chr(65 + $idx) . $fila, $h);
        }
        $worksheet->getStyle("A{$fila}:F{$fila}")->getFont()->setBold(true);
        $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $worksheet->getStyle("A{$fila}:F{$fila}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF3CD');
        $worksheet->getStyle("A{$fila}:F{$fila}")->getAlignment()->setWrapText(true);
        $worksheet->getRowDimension($fila)->setRowHeight(30);
        $fila++;

        $filaInicioResumen = $fila;
        $totalResumenUnidades = 0;
        $totalResumenMonto = 0;

        foreach ($resumenComponentes as $r) {
            $idProd = (int) $r->id_producto;
            $precioUnit = $preciosUnitarios[$idProd] ?? 0;
            $montoTotal = $precioUnit * (float) $r->total_unidades;

            $worksheet->setCellValue("A{$fila}", $r->codigo);
            $worksheet->setCellValue("B{$fila}", $r->nombre);
            $worksheet->setCellValue("C{$fila}", (float) $r->total_unidades);
            $worksheet->setCellValue("D{$fila}", $precioUnit);
            $worksheet->setCellValue("E{$fila}", $montoTotal);
            $worksheet->setCellValue("F{$fila}", $r->total_productos_padre);

            $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $worksheet->getStyle("D{$fila}:E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

            // 🔥 wrapText en el nombre del componente
            $worksheet->getStyle("B{$fila}")->getAlignment()->setWrapText(true);

            $totalResumenUnidades += (float) $r->total_unidades;
            $totalResumenMonto += $montoTotal;
            $fila++;
        }

        $worksheet->setCellValue("B{$fila}", 'TOTAL');
        $worksheet->setCellValue("C{$fila}", $totalResumenUnidades);
        $worksheet->setCellValue("E{$fila}", $totalResumenMonto);
        $worksheet->getStyle("A{$fila}:F{$fila}")->getFont()->setBold(true);
        $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
        $worksheet->getStyle("E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

        // 🔥 Anchos de columna (ajustados para que no se corte)
        $worksheet->getColumnDimension('A')->setWidth(16);
        $worksheet->getColumnDimension('B')->setWidth(50);
        $worksheet->getColumnDimension('C')->setWidth(26);
        $worksheet->getColumnDimension('D')->setWidth(18);
        $worksheet->getColumnDimension('E')->setWidth(18);
        $worksheet->getColumnDimension('F')->setWidth(22);

        // 🔥 Formato de números en toda la columna D y E (unidades y montos)
        $worksheet->getStyle("D4:E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

        $nombreArchivo = 'RevisionCodigosImportados_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }
}