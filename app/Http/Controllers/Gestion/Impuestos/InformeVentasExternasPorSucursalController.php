<?php

namespace App\Http\Controllers\Gestion\Impuestos;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class InformeVentasExternasPorSucursalController extends Controller
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }

    public function index()
    {
        $clienteId = (int) session('cliente_id');

        $sucursales = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('NumeroSucursal')
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre as nombre', 'NumeroSucursal as numero'])
            ->map(fn($s) => [
                'id'     => (int) $s->id,
                'nombre' => $s->nombre,
                'numero' => $s->numero,
            ])
            ->values();

        $turnos = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('IdTurno')
            ->get(['IdTurno as id', 'Nombre as nombre'])
            ->map(fn($t) => [
                'id'     => (int) $t->id,
                'nombre' => $t->nombre,
            ])
            ->values();

        return \Inertia\Inertia::render('Gestion/Impuestos/InformeVentasExternasPorSucursal/Index', [
            'sucursales' => $sucursales,
            'turnos'     => $turnos,
        ]);
    }

    public function exportarExcel(Request $request)
    {
        set_time_limit(0);

        $request->validate([
            'fecha_inicial' => 'nullable|date',
            'fecha_final'   => 'nullable|date|after_or_equal:fecha_inicial',
            'sucursal_ids'  => 'nullable|array',
            'sucursal_ids.*'=> 'integer',
            'turno_id'      => 'nullable|integer',
        ]);

        $clienteId         = (int) session('cliente_id');
        $fechaInicial      = $request->fecha_inicial;
        $fechaFinal        = $request->fecha_final;
        $sucursalIdsFiltro = $request->sucursal_ids ?? [];
        $turnoIdFiltro     = $request->turno_id;

        if (!$clienteId) {
            return response()->json(['error' => 'No hay contexto de empresa. Vuelve a iniciar sesión.'], 422);
        }

        $empresa = $this->g()
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT']);

        $sucursalesQuery = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0);

        // 🔥 Si viene filtro de sucursales, filtramos; si no, traemos TODAS
        if (!empty($sucursalIdsFiltro)) {
            $sucursalesQuery->whereIn('IdClienteSucursal', $sucursalIdsFiltro);
        }

        $sucursales = $sucursalesQuery
            ->orderBy('NumeroSucursal')
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal', 'Nombre', 'NumeroSucursal']);

        if ($sucursales->isEmpty()) {
            return response()->json(['error' => 'No hay sucursales para mostrar.'], 422);
        }

        $sucursalIds = $sucursales->pluck('IdClienteSucursal')->map(fn($id) => (int) $id)->all();

        // 🔥 Selección de productos detalle POR CLIENTE (no por sucursal)
        $productosSeleccionados = $this->g()
            ->table('impuestos_ventas_externas_productos')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->pluck('IdProductoDetalle')
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($productosSeleccionados)) {
            return response()->json([
                'error' => 'No hay productos detalle seleccionados en la configuración. Selecciona al menos uno.'
            ], 422);
        }

        // 🔥 CONSULTA: siempre filtra por los productos seleccionados y sucursales
        $query = $this->g()
            ->table('impuestos_ventas_externas_importacion_detalle as d')
            ->join('impuestos_ventas_externas_importacion as i', 'i.IdImportacion', '=', 'd.IdImportacion')
            ->join('inventario_productodetalle as pd', 'pd.IdProducto', '=', 'd.IdProductoDetalle')
            ->where('i.IdCliente', $clienteId)
            ->whereIn('i.IdClienteSucursal', $sucursalIds)
            ->where('i.ProductoEncontrado', 1)
            ->whereIn('d.IdProductoDetalle', $productosSeleccionados);

        if ($fechaInicial && $fechaFinal) {
            $query->whereBetween('i.Fecha', [$fechaInicial, $fechaFinal]);
        } elseif ($fechaInicial) {
            $query->where('i.Fecha', '>=', $fechaInicial);
        } elseif ($fechaFinal) {
            $query->where('i.Fecha', '<=', $fechaFinal);
        }

        if ($turnoIdFiltro) {
            $query->where('i.IdTurno', $turnoIdFiltro);
        }

        $datos = $query
            ->groupBy('i.IdClienteSucursal', 'i.IdTurno', 'd.IdProductoDetalle', 'pd.Descripcion', 'pd.Codigo')
            ->selectRaw('
                i.IdClienteSucursal,
                i.IdTurno,
                d.IdProductoDetalle,
                pd.Codigo as codigo,
                pd.Descripcion as producto,
                SUM(d.CantidadTotal) as unidades,
                SUM(
                    CASE 
                        WHEN i.Cantidad > 0 
                        THEN (d.CantidadTotal / NULLIF((
                            SELECT SUM(d2.Porcion * i2.Cantidad) 
                            FROM impuestos_ventas_externas_importacion_detalle d2 
                            JOIN impuestos_ventas_externas_importacion i2 ON i2.IdImportacion = d2.IdImportacion
                            WHERE d2.IdImportacion = d.IdImportacion
                        ), 0)) * i.PrecioNeto
                        ELSE 0
                    END
                ) as monto
            ')
            ->orderBy('i.IdClienteSucursal')
            ->orderBy('i.IdTurno')
            ->orderBy('pd.Descripcion')
            ->get();

        if ($datos->isEmpty()) {
            return response()->json([
                'error' => 'No hay datos para los productos seleccionados en el rango de fechas/sucursales.'
            ], 422);
        }

        $porSucursal = [];
        foreach ($datos as $d) {
            $sucId = (int) $d->IdClienteSucursal;
            $porSucursal[$sucId][] = $d;
        }

        $turnosMap = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->pluck('Nombre', 'IdTurno')
            ->all();

        $spreadsheet = new Spreadsheet();

        // ====================================================
        // HOJA 1: RESUMEN GLOBAL (con columna por sucursal)
        // ====================================================
        $sheetResumen = $spreadsheet->getActiveSheet();
        $sheetResumen->setTitle('RESUMEN');

        $sheetResumen->setCellValue('A1', 'Informe de Ventas Externas - RESUMEN GENERAL (Productos Detalle)');
        $sheetResumen->mergeCells('A1:D1');
        $sheetResumen->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheetResumen->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheetResumen->setCellValue('A2', 'Empresa: ' . ($empresa->Nombre ?? '') .
            ($fechaInicial || $fechaFinal ? '  |  Del ' . ($fechaInicial ?: '...') . ' al ' . ($fechaFinal ?: '...') : ''));
        $sheetResumen->mergeCells('A2:D2');
        $sheetResumen->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $col = 1;
        $sheetResumen->setCellValue($this->colLetter($col) . '4', 'Código');
        $sheetResumen->setCellValue($this->colLetter($col + 1) . '4', 'Producto Detalle');
        $sheetResumen->mergeCells($this->colLetter($col + 1) . '4:' . $this->colLetter($col + 1) . '5');
        $sheetResumen->mergeCells($this->colLetter($col) . '4:' . $this->colLetter($col) . '5');
        $col += 2;

        // 🔥 Solo sucursales que tienen datos (para no llenar de columnas vacías)
        $sucursalesConDatos = [];
        foreach ($sucursales as $suc) {
            $sucId = (int) $suc->IdClienteSucursal;
            if (empty($porSucursal[$sucId] ?? [])) continue;

            $sucursalesConDatos[] = $suc;
            $nombreSuc = $suc->Nombre . ($suc->NumeroSucursal ? ' (N° ' . $suc->NumeroSucursal . ')' : '');

            $colIni = $this->colLetter($col);
            $colFin = $this->colLetter($col + 1);

            $sheetResumen->setCellValue($colIni . '4', $nombreSuc);
            $sheetResumen->mergeCells($colIni . '4:' . $colFin . '4');
            $sheetResumen->setCellValue($colIni . '5', 'Unidades');
            $sheetResumen->setCellValue($colFin . '5', 'Monto');
            $col += 2;
        }

        $colTotalUni = $this->colLetter($col);
        $colTotalMon = $this->colLetter($col + 1);
        $sheetResumen->setCellValue($colTotalUni . '4', 'TOTAL');
        $sheetResumen->mergeCells($colTotalUni . '4:' . $colTotalMon . '4');
        $sheetResumen->setCellValue($colTotalUni . '5', 'Unidades');
        $sheetResumen->setCellValue($colTotalMon . '5', 'Monto');

        $colFinTotal = $colTotalMon;

        $sheetResumen->getStyle("A4:{$colFinTotal}5")->getFont()->setBold(true);
        $sheetResumen->getStyle("A4:{$colFinTotal}5")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheetResumen->getStyle("A4:{$colFinTotal}5")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
        $sheetResumen->getStyle("A4:{$colFinTotal}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheetResumen->getRowDimension(4)->setRowHeight(22);
        $sheetResumen->getRowDimension(5)->setRowHeight(20);

        $productosGlobal = [];
        foreach ($datos as $d) {
            $idProd = $d->IdProductoDetalle;
            if (!isset($productosGlobal[$idProd])) {
                $productosGlobal[$idProd] = [
                    'codigo'    => $d->codigo,
                    'producto'  => $d->producto,
                    'sucursales' => [],
                    'total_unidades' => 0,
                    'total_monto' => 0,
                ];
            }
            $sucId = (int) $d->IdClienteSucursal;
            if (!isset($productosGlobal[$idProd]['sucursales'][$sucId])) {
                $productosGlobal[$idProd]['sucursales'][$sucId] = ['unidades' => 0, 'monto' => 0];
            }
            $productosGlobal[$idProd]['sucursales'][$sucId]['unidades'] += (float) $d->unidades;
            $productosGlobal[$idProd]['sucursales'][$sucId]['monto'] += (float) $d->monto;
            $productosGlobal[$idProd]['total_unidades'] += (float) $d->unidades;
            $productosGlobal[$idProd]['total_monto'] += (float) $d->monto;
        }

        usort($productosGlobal, fn($a, $b) => strcmp($a['producto'], $b['producto']));

        $fila = 6;
        $totSucUnidades = [];
        $totSucMontos = [];
        foreach ($sucursalesConDatos as $s) {
            $totSucUnidades[$s->IdClienteSucursal] = 0;
            $totSucMontos[$s->IdClienteSucursal] = 0;
        }
        $totGlobalUnidades = 0;
        $totGlobalMonto = 0;

        foreach ($productosGlobal as $prod) {
            $sheetResumen->setCellValue("A{$fila}", $prod['codigo']);
            $sheetResumen->setCellValue("B{$fila}", $prod['producto']);

            $c = 3;
            foreach ($sucursalesConDatos as $suc) {
                $sucId = (int) $suc->IdClienteSucursal;
                $u = $prod['sucursales'][$sucId]['unidades'] ?? 0;
                $m = $prod['sucursales'][$sucId]['monto'] ?? 0;

                $sheetResumen->setCellValue($this->colLetter($c) . $fila, $u);
                $sheetResumen->setCellValue($this->colLetter($c + 1) . $fila, $m);
                $sheetResumen->getStyle($this->colLetter($c + 1) . $fila)->getNumberFormat()->setFormatCode('#,##0.00');

                $totSucUnidades[$sucId] += $u;
                $totSucMontos[$sucId] += $m;
                $c += 2;
            }

            $sheetResumen->setCellValue("{$colTotalUni}{$fila}", $prod['total_unidades']);
            $sheetResumen->setCellValue("{$colTotalMon}{$fila}", $prod['total_monto']);
            $sheetResumen->getStyle("{$colTotalMon}{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheetResumen->getStyle("{$colTotalUni}{$fila}:{$colTotalMon}{$fila}")->getFont()->setBold(true);

            $sheetResumen->getStyle("A{$fila}:{$colFinTotal}{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

            $totGlobalUnidades += $prod['total_unidades'];
            $totGlobalMonto += $prod['total_monto'];
            $fila++;
        }

        $sheetResumen->setCellValue("A{$fila}", 'TOTAL');
        $sheetResumen->mergeCells("A{$fila}:B{$fila}");
        $c = 3;
        foreach ($sucursalesConDatos as $suc) {
            $sucId = (int) $suc->IdClienteSucursal;
            $sheetResumen->setCellValue($this->colLetter($c) . $fila, $totSucUnidades[$sucId]);
            $sheetResumen->setCellValue($this->colLetter($c + 1) . $fila, $totSucMontos[$sucId]);
            $sheetResumen->getStyle($this->colLetter($c + 1) . $fila)->getNumberFormat()->setFormatCode('#,##0.00');
            $c += 2;
        }
        $sheetResumen->setCellValue("{$colTotalUni}{$fila}", $totGlobalUnidades);
        $sheetResumen->setCellValue("{$colTotalMon}{$fila}", $totGlobalMonto);
        $sheetResumen->getStyle("{$colTotalMon}{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

        $sheetResumen->getStyle("A{$fila}:{$colFinTotal}{$fila}")->getFont()->setBold(true);
        $sheetResumen->getStyle("A{$fila}:{$colFinTotal}{$fila}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8F5E9');
        $sheetResumen->getStyle("A{$fila}:{$colFinTotal}{$fila}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
        $sheetResumen->getStyle("A{$fila}:{$colFinTotal}{$fila}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM);

        $sheetResumen->getColumnDimension('A')->setWidth(15);
        $sheetResumen->getColumnDimension('B')->setWidth(45);
        $colCount = $col + 2;
        for ($i = 3; $i < $colCount; $i++) {
            $sheetResumen->getColumnDimension($this->colLetter($i))->setWidth(14);
        }

        $sheetResumen->freezePane('C6');

        // ====================================================
        // HOJAS POR SUCURSAL
        // ====================================================
        $nombresUsados = ['RESUMEN' => true];

        foreach ($sucursalesConDatos as $suc) {
            $sucId = (int) $suc->IdClienteSucursal;
            $sucRegistros = $porSucursal[$sucId] ?? [];
            if (empty($sucRegistros)) continue;

            $sheetSuc = $spreadsheet->createSheet();
            $nombreHoja = $this->sanitizarNombreHoja($suc, $nombresUsados);
            $nombresUsados[$nombreHoja] = true;
            $sheetSuc->setTitle($nombreHoja);

            $nombreSucFull = $suc->Nombre . ($suc->NumeroSucursal ? ' (N° ' . $suc->NumeroSucursal . ')' : '');

            $sheetSuc->setCellValue('A1', 'Informe de Ventas - ' . $nombreSucFull);
            $sheetSuc->mergeCells('A1:D1');
            $sheetSuc->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheetSuc->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheetSuc->setCellValue('A2', 'Empresa: ' . ($empresa->Nombre ?? '') .
                '  |  Sucursal: ' . $nombreSucFull .
                ($fechaInicial || $fechaFinal ? '  |  Del ' . ($fechaInicial ?: '...') . ' al ' . ($fechaFinal ?: '...') : ''));
            $sheetSuc->mergeCells('A2:D2');
            $sheetSuc->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $headers = ['Código', 'Producto Detalle', 'Unidades', 'Monto'];
            foreach ($headers as $idx => $h) {
                $sheetSuc->setCellValue($this->colLetter($idx + 1) . '4', $h);
            }
            $sheetSuc->getStyle('A4:D4')->getFont()->setBold(true);
            $sheetSuc->getStyle('A4:D4')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheetSuc->getStyle('A4:D4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
            $sheetSuc->getRowDimension(4)->setRowHeight(22);

            $porTurno = [];
            foreach ($sucRegistros as $r) {
                $turnoId = $r->IdTurno ?? 0;
                $porTurno[$turnoId][] = $r;
            }

            $filaSuc = 5;
            $subtotalSucUnidades = 0;
            $subtotalSucMonto = 0;

            foreach ($porTurno as $turnoId => $turnoRegistros) {
                $turnoNombre = $turnoId ? ($turnosMap[$turnoId] ?? 'Turno #' . $turnoId) : 'Sin turno';

                $sheetSuc->setCellValue("A{$filaSuc}", $turnoNombre);
                $sheetSuc->mergeCells("A{$filaSuc}:D{$filaSuc}");
                $sheetSuc->getStyle("A{$filaSuc}")->getFont()->setBold(true)->setSize(11);
                $sheetSuc->getStyle("A{$filaSuc}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF3CD');
                $sheetSuc->getStyle("A{$filaSuc}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                $sheetSuc->getRowDimension($filaSuc)->setRowHeight(20);
                $filaSuc++;

                $subtotalTurnoUnidades = 0;
                $subtotalTurnoMonto = 0;

                foreach ($turnoRegistros as $r) {
                    $sheetSuc->setCellValue("A{$filaSuc}", $r->codigo);
                    $sheetSuc->setCellValue("B{$filaSuc}", $r->producto);
                    $sheetSuc->setCellValue("C{$filaSuc}", (float) $r->unidades);
                    $sheetSuc->setCellValue("D{$filaSuc}", (float) $r->monto);
                    $sheetSuc->getStyle("A{$filaSuc}:D{$filaSuc}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

                    $subtotalTurnoUnidades += (float) $r->unidades;
                    $subtotalTurnoMonto += (float) $r->monto;
                    $filaSuc++;
                }

                $sheetSuc->setCellValue("B{$filaSuc}", 'Subtotal ' . $turnoNombre);
                $sheetSuc->setCellValue("C{$filaSuc}", $subtotalTurnoUnidades);
                $sheetSuc->setCellValue("D{$filaSuc}", $subtotalTurnoMonto);
                $sheetSuc->getStyle("B{$filaSuc}:D{$filaSuc}")->getFont()->setBold(true)->setItalic(true);
                $sheetSuc->getStyle("A{$filaSuc}:D{$filaSuc}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
                $filaSuc++;

                $subtotalSucUnidades += $subtotalTurnoUnidades;
                $subtotalSucMonto += $subtotalTurnoMonto;
            }

            $sheetSuc->setCellValue("B{$filaSuc}", 'TOTAL ' . $nombreSucFull);
            $sheetSuc->setCellValue("C{$filaSuc}", $subtotalSucUnidades);
            $sheetSuc->setCellValue("D{$filaSuc}", $subtotalSucMonto);
            $sheetSuc->getStyle("B{$filaSuc}:D{$filaSuc}")->getFont()->setBold(true);
            $sheetSuc->getStyle("A{$filaSuc}:D{$filaSuc}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8F5E9');
            $sheetSuc->getStyle("A{$filaSuc}:D{$filaSuc}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);

            $sheetSuc->getColumnDimension('A')->setWidth(15);
            $sheetSuc->getColumnDimension('B')->setWidth(45);
            $sheetSuc->getColumnDimension('C')->setWidth(14);
            $sheetSuc->getColumnDimension('D')->setWidth(16);

            $sheetSuc->getStyle("C5:D{$filaSuc}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheetSuc->freezePane('A5');
        }

        $spreadsheet->setActiveSheetIndex(0);

        $nombreArchivo = 'InformeVentasExternasPorSucursalDetalle_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    private function colLetter($num)
    {
        $letras = '';
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letras = chr(65 + $mod) . $letras;
            $num = (int) (($num - 1) / 26);
        }
        return $letras;
    }

    private function sanitizarNombreHoja($sucursal, array $nombresUsados): string
    {
        $base = $sucursal->Nombre;
        $base = preg_replace('/[\\\\\\/\\?\\*\\[\\]\\:]/', '', $base);
        $base = trim($base);

        if (strlen($base) > 31) {
            $base = substr($base, 0, 31);
        }

        if ($base === '') {
            $base = 'Sucursal';
        }

        $nombre = $base;
        $contador = 1;
        while (isset($nombresUsados[$nombre])) {
            $sufijo = '_' . $contador;
            $nombre = substr($base, 0, 31 - strlen($sufijo)) . $sufijo;
            $contador++;
        }

        return $nombre;
    }
}