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

        // 1. EMPRESA
        $empresa = $this->g()
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT']);

        // 2. SUCURSALES
        $sucursalesQuery = $this->g()
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0);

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

        // 3. DATOS AGRUPADOS
        $query = $this->g()
            ->table('impuestos_ventas_externas_importacion as i')
            ->where('i.IdCliente', $clienteId)
            ->whereIn('i.IdClienteSucursal', $sucursalIds)
            ->where('i.ProductoEncontrado', 1);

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
            ->groupBy('i.IdClienteSucursal', 'i.IdTurno', 'i.IdProductoMapeado', 'i.DescripcionMapeada')
            ->selectRaw('
                i.IdClienteSucursal,
                i.IdTurno,
                i.IdProductoMapeado,
                i.DescripcionMapeada as producto,
                COUNT(*) as registros,
                SUM(i.Cantidad) as unidades,
                SUM(i.PrecioNeto) as monto
            ')
            ->orderBy('i.IdClienteSucursal')
            ->orderBy('i.IdTurno')
            ->orderBy('i.DescripcionMapeada')
            ->get();

        // Agrupar por sucursal
        $porSucursal = [];
        foreach ($datos as $d) {
            $sucId = (int) $d->IdClienteSucursal;
            $porSucursal[$sucId][] = $d;
        }

        // Cachear turnos
        $turnosMap = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->pluck('Nombre', 'IdTurno')
            ->all();

        // 4. SPREADSHEET
        $spreadsheet = new Spreadsheet();

        // ====================================================
        // HOJA 1: RESUMEN GLOBAL POR PRODUCTO
        // ====================================================
        $sheetResumen = $spreadsheet->getActiveSheet();
        $sheetResumen->setTitle('RESUMEN');

        $sheetResumen->setCellValue('A1', 'Informe de Ventas Externas - RESUMEN GENERAL');
        $sheetResumen->mergeCells('A1:C1');
        $sheetResumen->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheetResumen->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheetResumen->setCellValue('A2', 'Empresa: ' . ($empresa->Nombre ?? '') .
            ($fechaInicial || $fechaFinal ? '  |  Del ' . ($fechaInicial ?: '...') . ' al ' . ($fechaFinal ?: '...') : ''));
        $sheetResumen->mergeCells('A2:C2');
        $sheetResumen->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headersResumen = ['Producto', 'Unidades Vendidas', 'Monto'];
        foreach ($headersResumen as $idx => $h) {
            $col = chr(65 + $idx);
            $sheetResumen->setCellValue("{$col}4", $h);
        }
        $sheetResumen->getStyle('A4:C4')->getFont()->setBold(true);
        $sheetResumen->getStyle('A4:C4')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheetResumen->getStyle('A4:C4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
        $sheetResumen->getRowDimension(4)->setRowHeight(22);

        // Agrupar por producto (sin sucursal)
        $resumenPorProducto = [];
        foreach ($datos as $d) {
            $idProd = $d->IdProductoMapeado ?? 0;
            if (!isset($resumenPorProducto[$idProd])) {
                $resumenPorProducto[$idProd] = [
                    'producto' => $d->producto,
                    'unidades' => 0,
                    'monto'    => 0,
                ];
            }
            $resumenPorProducto[$idProd]['unidades'] += (float) $d->unidades;
            $resumenPorProducto[$idProd]['monto'] += (float) $d->monto;
        }

        usort($resumenPorProducto, fn($a, $b) => strcmp($a['producto'], $b['producto']));

        $filaResumen = 5;
        $totalGeneralUnidades = 0;
        $totalGeneralMonto = 0;

        foreach ($resumenPorProducto as $r) {
            $sheetResumen->setCellValue("A{$filaResumen}", $r['producto']);
            $sheetResumen->setCellValue("B{$filaResumen}", $r['unidades']);
            $sheetResumen->setCellValue("C{$filaResumen}", $r['monto']);

            $sheetResumen->getStyle("A{$filaResumen}:C{$filaResumen}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheetResumen->getStyle("C{$filaResumen}")->getNumberFormat()->setFormatCode('#,##0.00');

            $totalGeneralUnidades += $r['unidades'];
            $totalGeneralMonto += $r['monto'];
            $filaResumen++;
        }

        $sheetResumen->setCellValue("A{$filaResumen}", 'TOTAL');
        $sheetResumen->setCellValue("B{$filaResumen}", $totalGeneralUnidades);
        $sheetResumen->setCellValue("C{$filaResumen}", $totalGeneralMonto);
        $sheetResumen->getStyle("A{$filaResumen}:C{$filaResumen}")->getFont()->setBold(true);
        $sheetResumen->getStyle("A{$filaResumen}:C{$filaResumen}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8F5E9');
        $sheetResumen->getStyle("A{$filaResumen}:C{$filaResumen}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
        $sheetResumen->getStyle("C{$filaResumen}")->getNumberFormat()->setFormatCode('#,##0.00');

        $sheetResumen->getColumnDimension('A')->setWidth(50);
        $sheetResumen->getColumnDimension('B')->setWidth(20);
        $sheetResumen->getColumnDimension('C')->setWidth(20);
        $sheetResumen->freezePane('A5');

        // ====================================================
        // HOJAS POR SUCURSAL (solo con registros)
        // ====================================================
        $nombresUsados = ['RESUMEN' => true];

        foreach ($sucursales as $suc) {
            $sucId = (int) $suc->IdClienteSucursal;
            $sucRegistros = $porSucursal[$sucId] ?? [];

            if (empty($sucRegistros)) continue;

            $sheetSuc = $spreadsheet->createSheet();
            $nombreHoja = $this->sanitizarNombreHoja($suc, $nombresUsados);
            $nombresUsados[$nombreHoja] = true;
            $sheetSuc->setTitle($nombreHoja);

            $nombreSucFull = $suc->Nombre . ($suc->NumeroSucursal ? ' (N° ' . $suc->NumeroSucursal . ')' : '');

            $sheetSuc->setCellValue('A1', 'Informe de Ventas - ' . $nombreSucFull);
            $sheetSuc->mergeCells('A1:E1');
            $sheetSuc->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheetSuc->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheetSuc->setCellValue('A2', 'Empresa: ' . ($empresa->Nombre ?? '') .
                '  |  Sucursal: ' . $nombreSucFull .
                ($fechaInicial || $fechaFinal ? '  |  Del ' . ($fechaInicial ?: '...') . ' al ' . ($fechaFinal ?: '...') : ''));
            $sheetSuc->mergeCells('A2:E2');
            $sheetSuc->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $headers = ['Código', 'Producto', 'Registros', 'Unidades', 'Monto'];
            foreach ($headers as $idx => $h) {
                $col = chr(65 + $idx);
                $sheetSuc->setCellValue("{$col}4", $h);
            }
            $sheetSuc->getStyle('A4:E4')->getFont()->setBold(true);
            $sheetSuc->getStyle('A4:E4')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheetSuc->getStyle('A4:E4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
            $sheetSuc->getRowDimension(4)->setRowHeight(22);

            // Agrupar por turno
            $porTurno = [];
            foreach ($sucRegistros as $r) {
                $turnoId = $r->IdTurno ?? 0;
                $porTurno[$turnoId][] = $r;
            }

            $fila = 5;
            $subtotalSucUnidades = 0;
            $subtotalSucMonto = 0;
            $subtotalSucRegistros = 0;

            foreach ($porTurno as $turnoId => $turnoRegistros) {
                $turnoNombre = $turnoId ? ($turnosMap[$turnoId] ?? 'Turno #' . $turnoId) : 'Sin turno';

                // Título del turno
                $sheetSuc->setCellValue("A{$fila}", $turnoNombre);
                $sheetSuc->mergeCells("A{$fila}:E{$fila}");
                $sheetSuc->getStyle("A{$fila}")->getFont()->setBold(true)->setSize(11);
                $sheetSuc->getStyle("A{$fila}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF3CD');
                $sheetSuc->getStyle("A{$fila}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                $sheetSuc->getRowDimension($fila)->setRowHeight(20);
                $fila++;

                $subtotalTurnoUnidades = 0;
                $subtotalTurnoMonto = 0;
                $subtotalTurnoRegistros = 0;

                foreach ($turnoRegistros as $r) {
                    $sheetSuc->setCellValue("A{$fila}", $r->IdProductoMapeado);
                    $sheetSuc->setCellValue("B{$fila}", $r->producto);
                    $sheetSuc->setCellValue("C{$fila}", $r->registros);
                    $sheetSuc->setCellValue("D{$fila}", (float) $r->unidades);
                    $sheetSuc->setCellValue("E{$fila}", (float) $r->monto);
                    $sheetSuc->getStyle("A{$fila}:E{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

                    $subtotalTurnoUnidades += (float) $r->unidades;
                    $subtotalTurnoMonto += (float) $r->monto;
                    $subtotalTurnoRegistros += (int) $r->registros;
                    $fila++;
                }

                // Subtotal del turno
                $sheetSuc->setCellValue("B{$fila}", 'Subtotal ' . $turnoNombre);
                $sheetSuc->setCellValue("C{$fila}", $subtotalTurnoRegistros);
                $sheetSuc->setCellValue("D{$fila}", $subtotalTurnoUnidades);
                $sheetSuc->setCellValue("E{$fila}", $subtotalTurnoMonto);
                $sheetSuc->getStyle("B{$fila}:E{$fila}")->getFont()->setBold(true)->setItalic(true);
                $sheetSuc->getStyle("A{$fila}:E{$fila}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
                $fila++;

                $subtotalSucUnidades += $subtotalTurnoUnidades;
                $subtotalSucMonto += $subtotalTurnoMonto;
                $subtotalSucRegistros += $subtotalTurnoRegistros;
            }

            // Total de la sucursal
            $sheetSuc->setCellValue("B{$fila}", 'TOTAL ' . $nombreSucFull);
            $sheetSuc->setCellValue("C{$fila}", $subtotalSucRegistros);
            $sheetSuc->setCellValue("D{$fila}", $subtotalSucUnidades);
            $sheetSuc->setCellValue("E{$fila}", $subtotalSucMonto);
            $sheetSuc->getStyle("B{$fila}:E{$fila}")->getFont()->setBold(true);
            $sheetSuc->getStyle("A{$fila}:E{$fila}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8F5E9');
            $sheetSuc->getStyle("A{$fila}:E{$fila}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);

            $sheetSuc->getColumnDimension('A')->setWidth(14);
            $sheetSuc->getColumnDimension('B')->setWidth(45);
            $sheetSuc->getColumnDimension('C')->setWidth(12);
            $sheetSuc->getColumnDimension('D')->setWidth(14);
            $sheetSuc->getColumnDimension('E')->setWidth(16);

            $sheetSuc->getStyle("C5:E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheetSuc->freezePane('A5');
        }

        $spreadsheet->setActiveSheetIndex(0);

        $nombreArchivo = 'InformeVentasExternasPorSucursal_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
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