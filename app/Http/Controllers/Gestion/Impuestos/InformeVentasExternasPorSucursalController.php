<?php

namespace App\Http\Controllers\Gestion\Impuestos;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class InformeVentasExternasPorSucursalController extends Controller
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }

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

        return Inertia::render('Gestion/Impuestos/InformeVentasExternasPorSucursal/Index', [
            'sucursales' => $sucursales,
            'turnos'     => $turnos,
            'fechaHoy'   => date('Y-m-d'),
        ]);
    }

    /**
     * Exportar el informe en Excel
     */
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

        // Cachear nombres de turnos
        $turnosMap = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->pluck('Nombre', 'IdTurno')
            ->all();

        // 4. CREAR SPREADSHEET CON 2 HOJAS MÍNIMO
        $spreadsheet = new Spreadsheet();

        // ====================================================
        // HOJA 1: RESUMEN
        // ====================================================
        $sheetResumen = $spreadsheet->getActiveSheet();
        $sheetResumen->setTitle('RESUMEN');

        $sheetResumen->setCellValue('A1', 'Informe de Ventas Externas por Sucursal - RESUMEN');
        $sheetResumen->mergeCells('A1:F1');
        $sheetResumen->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheetResumen->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheetResumen->setCellValue('A2', 'Empresa: ' . ($empresa->Nombre ?? '') .
            ($fechaInicial || $fechaFinal ? '  |  Del ' . ($fechaInicial ?: '...') . ' al ' . ($fechaFinal ?: '...') : ''));
        $sheetResumen->mergeCells('A2:F2');
        $sheetResumen->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Cabeceras del resumen
        $headersResumen = ['Sucursal', 'Registros', 'Unidades', 'Monto', '% del Total'];
        foreach ($headersResumen as $idx => $h) {
            $col = chr(65 + $idx);
            $sheetResumen->setCellValue("{$col}4", $h);
        }
        $sheetResumen->getStyle('A4:E4')->getFont()->setBold(true);
        $sheetResumen->getStyle('A4:E4')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheetResumen->getStyle('A4:E4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
        $sheetResumen->getRowDimension(4)->setRowHeight(22);

        $filaResumen = 5;
        $totalGeneralRegistros = 0;
        $totalGeneralUnidades = 0;
        $totalGeneralMonto = 0;

        // Calcular totales primero (para el % del total)
        foreach ($sucursales as $suc) {
            $sucId = (int) $suc->IdClienteSucursal;
            $sucRegistros = $porSucursal[$sucId] ?? [];
            foreach ($sucRegistros as $r) {
                $totalGeneralRegistros += (int) $r->registros;
                $totalGeneralUnidades += (float) $r->unidades;
                $totalGeneralMonto += (float) $r->monto;
            }
        }

        $sucursalesConDatos = 0;

        foreach ($sucursales as $suc) {
            $sucId = (int) $suc->IdClienteSucursal;
            $sucRegistros = $porSucursal[$sucId] ?? [];

            if (empty($sucRegistros)) continue;

            $sucRegistrosTotal = 0;
            $sucUnidadesTotal = 0;
            $sucMontoTotal = 0;

            foreach ($sucRegistros as $r) {
                $sucRegistrosTotal += (int) $r->registros;
                $sucUnidadesTotal += (float) $r->unidades;
                $sucMontoTotal += (float) $r->monto;
            }

            $pct = $totalGeneralMonto > 0 ? ($sucMontoTotal / $totalGeneralMonto) * 100 : 0;

            $nombreSuc = $suc->Nombre . ($suc->NumeroSucursal ? ' (N° ' . $suc->NumeroSucursal . ')' : '');

            $sheetResumen->setCellValue("A{$filaResumen}", $nombreSuc);
            $sheetResumen->setCellValue("B{$filaResumen}", $sucRegistrosTotal);
            $sheetResumen->setCellValue("C{$filaResumen}", $sucUnidadesTotal);
            $sheetResumen->setCellValue("D{$filaResumen}", $sucMontoTotal);
            $sheetResumen->setCellValue("E{$filaResumen}", $pct / 100);

            $sheetResumen->getStyle("A{$filaResumen}:E{$filaResumen}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheetResumen->getStyle("E{$filaResumen}")->getNumberFormat()->setFormatCode('0.00%');
            $sheetResumen->getStyle("D{$filaResumen}")->getNumberFormat()->setFormatCode('#,##0.00');

            $filaResumen++;
            $sucursalesConDatos++;
        }

        // Total general del resumen
        $sheetResumen->setCellValue("A{$filaResumen}", 'TOTAL GENERAL');
        $sheetResumen->setCellValue("B{$filaResumen}", $totalGeneralRegistros);
        $sheetResumen->setCellValue("C{$filaResumen}", $totalGeneralUnidades);
        $sheetResumen->setCellValue("D{$filaResumen}", $totalGeneralMonto);
        $sheetResumen->setCellValue("E{$filaResumen}", 1);
        $sheetResumen->getStyle("A{$filaResumen}:E{$filaResumen}")->getFont()->setBold(true);
        $sheetResumen->getStyle("A{$filaResumen}:E{$filaResumen}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8F5E9');
        $sheetResumen->getStyle("A{$filaResumen}:E{$filaResumen}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
        $sheetResumen->getStyle("E{$filaResumen}")->getNumberFormat()->setFormatCode('0.00%');
        $sheetResumen->getStyle("D{$filaResumen}")->getNumberFormat()->setFormatCode('#,##0.00');

        // Anchos de la hoja resumen
        $sheetResumen->getColumnDimension('A')->setWidth(35);
        $sheetResumen->getColumnDimension('B')->setWidth(14);
        $sheetResumen->getColumnDimension('C')->setWidth(16);
        $sheetResumen->getColumnDimension('D')->setWidth(18);
        $sheetResumen->getColumnDimension('E')->setWidth(14);

        // Congelar cabecera
        $sheetResumen->freezePane('A5');

        // ====================================================
        // HOJAS 2..N+1: UNA POR SUCURSAL
        // ====================================================
        $nombresUsados = ['RESUMEN' => true]; // evitar duplicados

        foreach ($sucursales as $suc) {
            $sucId = (int) $suc->IdClienteSucursal;
            $sucRegistros = $porSucursal[$sucId] ?? [];

            if (empty($sucRegistros)) continue;

            // Crear nueva hoja
            $sheetSuc = $spreadsheet->createSheet();

            // 🔥 Nombre de hoja sanitizado
            $nombreHoja = $this->sanitizarNombreHoja($suc, $nombresUsados);
            $nombresUsados[$nombreHoja] = true;
            $sheetSuc->setTitle($nombreHoja);

            // Título
            $nombreSucFull = $suc->Nombre . ($suc->NumeroSucursal ? ' (N° ' . $suc->NumeroSucursal . ')' : '');
            $sheetSuc->setCellValue('A1', 'Informe de Ventas - ' . $nombreSucFull);
            $sheetSuc->mergeCells('A1:F1');
            $sheetSuc->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheetSuc->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheetSuc->setCellValue('A2', 'Empresa: ' . ($empresa->Nombre ?? '') .
                '  |  Sucursal: ' . $nombreSucFull .
                ($fechaInicial || $fechaFinal ? '  |  Del ' . ($fechaInicial ?: '...') . ' al ' . ($fechaFinal ?: '...') : ''));
            $sheetSuc->mergeCells('A2:F2');
            $sheetSuc->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Cabeceras
            $headers = ['Turno', 'Producto', 'Registros', 'Unidades', 'Monto', ''];
            foreach ($headers as $idx => $h) {
                $col = chr(65 + $idx);
                $sheetSuc->setCellValue("{$col}4", $h);
            }
            $sheetSuc->getStyle('A4:F4')->getFont()->setBold(true);
            $sheetSuc->getStyle('A4:F4')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheetSuc->getStyle('A4:F4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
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

                // 🔥 Título del turno (merge A:F)
                $sheetSuc->setCellValue("A{$fila}", $turnoNombre);
                $sheetSuc->mergeCells("A{$fila}:F{$fila}");
                $sheetSuc->getStyle("A{$fila}")->getFont()->setBold(true)->setSize(11);
                $sheetSuc->getStyle("A{$fila}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF3CD');
                $sheetSuc->getStyle("A{$fila}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                $sheetSuc->getRowDimension($fila)->setRowHeight(20);
                $fila++;

                $subtotalTurnoUnidades = 0;
                $subtotalTurnoMonto = 0;
                $subtotalTurnoRegistros = 0;

                foreach ($turnoRegistros as $r) {
                    $sheetSuc->setCellValue("A{$fila}", '');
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

            // Anchos
            $sheetSuc->getColumnDimension('A')->setWidth(18);
            $sheetSuc->getColumnDimension('B')->setWidth(45);
            $sheetSuc->getColumnDimension('C')->setWidth(12);
            $sheetSuc->getColumnDimension('D')->setWidth(14);
            $sheetSuc->getColumnDimension('E')->setWidth(16);
            $sheetSuc->getColumnDimension('F')->setWidth(5);

            // Formato de números
            $sheetSuc->getStyle("C5:E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

            // Congelar cabecera
            $sheetSuc->freezePane('A5');
        }

        // Seleccionar la hoja RESUMEN al abrir
        $spreadsheet->setActiveSheetIndex(0);

        // Descargar
        $nombreArchivo = 'InformeVentasExternasPorSucursal_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Sanitiza el nombre de una hoja de Excel:
     * - Máximo 31 caracteres
     * - Sin caracteres prohibidos: \ / ? * [ ] :
     * - Si ya existe, agrega un sufijo numérico
     */
    private function sanitizarNombreHoja($sucursal, array $nombresUsados): string
    {
        // Construir nombre base
        $base = ($sucursal->NumeroSucursal ? 'N' . $sucursal->NumeroSucursal . '-' : '') . $sucursal->Nombre;

        // Quitar caracteres prohibidos
        $base = preg_replace('/[\\\\\\/\\?\\*\\[\\]\\:]/', '', $base);
        $base = trim($base);

        // Limitar a 31 caracteres
        if (strlen($base) > 31) {
            $base = substr($base, 0, 31);
        }

        // Si está vacío, usar un nombre genérico
        if ($base === '') {
            $base = 'Sucursal';
        }

        // Evitar duplicados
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