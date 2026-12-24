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

        // 1. Productos únicos importados (agrupados)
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

        // 2. Componentes desglosados agrupados por (IdProductoMapeado + IdProductoDetalle)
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

        // 3. Construir Excel
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();

        // Título
        $worksheet->setCellValue('A1', 'Revisión de códigos importados vs catálogo');
        $worksheet->mergeCells('A1:I1');
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $worksheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // Cabeceras
        $headers = [
            'Código (Excel)',
            'Nombre (Excel)',
            '¿Encontrado?',
            'ID Catálogo',
            'Nombre Catálogo',
            'Registros',
            'Cantidad',
            'Monto',
            '¿Tiene composición?'
        ];
        foreach ($headers as $idx => $h) {
            $col = chr(65 + $idx);
            $worksheet->setCellValue("{$col}3", $h);
        }
        $worksheet->getStyle('A3:I3')->getFont()->setBold(true);
        $worksheet->getStyle('A3:I3')->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
        $worksheet->getStyle('A3:I3')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E6F7FE');

        $fila = 4;
        $totalGeneralUnidades = 0;
        $totalGeneralMonto = 0;
        $totalGeneralComponentes = 0;

        foreach ($productos as $p) {
            $tieneComp = isset($componentesPorProducto[$p->IdProductoMapeado]) && $componentesPorProducto[$p->IdProductoMapeado]->isNotEmpty();

            // Fila del producto
            $worksheet->setCellValue("A{$fila}", $p->codigo);
            $worksheet->setCellValue("B{$fila}", $p->nombre_excel);
            $worksheet->setCellValue("C{$fila}", $p->ProductoEncontrado ? 'SÍ' : 'NO');
            $worksheet->setCellValue("D{$fila}", $p->IdProductoMapeado);
            $worksheet->setCellValue("E{$fila}", $p->nombre_catalogo);
            $worksheet->setCellValue("F{$fila}", $p->total_registros);
            $worksheet->setCellValue("G{$fila}", $p->total_cantidad);
            $worksheet->setCellValue("H{$fila}", $p->total_monto);
            $worksheet->setCellValue("I{$fila}", $tieneComp ? 'SÍ' : 'NO');

            $worksheet->getStyle("A{$fila}:I{$fila}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            $worksheet->getStyle("A{$fila}:I{$fila}")->getFont()->setBold(true);

            // Resaltar los NO en rojo
            if (!$p->ProductoEncontrado) {
                $worksheet->getStyle("C{$fila}")->getFont()->getColor()->setRGB('CC0000');
            }

            $totalGeneralUnidades += (float) $p->total_cantidad;
            $totalGeneralMonto += (float) $p->total_monto;

            $fila++;

            // 🔥 Si tiene componentes, listar debajo (indentados)
            if ($tieneComp) {
                $componentes = $componentesPorProducto[$p->IdProductoMapeado];

                foreach ($componentes as $comp) {
                    $worksheet->setCellValue("A{$fila}", '');  // código vacío
                    $worksheet->setCellValue("B{$fila}", '   ↳ ' . ($comp->DescripcionProductoDetalle ?? 'Producto #' . $comp->IdProductoDetalle));
                    $worksheet->setCellValue("C{$fila}", '');
                    $worksheet->setCellValue("D{$fila}", $comp->IdProductoDetalle);
                    $worksheet->setCellValue("E{$fila}", 'Componente');
                    $worksheet->setCellValue("F{$fila}", $comp->total_ventas);
                    $worksheet->setCellValue("G{$fila}", $comp->total_unidades);
                    $worksheet->setCellValue("H{$fila}", '');
                    $worksheet->setCellValue("I{$fila}", 'Porción: ' . $comp->porcion);

                    $worksheet->getStyle("A{$fila}:I{$fila}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
                    $worksheet->getStyle("B{$fila}")->getFont()->getColor()->setRGB('555555');
                    $worksheet->getStyle("B{$fila}")->getFont()->setItalic(true);
                    $worksheet->getStyle("D{$fila}:I{$fila}")->getFont()->getColor()->setRGB('555555');
                    $worksheet->getStyle("D{$fila}:I{$fila}")->getFont()->setItalic(true);

                    $totalGeneralComponentes += (float) $comp->total_unidades;
                    $fila++;
                }
            }
        }

        // Fila de totales
        $fila++;
        $worksheet->setCellValue("B{$fila}", 'TOTALES GENERALES');
        $worksheet->getStyle("B{$fila}:I{$fila}")->getFont()->setBold(true);
        $worksheet->setCellValue("G{$fila}", $totalGeneralUnidades);
        $worksheet->setCellValue("H{$fila}", $totalGeneralMonto);
        $worksheet->getStyle("A{$fila}:I{$fila}")->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM);
        $fila++;

        $worksheet->setCellValue("B{$fila}", 'Total unidades desglosadas (componentes):');
        $worksheet->setCellValue("G{$fila}", $totalGeneralComponentes);
        $worksheet->getStyle("B{$fila}")->getFont()->setItalic(true);
        $worksheet->getStyle("G{$fila}")->getFont()->setBold(true);

        // Anchos de columna
        $worksheet->getColumnDimension('A')->setWidth(15);
        $worksheet->getColumnDimension('B')->setWidth(45);
        $worksheet->getColumnDimension('C')->setWidth(12);
        $worksheet->getColumnDimension('D')->setWidth(12);
        $worksheet->getColumnDimension('E')->setWidth(30);
        $worksheet->getColumnDimension('F')->setWidth(10);
        $worksheet->getColumnDimension('G')->setWidth(12);
        $worksheet->getColumnDimension('H')->setWidth(14);
        $worksheet->getColumnDimension('I')->setWidth(18);

        // Formato de números
        $worksheet->getStyle("G4:H{$fila}")->getNumberFormat()->setFormatCode('#,##0.00');

        // Descargar
        $nombreArchivo = 'RevisionCodigosImportados_' . date('Ymd_His') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }
}