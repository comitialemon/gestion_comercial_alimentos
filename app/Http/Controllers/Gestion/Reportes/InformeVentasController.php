<?php

namespace App\Http\Controllers\Gestion\Reportes;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PuntoVenta\PagoVentaController;
use App\Models\Gestion\Impuestos\Venta;
use App\Models\Gestion\Impuestos\VentaEstado;
use App\Models\Gestion\Todos\Operador;
use App\Models\Gestion\Todos\ClienteSucursal;
use App\Models\Gestion\Todos\Identificador;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class InformeVentasController extends Controller
{
    /**
     * 📋 GRID DE INFORME DE VENTAS
     */
    public function index(Request $request)
    {
        $clienteId = session('cliente_id');

        // =============================================
        // CONSULTA PRINCIPAL (con todos los filtros)
        // =============================================
        $query = Venta::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->where('IdEstado', 1);

        // FILTROS
        if ($request->filled('sucursal_id') && $request->sucursal_id !== '') {
            $query->where('IdClienteSucursal', $request->sucursal_id);
        }

        if ($request->filled('vendedor_id') && $request->vendedor_id !== '') {
            $query->where('IdOperadorIngresa', $request->vendedor_id);
        }

        if ($request->filled('comisionista_id') && $request->comisionista_id !== '') {
            $query->where('IdComisionista', $request->comisionista_id);
        }

        // 🔥 filtro por NIT
        if ($request->filled('nit') && $request->nit !== '') {
            $nit = $request->nit;
            $query->whereHas('identificador', function ($q) use ($nit) {
                $q->where('CI_NIT', 'like', "%{$nit}%");
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('NumeroFactura', 'like', "%{$search}%")
                  ->orWhere('NumeroAutorizacion', 'like', "%{$search}%");
            });
        }

        // =============================================
        // ESTADÍSTICAS (respetan los filtros activos)
        // ⚠️ Deben calcularse ANTES de paginar para no perder la query filtrada
        // =============================================
        $estadisticasQuery = clone $query;

        $totalVentasGeneral = (clone $estadisticasQuery)->count();
        $totalImporteGeneral = (clone $estadisticasQuery)->sum('ImporteVenta');

        $sucursalSeleccionada = $request->sucursal_id;
        $estadisticasPorSucursal = [];

        // Catálogo de sucursales (se usa también para las tarjetas)
        $sucursales = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre as nombre', 'NumeroSucursal as numero']);

        if ($sucursalSeleccionada) {
            $sucursal = $sucursales->firstWhere('id', $sucursalSeleccionada);
            $estadisticasPorSucursal[] = [
                'sucursal_id' => $sucursalSeleccionada,
                'sucursal_nombre' => $sucursal ? $sucursal->nombre : 'Sucursal seleccionada',
                'total_ventas' => $totalVentasGeneral,
                'total_importe' => $totalImporteGeneral,
            ];
        } else {
            $porSucursal = (clone $estadisticasQuery)
                ->select(
                    'IdClienteSucursal',
                    DB::raw('COUNT(*) as total_ventas'),
                    DB::raw('SUM(ImporteVenta) as total_importe')
                )
                ->groupBy('IdClienteSucursal')
                ->get()
                ->keyBy('IdClienteSucursal');

            foreach ($sucursales as $sucursal) {
                $fila = $porSucursal->get($sucursal->id);
                $estadisticasPorSucursal[] = [
                    'sucursal_id' => $sucursal->id,
                    'sucursal_nombre' => $sucursal->nombre,
                    'total_ventas' => $fila ? (int) $fila->total_ventas : 0,
                    'total_importe' => $fila ? (float) $fila->total_importe : 0,
                ];
            }
        }

        // =============================================
        // PAGINACIÓN DE VENTAS
        // =============================================
        $ventas = $query->orderBy('FechaVenta', 'desc')
            ->paginate(20)
            ->withQueryString();

        // =============================================
        // ENRIQUECER DATOS
        // =============================================
        $ventas->getCollection()->transform(function ($venta) {
            $estado = VentaEstado::find($venta->IdEstado);
            $venta->estado_nombre = $estado ? $estado->Detalle : 'Desconocido';
            $venta->estado_abrev = $estado ? $estado->Abreviacion : '?';

            $cliente = Identificador::find($venta->IdNIT);
            $venta->cliente_nit = $cliente ? $cliente->CI_NIT : '0';
            $venta->cliente_nombre = $cliente ? $cliente->Nombre : 'CONSUMIDOR FINAL';

            $operador = Operador::with('identificador')->find($venta->IdOperadorIngresa);
            $venta->vendedor_nombre = $operador && $operador->identificador
                ? $operador->identificador->Nombre
                : 'Desconocido';

            $sucursal = ClienteSucursal::find($venta->IdClienteSucursal);
            $venta->sucursal_nombre = $sucursal ? $sucursal->Nombre : 'Sin sucursal';
            $venta->sucursal_numero = $sucursal ? $sucursal->NumeroSucursal : null;

            if ($venta->IdComisionista) {
                $comisionista = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas_comisionitas as c')
                    ->join('todos_identificador as i', 'c.IdIdentificador', '=', 'i.IdIdentificador')
                    ->where('c.IdComisionista', $venta->IdComisionista)
                    ->first();
                $venta->comisionista_nombre = $comisionista ? $comisionista->Nombre : 'Sin comisionista';
            } else {
                $venta->comisionista_nombre = 'Sin comisionista';
            }

            return $venta;
        });

        // =============================================
        // CATÁLOGOS PARA FILTROS
        // =============================================

        // Vendedores
        $vendedores = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador_sucursaldb as tos')
            ->join('todos_operador as t', 'tos.IdOperador', '=', 't.IdOperador')
            ->join('todos_identificador as ti', 't.IdIdentificador', '=', 'ti.IdIdentificador')
            ->where('tos.IdCliente', $clienteId)
            ->where('t.ActivoInactivo', 0)
            ->select(
                't.IdOperador as id',
                DB::raw("CONCAT(ti.CI_NIT, ' - ', ti.Nombre) as nombre_completo"),
                'ti.IdIdentificador',
                'ti.Nombre'
            )
            ->distinct()
            ->orderBy('ti.Nombre', 'asc')
            ->get();

        if ($vendedores->isEmpty()) {
            $vendedores = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as t')
                ->join('todos_identificador as ti', 't.IdIdentificador', '=', 'ti.IdIdentificador')
                ->where('t.ActivoInactivo', 0)
                ->select(
                    't.IdOperador as id',
                    DB::raw("CONCAT(ti.CI_NIT, ' - ', ti.Nombre) as nombre_completo"),
                    'ti.IdIdentificador',
                    'ti.Nombre'
                )
                ->orderBy('ti.Nombre', 'asc')
                ->get();
        }

        // Comisionistas
        $comisionistas = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_comisionitas as c')
            ->join('todos_identificador as i', 'c.IdIdentificador', '=', 'i.IdIdentificador')
            ->where('c.IdCliente', $clienteId)
            ->select('c.IdComisionista as id', 'i.Nombre as nombre')
            ->orderBy('i.Nombre', 'asc')
            ->get();

        return Inertia::render('Gestion/Reportes/InformeVentas/Index', [
            'ventas' => $ventas,
            'sucursales' => $sucursales,
            'vendedores' => $vendedores,
            'comisionistas' => $comisionistas,
            'estadisticas' => [
                'total_ventas' => $totalVentasGeneral,
                'total_importe' => $totalImporteGeneral,
                'por_sucursal' => $estadisticasPorSucursal,
                'sucursal_seleccionada' => $sucursalSeleccionada,
            ],
            'filtros' => [
                'sucursal_id' => $request->sucursal_id,
                'vendedor_id' => $request->vendedor_id,
                'comisionista_id' => $request->comisionista_id,
                'nit' => $request->nit,
                'search' => $request->search,
            ],
        ]);
    }

    /**
     * 📤 EXPORTAR A EXCEL (Resumen al inicio + una hoja por sucursal, sin color de cabecera)
     */
    public function exportarExcel(Request $request)
    {
        $clienteId = session('cliente_id');

        // ---------- MISMA CONSULTA QUE index ----------
        $query = Venta::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->where('IdEstado', 1);

        if ($request->filled('sucursal_id') && $request->sucursal_id !== '') {
            $query->where('IdClienteSucursal', $request->sucursal_id);
        }
        if ($request->filled('vendedor_id') && $request->vendedor_id !== '') {
            $query->where('IdOperadorIngresa', $request->vendedor_id);
        }
        if ($request->filled('comisionista_id') && $request->comisionista_id !== '') {
            $query->where('IdComisionista', $request->comisionista_id);
        }
        if ($request->filled('nit') && $request->nit !== '') {
            $nit = $request->nit;
            $query->whereHas('identificador', function ($q) use ($nit) {
                $q->where('CI_NIT', 'like', "%{$nit}%");
            });
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('NumeroFactura', 'like', "%{$search}%")
                ->orWhere('NumeroAutorizacion', 'like', "%{$search}%");
            });
        }

        // Agrupamos por sucursal y ordenamos por fecha
        $ventas = $query->orderBy('IdClienteSucursal')
                        ->orderBy('FechaVenta', 'desc')
                        ->get();

        // ---------- DATOS DE EMPRESA ----------
        $empresa = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT', 'Direccion', 'Fono']);

        // ---------- AGRUPAR VENTAS POR SUCURSAL ----------
        $ventasPorSucursal = $ventas->groupBy('IdClienteSucursal');

        // ---------- CREAR EXCEL ----------
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $headers = ['N° Factura', 'Fecha', 'Estado', 'NIT', 'Importe', 'Comisionista', 'Vendedor', 'Sucursal'];
        $rowHeader = 6;
        $totalGeneral = 0;
        $resumenSucursales = [];

        // =====================================================
        // 1) HOJA RESUMEN (PRIMERA)
        // =====================================================
        $sheetResumen = $spreadsheet->createSheet();
        $sheetResumen->setTitle('Resumen');

        // =====================================================
        // 2) HOJAS POR SUCURSAL
        // =====================================================
        foreach ($ventasPorSucursal as $sucursalId => $ventasSucursal) {
            $sucursalObj = ClienteSucursal::find($sucursalId);
            $nombreSucursal = $sucursalObj ? $sucursalObj->Nombre : 'Sin sucursal';

            // Nombre de pestaña: máx 31 caracteres y sin caracteres inválidos
            $tituloHoja = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '', $nombreSucursal);
            $tituloHoja = mb_substr($tituloHoja, 0, 31);
            if ($tituloHoja === '') {
                $tituloHoja = 'Sucursal_' . $sucursalId;
            }

            // Evitar títulos duplicados
            $tituloBase = $tituloHoja;
            $contador = 2;
            while ($spreadsheet->getSheetByName($tituloHoja) !== null) {
                $tituloHoja = mb_substr($tituloBase, 0, 28) . '_' . $contador;
                $contador++;
            }

            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($tituloHoja);

            // ---- Encabezado de empresa ----
            $sheet->setCellValue('A1', 'INFORME DE VENTAS - ' . $nombreSucursal);
            $sheet->setCellValue('A2', 'Empresa: ' . ($empresa->Nombre ?? ''));
            $sheet->setCellValue('A3', 'NIT: ' . ($empresa->NIT ?? ''));
            $sheet->setCellValue('A4', 'Generado: ' . date('d/m/Y H:i'));
            $sheet->mergeCells('A1:H1');
            $sheet->mergeCells('A2:H2');
            $sheet->mergeCells('A3:H3');
            $sheet->mergeCells('A4:H4');

            $sheet->getStyle('A1')->applyFromArray([
                'font' => ['bold' => true, 'size' => 14],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet->getStyle('A2:A4')->applyFromArray([
                'font' => ['size' => 9],
            ]);

            // ---- Cabecera de columnas (SIN color de relleno) ----
            foreach ($headers as $i => $h) {
                $col = chr(65 + $i);
                $sheet->setCellValue($col . $rowHeader, $h);
            }

            $sheet->getStyle("A{$rowHeader}:H{$rowHeader}")->applyFromArray([
                'font' => ['bold' => true],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical'   => Alignment::VERTICAL_CENTER,
                ],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);

            // ---- Anchos de columna ----
            $sheet->getColumnDimension('A')->setWidth(16);
            $sheet->getColumnDimension('B')->setWidth(14);
            $sheet->getColumnDimension('C')->setWidth(12);
            $sheet->getColumnDimension('D')->setWidth(16);
            $sheet->getColumnDimension('E')->setWidth(14);
            $sheet->getColumnDimension('F')->setWidth(24);
            $sheet->getColumnDimension('G')->setWidth(24);
            $sheet->getColumnDimension('H')->setWidth(24);

            // ---- Filas de ventas ----
            $fila = $rowHeader + 1;
            $subtotalSucursal = 0;

            foreach ($ventasSucursal as $venta) {
                $estado = VentaEstado::find($venta->IdEstado);
                $cliente = Identificador::find($venta->IdNIT);
                $operador = Operador::with('identificador')->find($venta->IdOperadorIngresa);

                $comisionistaNombre = 'Sin comisionista';
                if ($venta->IdComisionista) {
                    $com = DB::connection('mysql_gestion_comercial_alimentos')
                        ->table('impuestos_ventas_comisionitas as c')
                        ->join('todos_identificador as i', 'c.IdIdentificador', '=', 'i.IdIdentificador')
                        ->where('c.IdComisionista', $venta->IdComisionista)
                        ->first();
                    $comisionistaNombre = $com ? $com->Nombre : 'Sin comisionista';
                }

                $sheet->setCellValue("A{$fila}", $venta->NumeroFactura);
                $sheet->setCellValue("B{$fila}", date('d/m/Y', strtotime($venta->FechaVenta)));
                $sheet->setCellValue("C{$fila}", $estado ? $estado->Abreviacion : '?');
                $sheet->setCellValue("D{$fila}", $cliente ? $cliente->CI_NIT : '0');
                $sheet->setCellValue("E{$fila}", $venta->ImporteVenta);
                $sheet->setCellValue("F{$fila}", $comisionistaNombre);
                $sheet->setCellValue("G{$fila}", $operador && $operador->identificador ? $operador->identificador->Nombre : 'Desconocido');
                $sheet->setCellValue("H{$fila}", $nombreSucursal);

                $sheet->getStyle("A{$fila}:H{$fila}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);
                $sheet->getStyle("E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

                $subtotalSucursal += (float) $venta->ImporteVenta;
                $fila++;
            }

            // ---- Subtotal de la sucursal ----
            $sheet->setCellValue("D{$fila}", 'SUBTOTAL SUCURSAL');
            $sheet->setCellValue("E{$fila}", $subtotalSucursal);
            $sheet->getStyle("D{$fila}:H{$fila}")->applyFromArray([
                'font' => ['bold' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $sheet->getStyle("E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

            // ---- Configuración de página de esta hoja ----
            $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
            $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
            $sheet->getPageSetup()->setFitToPage(false);
            $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, $rowHeader);
            $sheet->getPageMargins()->setTop(0.5);
            $sheet->getPageMargins()->setBottom(0.5);
            $sheet->getPageMargins()->setLeft(0.4);
            $sheet->getPageMargins()->setRight(0.4);

            $totalGeneral += $subtotalSucursal;
            $resumenSucursales[] = [
                'sucursal' => $nombreSucursal,
                'ventas'   => count($ventasSucursal),
                'total'    => $subtotalSucursal,
            ];
        }

        // =====================================================
        // 3) LLENAR HOJA RESUMEN (ya creada como primera hoja)
        // =====================================================
        $sheetResumen->setCellValue('A1', 'RESUMEN GENERAL POR SUCURSAL');
        $sheetResumen->mergeCells('A1:C1');
        $sheetResumen->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sheetResumen->setCellValue('A3', 'Sucursal');
        $sheetResumen->setCellValue('B3', 'Cant. Ventas');
        $sheetResumen->setCellValue('C3', 'Total Importe');
        $sheetResumen->getStyle('A3:C3')->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $filaRes = 4;
        foreach ($resumenSucursales as $r) {
            $sheetResumen->setCellValue("A{$filaRes}", $r['sucursal']);
            $sheetResumen->setCellValue("B{$filaRes}", $r['ventas']);
            $sheetResumen->setCellValue("C{$filaRes}", $r['total']);
            $sheetResumen->getStyle("A{$filaRes}:C{$filaRes}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $sheetResumen->getStyle("C{$filaRes}")->getNumberFormat()->setFormatCode('#,##0.00');
            $filaRes++;
        }

        $sheetResumen->setCellValue("A{$filaRes}", 'TOTAL GENERAL');
        $sheetResumen->setCellValue("B{$filaRes}", array_sum(array_column($resumenSucursales, 'ventas')));
        $sheetResumen->setCellValue("C{$filaRes}", $totalGeneral);
        $sheetResumen->getStyle("A{$filaRes}:C{$filaRes}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheetResumen->getStyle("C{$filaRes}")->getNumberFormat()->setFormatCode('#,##0.00');

        $sheetResumen->getColumnDimension('A')->setWidth(30);
        $sheetResumen->getColumnDimension('B')->setWidth(14);
        $sheetResumen->getColumnDimension('C')->setWidth(18);

        // Seleccionar la hoja Resumen al abrir
        $spreadsheet->setActiveSheetIndex(0);

        $nombreArchivo = 'InformeVentas_' . date('Ymd_His') . '.xls';
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xls($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * 🔥 Reimprimir factura desde el informe de ventas
     */
    public function reimprimir($id)
    {
        try {
            $venta = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdVentas', $id)
                ->where('IdCliente', session('cliente_id'))
                ->first();

            if (!$venta) {
                abort(404, 'Venta no encontrada');
            }

            if ((int) session('cliente_sucursal_id') !== (int) $venta->IdClienteSucursal) {
                session(['cliente_sucursal_id' => $venta->IdClienteSucursal]);
                Log::info('reimprimir: sesión de sucursal actualizada', [
                    'IdVentas' => $id,
                    'IdClienteSucursal' => $venta->IdClienteSucursal,
                ]);
            }

            $pagoController = app()->make(PagoVentaController::class);
            return $pagoController->facturaPdf($id);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('reimprimir: error', [
                'IdVentas' => $id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            abort(500, 'Error al reimprimir: ' . $e->getMessage());
        }
    }
}