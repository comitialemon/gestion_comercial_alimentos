<?php

namespace App\Http\Controllers\Gestion\Impuestos;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Impuestos\VentaExternaImportacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use App\Models\Gestion\Impuestos\VentaExternaImportacionDetalle;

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

            // 🔥 PRECARGA 1: claves existentes para duplicados
            $existentes = $this->g()
                ->table('impuestos_ventas_externas_importacion')
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->select('NroFactura', 'Fecha', 'HoraMinuto', 'CodigoProducto', 'GrupoMinuto')
                ->get()
                ->map(fn($r) => $this->claveUnica($r->NroFactura, $r->Fecha, $r->HoraMinuto, $r->CodigoProducto, $r->GrupoMinuto))
                ->flip()
                ->all();

            // 🔥 PRECARGA 2: catálogo de productos de venta (código → id + nombre)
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

            // 🔥 PRECARGA 3: composiciones de TODOS los productos
            $composiciones = [];
            $composicionesRaw = $this->g()
                ->table('inventario_relacion_ventainventario_detalle as d')
                ->leftJoin('inventario_productodetalle as pd', 'pd.IdProducto', '=', 'd.IdProducto')
                ->where('pd.IdCliente', $clienteId)
                ->get(['d.IdDetalleProducto', 'd.IdProducto', 'd.Porcion', 'pd.Descripcion']);

            foreach ($composicionesRaw as $c) {
                $composiciones[(int) $c->IdDetalleProducto][] = [
                    'id_producto' => (int) $c->IdProducto,
                    'porcion'     => (float) $c->Porcion,
                    'nombre'      => $c->Descripcion,
                ];
            }
            unset($composicionesRaw);

            // 🔥 PRECARGA 4: nombres de todos los productos detalle
            $nombresDetalle = $this->g()
                ->table('inventario_productodetalle')
                ->where('IdCliente', $clienteId)
                ->pluck('Descripcion', 'IdProducto')
                ->all();

            // 🔥 PRECARGA 5: selección de productos detalle para filtrar
            $productosDetalleSeleccionados = $this->g()
                ->table('impuestos_ventas_externas_productos')
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->where('ActivoInactivo', 0)
                ->pluck('IdProductoDetalle')
                ->map(fn($id) => (int) $id)
                ->all();

            // 🔥 PRECARGA 6: productos venta que contienen al menos un detalle seleccionado
            $productosVentaRelacionados = [];
            if (!empty($productosDetalleSeleccionados)) {
                $productosVentaRelacionados = $this->g()
                    ->table('inventario_relacion_ventainventario_detalle')
                    ->whereIn('IdProducto', $productosDetalleSeleccionados)
                    ->pluck('IdDetalleProducto')
                    ->map(fn($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }

            $registros = [];
            $ahora = now();
            $totalFilas = count($filas);
            $insertados = 0;
            $omitidos = 0;
            $duplicados = 0;
            $encontrados = 0;
            $noEncontrados = 0;
            $desglosados = 0;
            $descartadosPorFiltro = 0;

            $desglosesPendientes = [];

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

                // Validar producto contra catálogo
                $codigoNorm = strtoupper(trim((string) ($codigoProd ?? '')));
                $mapeo = $productosPorCodigo[$codigoNorm] ?? null;

                $idProductoMapeado  = $mapeo['id'] ?? null;
                $productoEncontrado = $mapeo ? 1 : 0;
                $descripcionMapeada = $mapeo['nombre'] ?? null;

                if ($productoEncontrado) $encontrados++; else $noEncontrados++;

                // 🔥 FILTRO AUTOMÁTICO: si hay selección configurada, descartar los que no aportan
                if (!empty($productosDetalleSeleccionados)) {
                    $aportaAlFiltro = $idProductoMapeado && in_array($idProductoMapeado, $productosVentaRelacionados, true);
                    if (!$aportaAlFiltro) {
                        $descartadosPorFiltro++;
                        continue;
                    }
                }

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

                // Guardar desglose
                if ($idProductoMapeado && isset($composiciones[$idProductoMapeado])) {
                    $desglosesPendientes[] = [
                        'idx'        => count($registros) - 1,
                        'id_venta'   => $idProductoMapeado,
                        'cantidad'   => $cantidad,
                        'composicion'=> $composiciones[$idProductoMapeado],
                    ];
                }

                $insertados++;
            }

            // Insertar ventas en chunks y obtener IDs
            $idsInsertados = [];
            $offset = 0;

            if (!empty($registros)) {
                foreach (array_chunk($registros, 500) as $chunk) {
                    VentaExternaImportacion::insert($chunk);

                    $claves = array_map(fn($r) => [
                        'NroFactura'     => $r['NroFactura'],
                        'Fecha'          => $r['Fecha'],
                        'HoraMinuto'     => $r['HoraMinuto'],
                        'CodigoProducto' => $r['CodigoProducto'],
                        'GrupoMinuto'    => $r['GrupoMinuto'],
                    ], $chunk);

                    $clavesTexto = array_map(fn($c) =>
                        ($c['NroFactura'] ?? '') . '|' . ($c['Fecha'] ?? '') . '|' .
                        ($c['HoraMinuto'] ?? '') . '|' . ($c['CodigoProducto'] ?? '') . '|' .
                        ($c['GrupoMinuto'] ?? '')
                    , $claves);

                    $insertadosChunk = $this->g()
                        ->table('impuestos_ventas_externas_importacion')
                        ->where('IdCliente', $clienteId)
                        ->where('IdClienteSucursal', $sucursalId)
                        ->where('ArchivoOrigen', $nombreArchivo)
                        ->selectRaw("IdImportacion, CONCAT_WS('|', NroFactura, Fecha, HoraMinuto, CodigoProducto, GrupoMinuto) as clave")
                        ->get()
                        ->keyBy('clave');

                    foreach ($clavesTexto as $idx => $clave) {
                        if (isset($insertadosChunk[$clave])) {
                            $idsInsertados[$offset + $idx] = $insertadosChunk[$clave]->IdImportacion;
                        }
                    }

                    $offset += count($chunk);
                }
            }

            // Insertar detalles de composición
            if (!empty($desglosesPendientes)) {
                $detallesInsertar = [];

                foreach ($desglosesPendientes as $d) {
                    $idImportacion = $idsInsertados[$d['idx']] ?? null;
                    if (!$idImportacion) continue;

                    foreach ($d['composicion'] as $comp) {
                        // 🔥 Si hay selección, solo insertar componentes seleccionados
                        if (!empty($productosDetalleSeleccionados) && !in_array($comp['id_producto'], $productosDetalleSeleccionados, true)) {
                            continue;
                        }

                        $cantidadTotal = $comp['porcion'] * $d['cantidad'];
                        if ($cantidadTotal <= 0) continue;

                        $detallesInsertar[] = [
                            'IdImportacion'                => $idImportacion,
                            'IdProductoDetalle'            => $comp['id_producto'],
                            'Porcion'                      => $comp['porcion'],
                            'CantidadTotal'                => $cantidadTotal,
                            'DescripcionProductoDetalle'   => $comp['nombre'] ?? ($nombresDetalle[$comp['id_producto']] ?? null),
                        ];
                        $desglosados++;
                    }
                }

                foreach (array_chunk($detallesInsertar, 500) as $chunk) {
                    VentaExternaImportacionDetalle::insert($chunk);
                }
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
                'desglosados'    => $desglosados,
                'filtrados'      => $descartadosPorFiltro,  // 🔥 NUEVO: cuántos se descartaron por filtro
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
     * + componentes desglosados de cada producto
     */
    public function descargarRevision()
    {
        set_time_limit(0);

        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');

        // ====================================================
        // 1. DATOS PARA TABLA 1: productos + componentes
        // ====================================================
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

        $componentesPorProducto = $this->g()
            ->table('impuestos_ventas_externas_importacion_detalle as d')
            ->join('impuestos_ventas_externas_importacion as i', 'i.IdImportacion', '=', 'd.IdImportacion')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->whereNotNull('i.IdProductoMapeado')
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

        // ====================================================
        // 2. DATOS PARA TABLA 2: resumen por componente
        // ====================================================
        $resumenComponentes = $this->g()
            ->table('impuestos_ventas_externas_importacion_detalle as d')
            ->join('impuestos_ventas_externas_importacion as i', 'i.IdImportacion', '=', 'd.IdImportacion')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->groupBy('d.IdProductoDetalle', 'd.DescripcionProductoDetalle')
            ->selectRaw('
                d.IdProductoDetalle as id_producto,
                d.DescripcionProductoDetalle as nombre,
                SUM(d.CantidadTotal) as total_unidades,
                COUNT(DISTINCT d.IdImportacion) as total_registros,
                COUNT(DISTINCT i.IdProductoMapeado) as total_productos_padre
            ')
            ->orderBy('d.DescripcionProductoDetalle')
            ->get();

        // ====================================================
        // 3. CONSTRUIR EXCEL
        // ====================================================
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();

        // Título
        $worksheet->setCellValue('A1', 'Revisión de códigos importados vs catálogo');
        $worksheet->mergeCells('A1:E1');
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $worksheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // ====================================================
        // TABLA 1: Productos + Componentes (columnas reducidas)
        // ====================================================
        // A: Código | B: Nombre | C: Nombre Catálogo | D: Unidades Vendidas | E: Monto | F: ¿Tiene comp? -> lo quitamos
        // Nueva estructura: A: Código | B: Nombre (Excel) | C: Nombre Catálogo | D: Unidades Vendidas | E: Monto | F: Porción (solo componente)
        $headers = [
            'Código',
            'Nombre',
            'Nombre Catálogo',
            'Unidades Vendidas',
            'Monto',
            'Porción / Info'
        ];
        foreach ($headers as $idx => $h) {
            $col = chr(65 + $idx);
            $worksheet->setCellValue("{$col}3", $h);
        }
        $worksheet->getStyle('A3:F3')->getFont()->setBold(true);
        $worksheet->getStyle('A3:F3')->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
        $worksheet->getStyle('A3:F3')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');
        $worksheet->getStyle('A3:F3')->getAlignment()->setWrapText(true);
        $worksheet->getRowDimension(3)->setRowHeight(30);

        $fila = 4;
        $totalGeneralUnidades = 0;
        $totalGeneralMonto = 0;
        $totalGeneralComponentes = 0;

        foreach ($productos as $p) {
            $tieneComp = isset($componentesPorProducto[$p->IdProductoMapeado]) && $componentesPorProducto[$p->IdProductoMapeado]->isNotEmpty();

            $worksheet->setCellValue("A{$fila}", $p->codigo);
            $worksheet->setCellValue("B{$fila}", $p->nombre_excel);
            $worksheet->setCellValue("C{$fila}", $p->nombre_catalogo);
            $worksheet->setCellValue("D{$fila}", $p->total_cantidad);
            $worksheet->setCellValue("E{$fila}", $p->total_monto);
            $worksheet->setCellValue("F{$fila}", $tieneComp ? 'SÍ' : 'NO');

            $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            $worksheet->getStyle("A{$fila}:F{$fila}")->getFont()->setBold(true);

            // 🔥 Ajuste multilínea en Nombre Catálogo
            $worksheet->getStyle("C{$fila}")->getAlignment()->setWrapText(true);
            $worksheet->getStyle("B{$fila}")->getAlignment()->setWrapText(true);

            if (!$p->ProductoEncontrado) {
                $worksheet->getStyle("C{$fila}")->getFont()->getColor()->setRGB('CC0000');
            }

            $totalGeneralUnidades += (float) $p->total_cantidad;
            $totalGeneralMonto += (float) $p->total_monto;

            $fila++;

            if ($tieneComp) {
                $componentes = $componentesPorProducto[$p->IdProductoMapeado];

                foreach ($componentes as $comp) {
                    $worksheet->setCellValue("A{$fila}", '');
                    $worksheet->setCellValue("B{$fila}", '   ↳ ' . ($comp->DescripcionProductoDetalle ?? 'Producto #' . $comp->IdProductoDetalle));
                    $worksheet->setCellValue("C{$fila}", 'Componente');
                    $worksheet->setCellValue("D{$fila}", $comp->total_unidades);
                    $worksheet->setCellValue("E{$fila}", '');
                    $worksheet->setCellValue("F{$fila}", 'Porción: ' . $comp->porcion);

                    $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
                    $worksheet->getStyle("B{$fila}")->getFont()->getColor()->setRGB('555555');
                    $worksheet->getStyle("B{$fila}")->getFont()->setItalic(true);
                    $worksheet->getStyle("C{$fila}:F{$fila}")->getFont()->getColor()->setRGB('555555');
                    $worksheet->getStyle("C{$fila}:F{$fila}")->getFont()->setItalic(true);

                    // 🔥 WrapText también en componentes
                    $worksheet->getStyle("B{$fila}")->getAlignment()->setWrapText(true);

                    $totalGeneralComponentes += (float) $comp->total_unidades;
                    $fila++;
                }
            }
        }

        // Totales tabla 1
        $fila++;
        $worksheet->setCellValue("B{$fila}", 'TOTALES GENERALES');
        $worksheet->getStyle("B{$fila}:F{$fila}")->getFont()->setBold(true);
        $worksheet->setCellValue("D{$fila}", $totalGeneralUnidades);
        $worksheet->setCellValue("E{$fila}", $totalGeneralMonto);
        $worksheet->getStyle("A{$fila}:F{$fila}")->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM);
        $fila++;

        $worksheet->setCellValue("B{$fila}", 'Total unidades reales (componentes):');
        $worksheet->setCellValue("D{$fila}", $totalGeneralComponentes);
        $worksheet->getStyle("B{$fila}")->getFont()->setItalic(true);
        $worksheet->getStyle("D{$fila}")->getFont()->setBold(true);

        // ====================================================
        // TABLA 2: Resumen por componente (columnas reducidas)
        // ====================================================
        $fila += 3;

        $worksheet->setCellValue("A{$fila}", 'RESUMEN TOTAL POR COMPONENTE');
        $worksheet->mergeCells("A{$fila}:D{$fila}");
        $worksheet->getStyle("A{$fila}")->getFont()->setBold(true)->setSize(12);
        $worksheet->getStyle("A{$fila}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $fila++;

        $worksheet->setCellValue("A{$fila}", 'Suma de todas las apariciones del componente (directo + por combos)');
        $worksheet->mergeCells("A{$fila}:D{$fila}");
        $worksheet->getStyle("A{$fila}")->getFont()->setItalic(true)->setSize(9);
        $worksheet->getStyle("A{$fila}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $fila++;

        $headersResumen = [
            'ID Componente',
            'Nombre Componente',
            'Total Unidades Reales',
            'Aparece en N productos'
        ];
        foreach ($headersResumen as $idx => $h) {
            $col = chr(65 + $idx);
            $worksheet->setCellValue("{$col}{$fila}", $h);
        }
        $worksheet->getStyle("A{$fila}:D{$fila}")->getFont()->setBold(true);
        $worksheet->getStyle("A{$fila}:D{$fila}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
        $worksheet->getStyle("A{$fila}:D{$fila}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FFF3CD');
        $worksheet->getStyle("A{$fila}:D{$fila}")->getAlignment()->setWrapText(true);
        $worksheet->getRowDimension($fila)->setRowHeight(30);
        $fila++;

        $filaInicioResumen = $fila;
        $totalResumenUnidades = 0;

        foreach ($resumenComponentes as $r) {
            $worksheet->setCellValue("A{$fila}", $r->id_producto);
            $worksheet->setCellValue("B{$fila}", $r->nombre);
            $worksheet->setCellValue("C{$fila}", (float) $r->total_unidades);
            $worksheet->setCellValue("D{$fila}", $r->total_productos_padre);
            $worksheet->getStyle("A{$fila}:D{$fila}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            $totalResumenUnidades += (float) $r->total_unidades;
            $fila++;
        }

        $worksheet->setCellValue("B{$fila}", 'TOTAL');
        $worksheet->setCellValue("C{$fila}", $totalResumenUnidades);
        $worksheet->getStyle("A{$fila}:D{$fila}")->getFont()->setBold(true);
        $worksheet->getStyle("A{$fila}:D{$fila}")->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM);

        // Anchos
        $worksheet->getColumnDimension('A')->setWidth(15);
        $worksheet->getColumnDimension('B')->setWidth(45);
        $worksheet->getColumnDimension('C')->setWidth(25);
        $worksheet->getColumnDimension('D')->setWidth(18);
        $worksheet->getColumnDimension('E')->setWidth(14);
        $worksheet->getColumnDimension('F')->setWidth(18);

        // Formato de números
        $worksheet->getStyle("D4:E{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');
        $worksheet->getStyle("C{$filaInicioResumen}:C{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

        // Descargar
        $nombreArchivo = 'RevisionCodigosImportados_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }
    /**
     * Descargar recibo PDF de la importación
     * Usa el ArchivoOrigen + FechaImportacion de la última importación
     */
    public function descargarReciboPdf(Request $request)
    {
        set_time_limit(0);

        $archivoOrigen = $request->query('archivo');
        if (!$archivoOrigen) {
            abort(404, 'No se especificó archivo');
        }

        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');
        $operadorId = (int) session('operador_id');

        // Datos de la importación
        $resumen = $this->g()
            ->table('impuestos_ventas_externas_importacion')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId)
            ->where('ArchivoOrigen', $archivoOrigen)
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

        $turnoNombre = session('turno_nombre');

        $porTurno = $this->g()
            ->table('impuestos_ventas_externas_importacion as i')
            ->leftJoin('todos_turno as t', 't.IdTurno', '=', 'i.IdTurno')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->where('i.ArchivoOrigen', $archivoOrigen)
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

        // ====================================================
        // CONSTRUIR PDF (TCPDF)
        // ====================================================
        $pdf = new \TCPDF('P', 'mm', array(80, 200));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(4, 4, 4);
        $pdf->SetAutoPageBreak(true, 5);
        $pdf->AddPage();

        $x = 4;
        $y = 4;
        $w = 72;

        // Encabezado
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
        $pdf->Cell($w, 4, 'Archivo: ' . $archivoOrigen, 0, 1, 'L');
        $y += 4;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Turno: ' . ($turnoNombre ?: 'No aplica'), 0, 1, 'L');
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

        // Resumen general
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

        // Por turno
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
            'Cualquier duda contacte al administrador.', 0, 'C');
        $y = $pdf->GetY() + 3;

        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, 'Generado: ' . date('d/m/Y H:i:s'), 0, 1, 'C');

        $nombrePdf = 'ReciboImportacion_' . date('Ymd_His') . '.pdf';
        $pdf->Output($nombrePdf, 'I');
        exit();
    }
}