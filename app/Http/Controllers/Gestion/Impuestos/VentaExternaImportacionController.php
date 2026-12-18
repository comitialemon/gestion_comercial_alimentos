<?php

namespace App\Http\Controllers\Gestion\Impuestos;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Impuestos\VentaExternaImportacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\IOFactory;

class VentaExternaImportacionController extends Controller
{
    private function g() { return DB::connection('mysql_gestion_comercial_alimentos'); }

    public function index()
    {
        $clienteId   = (int) session('cliente_id');
        $sucursalId  = (int) session('cliente_sucursal_id');
        $turnoId     = (int) session('turno_id');

        if (!$clienteId) {
            return redirect()->route('contexto.index')
                ->with('error', 'Debes seleccionar una empresa primero');
        }

        $contexto = [
            'empresa_id'      => $clienteId,
            'empresa_nombre'  => session('cliente_nombre'),
            'sucursal_id'     => $sucursalId,
            'sucursal_nombre' => session('cliente_sucursal_nombre'),
            'turno_id'        => $turnoId,
            'turno_nombre'    => session('turno_nombre'),
        ];

        $sucursalUsaTurnos = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('ActivoInactivo', 0)
            ->exists();

        $faltaTurno = $sucursalUsaTurnos && !$turnoId;

        $importacionesRecientes = $this->g()
            ->table('impuestos_ventas_externas_importacion')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId)
            ->selectRaw('ArchivoOrigen, COUNT(*) as total_registros, MIN(FechaImportacion) as fecha_importacion')
            ->groupBy('ArchivoOrigen')
            ->orderByDesc('fecha_importacion')
            ->limit(10)
            ->get();

        return Inertia::render('Gestion/Impuestos/VentaExternaImportacion/Index', [
            'contexto'               => $contexto,
            'sucursalUsaTurnos'      => $sucursalUsaTurnos,
            'faltaTurno'             => $faltaTurno,
            'importacionesRecientes' => $importacionesRecientes,
        ]);
    }

    public function importar(Request $request)
    {
        $request->validate([
            'archivo' => 'required|file|mimes:xlsx,xls,csv|max:20480',
        ]);

        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');
        $turnoId    = (int) session('turno_id');
        $operadorId = (int) session('operador_id');

        if (!$clienteId || !$sucursalId) {
            return response()->json(['error' => 'Falta contexto de empresa/sucursal.'], 422);
        }

        $sucursalUsaTurnos = $this->g()
            ->table('todos_turno')
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('ActivoInactivo', 0)
            ->exists();

        if ($sucursalUsaTurnos && !$turnoId) {
            return response()->json([
                'error' => 'Esta sucursal requiere turno. Cierra sesión y vuelve a entrar seleccionando un turno.'
            ], 422);
        }

        $turnoValido = null;
        if ($turnoId) {
            $turnoValido = $this->g()
                ->table('todos_turno')
                ->where('IdTurno', $turnoId)
                ->where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->where('ActivoInactivo', 0)
                ->first();
        }

        $archivo = $request->file('archivo');
        $nombreArchivo = $archivo->getClientOriginalName();

        try {
            $spreadsheet = IOFactory::load($archivo->getRealPath());
            $worksheet = $spreadsheet->getActiveSheet();
            $filas = $worksheet->toArray(null, true, true, false);

            if (count($filas) < 2) {
                return response()->json(['error' => 'El archivo no tiene datos.'], 422);
            }

            $cabecera = array_map(fn($v) => trim((string) $v), $filas[0]);

            $mapa = [];
            foreach ($cabecera as $idx => $nombre) {
                $clave = strtolower(preg_replace('/\s+/', '_', $nombre));
                $mapa[$clave] = $idx;
            }

            $requeridas = ['gestion', 'sucursal', 'turno', 'tipo_venta', 'nro_factura', 'fecha', 'hora_minuto', 'grupo_minuto', 'codigo_producto', 'nombre_producto', 'cantidad', 'precio_neto'];
            foreach ($requeridas as $req) {
                if (!isset($mapa[$req])) {
                    return response()->json(['error' => "Falta la columna '{$req}' en el archivo."], 422);
                }
            }

            // 🔥 Cargar claves existentes en BD para evitar duplicados
            $existentes = $this->g()
                ->table('impuestos_ventas_externas_importacion')
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->select('NroFactura', 'Fecha', 'HoraMinuto', 'CodigoProducto', 'GrupoMinuto')
                ->get()
                ->map(fn($r) => $this->claveUnica($r->NroFactura, $r->Fecha, $r->HoraMinuto, $r->CodigoProducto, $r->GrupoMinuto))
                ->flip()
                ->all();

            // 🔥 Cargar catálogo de productos de VENTA (ProductoVenta) para mapear códigos
            $productosPorCodigo = $this->g()
                ->table('inventario_relacion_ventainventario')
                ->where('IdCliente', $clienteId)
                ->where('ActivoInactivo', 0)
                ->get(['IdDetalleProducto', 'Codigo', 'Detalle'])
                ->mapWithKeys(fn($p) => [
                    strtoupper(trim((string) $p->Codigo)) => [
                        'id'     => (int) $p->IdDetalleProducto,
                        'nombre' => $p->Detalle,
                    ]
                ])
                ->all();

            $registros = [];
            $ahora = now();
            $totalFilas = count($filas);
            $insertados = 0;
            $omitidos = 0;
            $duplicados = 0;
            $encontrados = 0;
            $noEncontrados = 0;

            DB::beginTransaction();

            for ($i = 1; $i < $totalFilas; $i++) {
                $fila = $filas[$i];

                $vacia = true;
                foreach ($fila as $celda) {
                    if ($celda !== null && trim((string) $celda) !== '') {
                        $vacia = false;
                        break;
                    }
                }
                if ($vacia) { $omitidos++; continue; }

                $gestion       = $this->valInt($fila[$mapa['gestion']] ?? null);
                $sucursalTxt   = $this->valStr($fila[$mapa['sucursal']] ?? null);
                $turnoNum      = $this->valInt($fila[$mapa['turno']] ?? null);
                $tipoVenta     = $this->valStr($fila[$mapa['tipo_venta']] ?? null);
                $nroFactura    = $this->valInt($fila[$mapa['nro_factura']] ?? null);
                $fecha         = $this->valFecha($fila[$mapa['fecha']] ?? null);
                $horaMinuto    = $this->valStr($fila[$mapa['hora_minuto']] ?? null);
                $grupoMinuto   = $this->valInt($fila[$mapa['grupo_minuto']] ?? null);
                $codigoProd    = $this->valStr($fila[$mapa['codigo_producto']] ?? null);
                $nombreProd    = $this->valStr($fila[$mapa['nombre_producto']] ?? null);
                $cantidad      = $this->valDecimal($fila[$mapa['cantidad']] ?? 0);
                $precioNeto    = $this->valDecimal($fila[$mapa['precio_neto']] ?? 0);
                $cantPeso      = isset($mapa['cantidad_peso_presentacion'])
                    ? $this->valDecimal($fila[$mapa['cantidad_peso_presentacion']] ?? 0)
                    : 0;

                // Verificar duplicado
                $clave = $this->claveUnica($nroFactura, $fecha, $horaMinuto, $codigoProd, $grupoMinuto);
                if (isset($existentes[$clave])) {
                    $duplicados++;
                    continue;
                }
                $existentes[$clave] = true;

                // 🔥 Validar producto contra catálogo
                $codigoNorm = strtoupper(trim((string) ($codigoProd ?? '')));
                $mapeo = $productosPorCodigo[$codigoNorm] ?? null;

                $idProductoMapeado  = $mapeo['id'] ?? null;
                $productoEncontrado = $mapeo ? 1 : 0;
                $descripcionMapeada = $mapeo['nombre'] ?? null;

                if ($productoEncontrado) $encontrados++; else $noEncontrados++;

                $registros[] = [
                    'IdCliente'                => $clienteId,
                    'IdClienteSucursal'        => $sucursalId,
                    'IdTurno'                  => $turnoId ?: null,
                    'TurnoNombre'              => $turnoValido->Nombre ?? $tipoVenta,
                    'Gestion'                  => $gestion,
                    'Sucursal'                 => $sucursalTxt,
                    'Turno'                    => $turnoNum,
                    'TipoVenta'                => $tipoVenta,
                    'NroFactura'               => $nroFactura,
                    'Fecha'                    => $fecha,
                    'HoraMinuto'               => $horaMinuto,
                    'GrupoMinuto'              => $grupoMinuto,
                    'CodigoProducto'           => $codigoProd,
                    'IdProductoMapeado'        => $idProductoMapeado,
                    'ProductoEncontrado'       => $productoEncontrado,
                    'DescripcionMapeada'       => $descripcionMapeada,
                    'NombreProducto'           => $nombreProd,
                    'Cantidad'                 => $cantidad,
                    'PrecioNeto'               => $precioNeto,
                    'CantidadPesoPresentacion' => $cantPeso,
                    'ArchivoOrigen'            => $nombreArchivo,
                    'IdOperadorImporta'        => $operadorId,
                    'FechaImportacion'         => $ahora,
                ];
                $insertados++;
            }

            foreach (array_chunk($registros, 500) as $chunk) {
                VentaExternaImportacion::insert($chunk);
            }

            DB::commit();

            return response()->json([
                'success'        => true,
                'mensaje'        => "Importación completada: {$insertados} nuevos, {$duplicados} duplicados omitidos.",
                'insertados'     => $insertados,
                'omitidos'       => $omitidos,
                'duplicados'     => $duplicados,
                'encontrados'    => $encontrados,
                'no_encontrados' => $noEncontrados,
                'turno'          => $turnoValido->Nombre ?? null,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error importando Excel externo: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error'   => 'Error al procesar el archivo: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Clave única para detectar duplicados
     */
    private function claveUnica($nroFactura, $fecha, $horaMinuto, $codigoProducto, $grupoMinuto): string
    {
        return implode('|', [
            $nroFactura ?? '',
            $fecha ?? '',
            $horaMinuto ?? '',
            $codigoProducto ?? '',
            $grupoMinuto ?? '',
        ]);
    }

    private function valInt($v): ?int
    {
        if ($v === null || $v === '') return null;
        $v = preg_replace('/[^\d\-]/', '', (string) $v);
        return $v === '' ? null : (int) $v;
    }

    private function valDecimal($v): float
    {
        if ($v === null || $v === '') return 0.0;
        if (is_string($v)) {
            $v = str_replace(',', '.', $v);
            $v = preg_replace('/[^\d\.\-]/', '', $v);
        }
        return (float) $v;
    }

    private function valStr($v): ?string
    {
        if ($v === null) return null;
        $s = trim((string) $v);
        return $s === '' ? null : $s;
    }

    private function valFecha($v): ?string
    {
        if ($v === null || $v === '') return null;

        if (is_numeric($v)) {
            try {
                $fecha = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $v);
                return $fecha->format('Y-m-d');
            } catch (\Exception $e) {
                return null;
            }
        }

        $v = trim((string) $v);
        if ($v === '') return null;

        $ts = strtotime($v);
        return $ts ? date('Y-m-d', $ts) : null;
    }
    /**
     * Descargar Excel de revisión: códigos encontrados vs no encontrados
     */
    public function descargarRevision()
    {
        set_time_limit(0);

        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');

        $productos = $this->g()
            ->table('impuestos_ventas_externas_importacion')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId)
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

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();

        $worksheet->setCellValue('A1', 'Revisión de códigos importados vs catálogo');
        $worksheet->mergeCells('A1:G1');
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $worksheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $headers = ['Código (Excel)', 'Nombre (Excel)', '¿Encontrado?', 'ID Catálogo', 'Nombre Catálogo', 'Registros', 'Cantidad', 'Monto'];
        foreach ($headers as $idx => $h) {
            $col = chr(65 + $idx);
            $worksheet->setCellValue("{$col}3", $h);
        }
        $worksheet->getStyle('A3:H3')->getFont()->setBold(true);
        $worksheet->getStyle('A3:H3')->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

        $fila = 4;
        foreach ($productos as $p) {
            $worksheet->setCellValue("A{$fila}", $p->codigo);
            $worksheet->setCellValue("B{$fila}", $p->nombre_excel);
            $worksheet->setCellValue("C{$fila}", $p->ProductoEncontrado ? 'SÍ' : 'NO');
            $worksheet->setCellValue("D{$fila}", $p->IdProductoMapeado);
            $worksheet->setCellValue("E{$fila}", $p->nombre_catalogo);
            $worksheet->setCellValue("F{$fila}", $p->total_registros);
            $worksheet->setCellValue("G{$fila}", $p->total_cantidad);
            $worksheet->setCellValue("H{$fila}", $p->total_monto);
            $worksheet->getStyle("A{$fila}:H{$fila}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            $fila++;
        }

        // Resaltar los "NO" en rojo
        for ($i = 4; $i < $fila; $i++) {
            $val = $worksheet->getCell("C{$i}")->getValue();
            if ($val === 'NO') {
                $worksheet->getStyle("C{$i}")->getFont()->getColor()->setRGB('CC0000');
                $worksheet->getStyle("C{$i}")->getFont()->setBold(true);
            }
        }

        $worksheet->getColumnDimension('A')->setWidth(15);
        $worksheet->getColumnDimension('B')->setWidth(35);
        $worksheet->getColumnDimension('C')->setWidth(12);
        $worksheet->getColumnDimension('D')->setWidth(12);
        $worksheet->getColumnDimension('E')->setWidth(35);
        $worksheet->getColumnDimension('F')->setWidth(10);
        $worksheet->getColumnDimension('G')->setWidth(12);
        $worksheet->getColumnDimension('H')->setWidth(14);

        $nombreArchivo = 'RevisionCodigosImportados_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }
}