<?php

namespace App\Http\Controllers\Gestion\Reportes;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class InformeVentasPorTurnoSucursalController extends Controller
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }

    /**
     * Exportar informe de ventas agrupado por Turno y Sucursal
     * Si sucursal_id no llega → exporta TODAS las sucursales del cliente
     */
    public function exportarExcel(Request $request)
    {
        set_time_limit(0);

        $request->validate([
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'sucursal_id'   => 'nullable|integer',
            'turno_id'      => 'nullable|integer',
        ]);

        $clienteId        = (int) session('cliente_id');
        $fechaInicial     = $request->fecha_inicial;
        $fechaFinal       = $request->fecha_final;
        $turnoIdFiltro    = $request->turno_id;
        $sucursalIdFiltro = $request->sucursal_id ? (int) $request->sucursal_id : null;

        // 1. EMPRESA
        $empresa = $this->g()
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT']);

        // 2. TURNOS DEL CLIENTE
        $turnosQuery = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('IdTurno');

        if ($turnoIdFiltro) {
            $turnosQuery->where('IdTurno', $turnoIdFiltro);
        }

        $turnos = $turnosQuery->get(['IdTurno', 'Nombre']);

        if ($turnos->isEmpty()) {
            return response()->json(['error' => 'No hay turnos configurados para esta empresa.'], 422);
        }

        // 3. SUCURSALES (si no hay filtro, todas las activas del cliente)
        $sucursalesQuery = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0);

        if ($sucursalIdFiltro) {
            $sucursalesQuery->where('IdClienteSucursal', $sucursalIdFiltro);
        }

        $sucursales = $sucursalesQuery
            ->orderBy('NumeroSucursal')
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal', 'Nombre', 'NumeroSucursal']);

        if ($sucursales->isEmpty()) {
            return response()->json(['error' => 'No hay sucursales para mostrar.'], 422);
        }

        $sucursalIds = $sucursales->pluck('IdClienteSucursal')->toArray();
        $turnoIds    = $turnos->pluck('IdTurno')->toArray();

        // 4. VENTAS AGRUPADAS
        $ventas = $this->g()
            ->table('impuestos_ventas as v')
            ->join('impuestos_ventas_detalle as d', 'd.idventas', '=', 'v.IdVentas')
            ->join('inventario_relacion_ventainventario as p', 'd.idrelacionventainventario', '=', 'p.IdDetalleProducto')
            ->where('v.IdCliente', $clienteId)
            ->where('v.ActivoInactivo', 1)
            ->whereBetween('v.FechaVenta', [$fechaInicial . ' 00:00:00', $fechaFinal . ' 23:59:59'])
            ->whereIn('v.IdTurno', $turnoIds)
            ->whereIn('v.IdClienteSucursal', $sucursalIds)
            ->selectRaw("
                v.IdTurno,
                v.IdClienteSucursal,
                DATE(v.FechaVenta) as fecha,
                DAYNAME(v.FechaVenta) as dia_ingles,
                p.IdDetalleProducto as id_producto,
                p.Detalle as producto,
                SUM(d.unidades) as unidades,
                SUM(d.totalbolivianos) as monto
            ")
            ->groupBy(
                'v.IdTurno',
                'v.IdClienteSucursal',
                DB::raw('DATE(v.FechaVenta)'),
                DB::raw('DAYNAME(v.FechaVenta)'),
                'p.IdDetalleProducto',
                'p.Detalle'
            )
            ->orderBy('v.IdTurno')
            ->orderBy(DB::raw('DATE(v.FechaVenta)'))
            ->orderBy('p.Detalle')
            ->get();

        // 5. ORGANIZAR DATOS
        $diasMap = [
            'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles',
            'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo',
        ];

        $datos = [];
        foreach ($ventas as $row) {
            $turnoId = (int) $row->IdTurno;
            $sucId   = (int) $row->IdClienteSucursal;
            $fecha   = $row->fecha;
            $idProd  = (int) $row->id_producto;

            if (!isset($datos[$turnoId][$fecha][$idProd])) {
                $datos[$turnoId][$fecha][$idProd] = [
                    'fecha'      => date('d/m/Y', strtotime($fecha)),
                    'dia'        => $diasMap[$row->dia_ingles] ?? $row->dia_ingles,
                    'producto'   => $row->producto,
                    'sucursales' => [],
                ];
            }

            $datos[$turnoId][$fecha][$idProd]['sucursales'][$sucId] = [
                'unidades' => (float) $row->unidades,
                'monto'    => (float) $row->monto,
            ];
        }

        // 6. CONSTRUIR EXCEL
        $spreadsheet = new Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();

        $colIndex = 4; // D=4
        $sucursalCols = [];
        foreach ($sucursales as $suc) {
            $colUnidades = $this->colLetter($colIndex);
            $colMonto    = $this->colLetter($colIndex + 1);
            $sucursalCols[$suc->IdClienteSucursal] = [
                'unidades' => $colUnidades,
                'monto'    => $colMonto,
                'inicio'   => $colUnidades,
                'fin'      => $colMonto,
            ];
            $colIndex += 2;
        }
        $colFinTotal = $this->colLetter($colIndex - 1);

        // TÍTULOS
        $worksheet->setCellValue('A1', $this->toExcelString('Informe de Ventas por Turno y Sucursal'));
        $worksheet->setCellValue('A2', $this->toExcelString('Empresa: ' . ($empresa->Nombre ?? '')));
        $worksheet->setCellValue('A3', $this->toExcelString('Del ' . date('d/m/Y', strtotime($fechaInicial)) . ' al ' . date('d/m/Y', strtotime($fechaFinal))));

        $worksheet->mergeCells("A1:{$colFinTotal}1");
        $worksheet->mergeCells("A2:{$colFinTotal}2");
        $worksheet->mergeCells("A3:{$colFinTotal}3");

        $worksheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $worksheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $worksheet->getStyle('A3')->applyFromArray([
            'font' => ['size' => 9],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $filaActual = 5;

        $borderStyle = ['allBorders' => ['borderStyle' => Border::BORDER_THIN]];
        $headerStyle = [
            'font' => ['bold' => true, 'size' => 9],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => $borderStyle,
        ];
        $subHeaderStyle = [
            'font' => ['bold' => true, 'size' => 9],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => $borderStyle,
        ];
        $turnoTitleStyle = [
            'font' => ['bold' => true, 'size' => 12],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM],
            ],
        ];

        foreach ($turnos as $turno) {
            $turnoId = (int) $turno->IdTurno;
            $datosTurno = $datos[$turnoId] ?? [];

            // Título turno
            $worksheet->setCellValue("A{$filaActual}", $this->toExcelString($turno->Nombre));
            $worksheet->mergeCells("A{$filaActual}:{$colFinTotal}{$filaActual}");
            $worksheet->getStyle("A{$filaActual}")->applyFromArray($turnoTitleStyle);
            $worksheet->getRowDimension($filaActual)->setRowHeight(20);
            $filaActual++;

            // Cabeceras
            $filaCab1 = $filaActual;
            $filaCab2 = $filaActual + 1;

            $worksheet->setCellValue("A{$filaCab1}", $this->toExcelString('fecha'));
            $worksheet->setCellValue("B{$filaCab1}", $this->toExcelString('dia'));
            $worksheet->setCellValue("C{$filaCab1}", $this->toExcelString('producto'));

            $worksheet->mergeCells("A{$filaCab1}:A{$filaCab2}");
            $worksheet->mergeCells("B{$filaCab1}:B{$filaCab2}");
            $worksheet->mergeCells("C{$filaCab1}:C{$filaCab2}");

            foreach ($sucursales as $suc) {
                $cols = $sucursalCols[$suc->IdClienteSucursal];
                $colIni = $cols['inicio'];
                $colFin = $cols['fin'];

                $nombreSuc = $suc->Nombre;
                if ($suc->NumeroSucursal) {
                    $nombreSuc .= ' (N° ' . $suc->NumeroSucursal . ')';
                }

                $worksheet->setCellValue("{$colIni}{$filaCab1}", $this->toExcelString($nombreSuc));
                $worksheet->mergeCells("{$colIni}{$filaCab1}:{$colFin}{$filaCab1}");

                $worksheet->setCellValue("{$colIni}{$filaCab2}", $this->toExcelString('unidades'));
                $worksheet->setCellValue("{$colFin}{$filaCab2}", $this->toExcelString('monto en bolivianos'));
            }

            $worksheet->getStyle("A{$filaCab1}:{$colFinTotal}{$filaCab2}")->applyFromArray($headerStyle);
            $worksheet->getStyle("A{$filaCab1}:A{$filaCab2}")->applyFromArray($subHeaderStyle);
            $worksheet->getStyle("B{$filaCab1}:B{$filaCab2}")->applyFromArray($subHeaderStyle);
            $worksheet->getStyle("C{$filaCab1}:C{$filaCab2}")->applyFromArray($subHeaderStyle);

            $worksheet->getRowDimension($filaCab1)->setRowHeight(18);
            $worksheet->getRowDimension($filaCab2)->setRowHeight(18);

            $filaActual = $filaCab2 + 1;

            // Datos
            if (!empty($datosTurno)) {
                ksort($datosTurno);
                foreach ($datosTurno as $fecha => $productos) {
                    uasort($productos, fn($a, $b) => strcmp($a['producto'], $b['producto']));

                    foreach ($productos as $prod) {
                        $worksheet->setCellValue("A{$filaActual}", $prod['fecha']);
                        $worksheet->setCellValue("B{$filaActual}", $this->toExcelString($prod['dia']));
                        $worksheet->setCellValue("C{$filaActual}", $this->toExcelString($prod['producto']));

                        foreach ($sucursales as $suc) {
                            $sucId = (int) $suc->IdClienteSucursal;
                            $cols = $sucursalCols[$sucId];

                            if (isset($prod['sucursales'][$sucId])) {
                                $worksheet->setCellValue("{$cols['unidades']}{$filaActual}", $prod['sucursales'][$sucId]['unidades']);
                                $worksheet->setCellValue("{$cols['monto']}{$filaActual}", $prod['sucursales'][$sucId]['monto']);
                            } else {
                                $worksheet->setCellValue("{$cols['unidades']}{$filaActual}", 0);
                                $worksheet->setCellValue("{$cols['monto']}{$filaActual}", 0);
                            }
                        }

                        $worksheet->getStyle("A{$filaActual}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $worksheet->getStyle("A{$filaActual}:{$colFinTotal}{$filaActual}")->applyFromArray([
                            'borders' => $borderStyle,
                            'font' => ['size' => 9],
                        ]);

                        foreach ($sucursales as $suc) {
                            $sucId = (int) $suc->IdClienteSucursal;
                            $cols = $sucursalCols[$sucId];
                            $worksheet->getStyle("{$cols['monto']}{$filaActual}")->getNumberFormat()->setFormatCode('#,##0.00');
                            $worksheet->getStyle("{$cols['unidades']}{$filaActual}")->getNumberFormat()->setFormatCode('#,##0');
                        }

                        $filaActual++;
                    }
                }
            } else {
                $worksheet->setCellValue("A{$filaActual}", 'Sin ventas en este turno');
                $worksheet->mergeCells("A{$filaActual}:{$colFinTotal}{$filaActual}");
                $worksheet->getStyle("A{$filaActual}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'font' => ['italic' => true, 'color' => ['rgb' => '888888']],
                    'borders' => $borderStyle,
                ]);
                $filaActual++;
            }

            $filaActual++;
        }

        // Anchos
        $worksheet->getColumnDimension('A')->setWidth(12);
        $worksheet->getColumnDimension('B')->setWidth(12);
        $worksheet->getColumnDimension('C')->setWidth(35);
        for ($i = 4; $i < $colIndex; $i++) {
            $worksheet->getColumnDimension($this->colLetter($i))->setWidth(14);
        }

        // Impresión
        $worksheet->getPageSetup()->setPrintArea("A1:{$colFinTotal}" . $filaActual);
        $worksheet->getPageMargins()->setTop(0.3);
        $worksheet->getPageMargins()->setRight(0.3);
        $worksheet->getPageMargins()->setLeft(0.3);
        $worksheet->getPageMargins()->setBottom(0.3);
        $worksheet->getPageSetup()->setFitToPage(false);
        $worksheet->getPageSetup()->setScale(60);
        $worksheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 3);

        $nombreArchivo = 'InformeVentasPorTurnoSucursal_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Vista del formulario
     */
    public function index()
    {
        $clienteId = (int) session('cliente_id');

        $sucursales = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre as nombre', 'NumeroSucursal as numero']);

        $turnos = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('IdTurno')
            ->get(['IdTurno as id', 'Nombre as nombre']);

        return \Inertia\Inertia::render('Gestion/Reportes/InformeVentasPorTurnoSucursal', [
            'sucursales' => $sucursales,
            'turnos'     => $turnos,
            'fechaHoy'   => date('Y-m-d'),
        ]);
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

    private function toExcelString($texto)
    {
        return $texto ?? '';
    }
}