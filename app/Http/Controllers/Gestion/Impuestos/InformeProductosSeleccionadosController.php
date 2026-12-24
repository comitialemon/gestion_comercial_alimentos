<?php

namespace App\Http\Controllers\Gestion\Impuestos;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Impuestos\VentaExternaProductoConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class InformeProductosSeleccionadosController extends Controller
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }

    /**
     * Vista principal: muestra todos los productos detalle
     * con checkboxes, cargando los que ya están guardados en la config
     */
    public function index()
    {
        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');

        // Productos detalle del cliente
        $productosDetalle = $this->g()
            ->table('inventario_productodetalle')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->orderBy('Descripcion')
            ->get(['IdProducto as id', 'Codigo as codigo', 'Descripcion as nombre'])
            ->map(fn($p) => [
                'id'     => (int) $p->id,
                'codigo' => $p->codigo,
                'nombre' => $p->nombre,
            ])
            ->values();

        // Seleccionados actuales (configuración guardada)
        $seleccionados = $this->g()
            ->table('impuestos_ventas_externas_productos')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId)
            ->where('ActivoInactivo', 0)
            ->pluck('IdProductoDetalle')
            ->map(fn($id) => (int) $id)
            ->values()
            ->all();

        return Inertia::render('Gestion/Impuestos/InformeProductosSeleccionados/Index', [
            'productosDetalle' => $productosDetalle,
            'seleccionados'    => $seleccionados,
            'sucursalNombre'   => session('cliente_sucursal_nombre'),
            'turnoNombre'      => session('turno_nombre'),
        ]);
    }

    /**
     * Guardar la selección de productos
     * Recibe array de IDs seleccionados y reemplaza la config actual
     */
    public function guardarSeleccion(Request $request)
    {
        $request->validate([
            'productos' => 'array',
            'productos.*' => 'integer',
        ]);

        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');
        $operadorId = (int) session('operador_id');
        $productos  = $request->productos ?? [];

        try {
            DB::beginTransaction();

            // 🔥 Desactivar todos los actuales de esta sucursal
            $this->g()
                ->table('impuestos_ventas_externas_productos')
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->where('ActivoInactivo', 0)
                ->update([
                    'ActivoInactivo' => 1,
                    'IdOperadorActualiza' => $operadorId,
                    'FechaActualiza' => now(),
                ]);

            // 🔥 Activar/insertar los seleccionados
            if (!empty($productos)) {
                $ahora = now();
                $existentes = $this->g()
                    ->table('impuestos_ventas_externas_productos')
                    ->where('IdCliente', $clienteId)
                    ->where('IdClienteSucursal', $sucursalId)
                    ->whereIn('IdProductoDetalle', $productos)
                    ->pluck('IdProductoDetalle')
                    ->map(fn($id) => (int) $id)
                    ->all();

                // Los que ya existían → reactivar
                if (!empty($existentes)) {
                    $this->g()
                        ->table('impuestos_ventas_externas_productos')
                        ->where('IdCliente', $clienteId)
                        ->where('IdClienteSucursal', $sucursalId)
                        ->whereIn('IdProductoDetalle', $existentes)
                        ->update([
                            'ActivoInactivo' => 0,
                            'IdOperadorActualiza' => $operadorId,
                            'FechaActualiza' => $ahora,
                        ]);
                }

                // Los que no existían → insertar
                $nuevos = array_diff($productos, $existentes);
                $insertar = [];
                foreach ($nuevos as $idProducto) {
                    $insertar[] = [
                        'IdCliente' => $clienteId,
                        'IdClienteSucursal' => $sucursalId,
                        'IdProductoDetalle' => (int) $idProducto,
                        'ActivoInactivo' => 0,
                        'IdOperadorConfigura' => $operadorId,
                        'FechaConfigura' => $ahora,
                    ];
                }
                if (!empty($insertar)) {
                    $this->g()
                        ->table('impuestos_ventas_externas_productos')
                        ->insert($insertar);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'mensaje' => 'Selección guardada correctamente',
                'total'   => count($productos),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error guardando selección de productos: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error'   => 'Error al guardar: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Exportar el informe en Excel de los productos seleccionados en la config
     */
    public function exportarExcel(Request $request)
    {
        set_time_limit(0);

        $request->validate([
            'fecha_inicial' => 'nullable|date',
            'fecha_final' => 'nullable|date|after_or_equal:fecha_inicial',
        ]);

        $clienteId   = (int) session('cliente_id');
        $sucursalId  = (int) session('cliente_sucursal_id');
        $fechaInicial = $request->fecha_inicial;
        $fechaFinal   = $request->fecha_final;

        // 🔥 Obtener productos seleccionados de la config
        $productos = $this->g()
            ->table('impuestos_ventas_externas_productos')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId)
            ->where('ActivoInactivo', 0)
            ->pluck('IdProductoDetalle')
            ->map(fn($id) => (int) $id)
            ->values()
            ->all();

        if (empty($productos)) {
            return response()->json([
                'error' => 'No hay productos seleccionados en la configuración. Selecciona al menos uno.'
            ], 422);
        }

        // 🔥 Query con los productos seleccionados
        $query = $this->g()
            ->table('impuestos_ventas_externas_importacion_detalle as d')
            ->join('impuestos_ventas_externas_importacion as i', 'i.IdImportacion', '=', 'd.IdImportacion')
            ->join('inventario_productodetalle as pd', 'pd.IdProducto', '=', 'd.IdProductoDetalle')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->whereIn('d.IdProductoDetalle', $productos);

        if ($fechaInicial && $fechaFinal) {
            $query->whereBetween('i.Fecha', [$fechaInicial, $fechaFinal]);
        } elseif ($fechaInicial) {
            $query->where('i.Fecha', '>=', $fechaInicial);
        } elseif ($fechaFinal) {
            $query->where('i.Fecha', '<=', $fechaFinal);
        }

        $datos = $query
            ->groupBy('d.IdProductoDetalle', 'pd.Codigo', 'pd.Descripcion')
            ->selectRaw('
                d.IdProductoDetalle as id_producto,
                pd.Codigo as codigo,
                pd.Descripcion as nombre,
                SUM(d.CantidadTotal) as total_cantidad,
                SUM(d.Porcion * i.Cantidad) as total_unidades_porcion,
                COUNT(DISTINCT d.IdImportacion) as total_registros,
                SUM(
                    CASE 
                        WHEN i.Cantidad > 0 
                        THEN (d.Porcion * i.Cantidad / NULLIF((
                            SELECT SUM(d2.Porcion) 
                            FROM impuestos_ventas_externas_importacion_detalle d2 
                            WHERE d2.IdImportacion = i.IdImportacion
                        ), 0)) * i.PrecioNeto
                        ELSE 0
                    END
                ) as total_monto
            ')
            ->orderBy('pd.Descripcion')
            ->get();

        if ($datos->isEmpty()) {
            return response()->json([
                'error' => 'No hay datos para los productos seleccionados en el rango de fechas.'
            ], 422);
        }

        // 🔥 Excel
        $spreadsheet = new Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();

        $worksheet->setCellValue('A1', 'Informe de Productos Detalle Seleccionados');
        $worksheet->mergeCells('A1:F1');
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $worksheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $worksheet->setCellValue('A2', 'Sucursal: ' . (session('cliente_sucursal_nombre') ?? '') .
            (session('turno_nombre') ? ' — Turno: ' . session('turno_nombre') : ''));
        $worksheet->mergeCells('A2:F2');
        $worksheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = ['Código', 'Producto Detalle', 'Registros', 'Cantidad Total', 'Unidades por Porción', 'Monto'];
        foreach ($headers as $idx => $h) {
            $col = chr(65 + $idx);
            $worksheet->setCellValue("{$col}4", $h);
        }
        $worksheet->getStyle('A4:F4')->getFont()->setBold(true);
        $worksheet->getStyle('A4:F4')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $worksheet->getStyle('A4:F4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');

        $fila = 5;
        $totalCantidad = 0;
        $totalPorcion = 0;
        $totalRegistros = 0;
        $totalMonto = 0;

        foreach ($datos as $d) {
            $worksheet->setCellValue("A{$fila}", $d->codigo);
            $worksheet->setCellValue("B{$fila}", $d->nombre);
            $worksheet->setCellValue("C{$fila}", $d->total_registros);
            $worksheet->setCellValue("D{$fila}", (float) $d->total_cantidad);
            $worksheet->setCellValue("E{$fila}", (float) $d->total_unidades_porcion);
            $worksheet->setCellValue("F{$fila}", (float) $d->total_monto);

            $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

            $totalCantidad += (float) $d->total_cantidad;
            $totalPorcion += (float) $d->total_unidades_porcion;
            $totalRegistros += (int) $d->total_registros;
            $totalMonto += (float) $d->total_monto;

            $fila++;
        }

        $worksheet->setCellValue("B{$fila}", 'TOTAL GENERAL');
        $worksheet->setCellValue("C{$fila}", $totalRegistros);
        $worksheet->setCellValue("D{$fila}", $totalCantidad);
        $worksheet->setCellValue("E{$fila}", $totalPorcion);
        $worksheet->setCellValue("F{$fila}", $totalMonto);
        $worksheet->getStyle("A{$fila}:F{$fila}")->getFont()->setBold(true);
        $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);

        $worksheet->getColumnDimension('A')->setWidth(18);
        $worksheet->getColumnDimension('B')->setWidth(40);
        $worksheet->getColumnDimension('C')->setWidth(12);
        $worksheet->getColumnDimension('D')->setWidth(16);
        $worksheet->getColumnDimension('E')->setWidth(20);
        $worksheet->getColumnDimension('F')->setWidth(16);

        $worksheet->getStyle("D5:F{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

        $nombreArchivo = 'InformeProductosDetalle_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }
}