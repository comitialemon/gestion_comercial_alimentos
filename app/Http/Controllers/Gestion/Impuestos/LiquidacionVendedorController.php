<?php

namespace App\Http\Controllers\Gestion\Impuestos;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Impuestos\LiquidacionVendedor;
use App\Models\Gestion\Impuestos\LiquidacionVendedorDetalle;
use App\Models\Gestion\Impuestos\VentaLiquidacionConcepto;
use App\Models\Gestion\Todos\Fecha;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
class LiquidacionVendedorController extends Controller
{
    /**
     * Mostrar selector de fechas pendientes
     */
    public function index()
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        $fechasPendientes = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas')
            ->join('todos_fecha', DB::raw('DATE(impuestos_ventas.FechaVenta)'), '=', 'todos_fecha.Fecha')
            ->where('impuestos_ventas.IdCliente', $clienteId)
            ->where('impuestos_ventas.IdClienteSucursal', $sucursalId)
            ->where('impuestos_ventas.IdOperadorIngresa', $operadorId)
            ->where('impuestos_ventas.LiquidadoVendedor', 0)
            ->where('impuestos_ventas.IdEstado', 1)
            ->where('impuestos_ventas.ActivoInactivo', 1)  // ✅ CORREGIDO
            ->select('todos_fecha.IdFecha as id', DB::raw("DATE_FORMAT(todos_fecha.Fecha, '%d-%m-%Y') as fecha"))
            ->groupBy('todos_fecha.IdFecha', 'todos_fecha.Fecha')
            ->orderBy('todos_fecha.Fecha', 'desc')
            ->get();

        return Inertia::render('Gestion/Impuestos/LiquidacionVendedor/Control', [
            'fechasPendientes' => $fechasPendientes,
        ]);
    }
    
    /**
     * Obtener datos de liquidación para una fecha específica
     */
    public function getDatos($fechaId)
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');

        $fecha = Fecha::find($fechaId);
        $fechaStr = $fecha ? $fecha->Fecha : null;

        if (!$fechaStr) {
            return response()->json(['error' => 'Fecha no encontrada'], 404);
        }

        // 1. Total de ventas del día (SOLO ACTIVAS)
        $totalVentas = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas')
            ->where('IdCliente', $clienteId)
            ->where('IdClienteSucursal', $sucursalId)
            ->where('IdOperadorIngresa', $operadorId)
            ->where('LiquidadoVendedor', 0)
            ->where('IdEstado', 1)
            ->where('ActivoInactivo', 1)  // ✅ CORREGIDO
            ->whereDate('FechaVenta', $fechaStr)
            ->sum('ImporteVenta');

        $totalVentas = round($totalVentas, 2);

        // 2. Obtener TODOS los conceptos activos del cliente
        $conceptos = VentaLiquidacionConcepto::porContexto()
            ->activos()
            ->get();

        // 3. Calcular montos del sistema para cada concepto (SOLO VENTAS ACTIVAS)
        $montosSistema = [];
        foreach ($conceptos as $concepto) {
            $monto = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas as v')
                ->join('impuestos_ventas_liquidacion as l', 'v.IdVentas', '=', 'l.IdVentas')
                ->join('impuestos_ventas_liquidacion_concepto as c', 'l.IdCuenta', '=', 'c.IdCuenta')
                ->where('v.IdCliente', $clienteId)
                ->where('v.IdClienteSucursal', $sucursalId)
                ->where('v.IdOperadorIngresa', $operadorId)
                ->where('v.LiquidadoVendedor', 0)
                ->where('v.IdEstado', 1)
                ->where('v.ActivoInactivo', 1)  // ✅ CORREGIDO
                ->whereDate('v.FechaVenta', $fechaStr)
                ->where('c.Concepto', $concepto->Concepto)
                ->where('c.IdCliente', $clienteId)
                ->sum('l.Bolivianos');

            $montosSistema[$concepto->IdConceptoLiquidacion] = round($monto, 2);
        }

        // 4. Verificar si ya existe una liquidación para esta fecha
        $liquidacionExistente = LiquidacionVendedor::porContexto()
            ->porVendedor()
            ->where('IdFecha', $fechaId)
            ->where('ActivoInactivo', 0)
            ->first();

        if ($liquidacionExistente) {
            // Cargar detalles existentes
            $detalles = $liquidacionExistente->detalles()->with('concepto')->get();
            $montosConfirmacion = [];
            foreach ($detalles as $detalle) {
                $montosConfirmacion[$detalle->IdConceptoLiquidacion] = $detalle->monto_confirmacion;
            }

            return response()->json([
                'success' => true,
                'liquidacion' => $liquidacionExistente,
                'montosConfirmacion' => $montosConfirmacion,
                'fechaStr' => $fechaStr,
                'fechaId' => $fechaId,
            ]);
        }

        // 5. Crear datos para nueva liquidación
        $montosConfirmacion = [];
        foreach ($conceptos as $concepto) {
            $montosConfirmacion[$concepto->IdConceptoLiquidacion] = $montosSistema[$concepto->IdConceptoLiquidacion] ?? 0;
        }

        $sumaMontos = array_sum($montosConfirmacion);
        $diferencia = round($totalVentas - $sumaMontos, 2);

        return response()->json([
            'success' => true,
            'data' => [
                'vEntas' => $totalVentas,
                'vEntasConfirma' => $totalVentas,
                'dIfVendedor' => $diferencia,
                'dIfVendedorConfirma' => $diferencia,
            ],
            'conceptos' => $conceptos->map(function($c) use ($montosSistema, $montosConfirmacion) {
                return [
                    'id' => $c->IdConceptoLiquidacion,
                    'nombre' => $c->Concepto,
                    'monto_sistema' => $montosSistema[$c->IdConceptoLiquidacion] ?? 0,
                    'monto_confirmacion' => $montosConfirmacion[$c->IdConceptoLiquidacion] ?? 0,
                ];
            }),
            'fechaStr' => $fechaStr,
            'fechaId' => $fechaId,
        ]);
    }
    /**
     * Guardar liquidación y contabilizar
     */
    public function guardar(Request $request)
    {
        $request->validate([
            'IdFecha' => 'required|exists:todos_fecha,IdFecha',
            'vEntasConfirma' => 'required|numeric',
            'conceptos' => 'required|array',
            'conceptos.*.id' => 'required|exists:impuestos_ventas_liquidacion_concepto,IdConceptoLiquidacion',
            'conceptos.*.monto_confirmacion' => 'required|numeric|min:0',
        ]);

        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');
        $fechaId = $request->IdFecha;

        if ($request->vEntasConfirma == 0) {
            return response()->json([
                'success' => false,
                'message' => 'No tiene datos...!'
            ], 400);
        }

        // 🔥 OBTENER LA FECHA REAL
        $fecha = Fecha::find($fechaId);
        $fechaStr = $fecha ? $fecha->Fecha : null;

        DB::connection('mysql_gestion_comercial_alimentos')->beginTransaction();

        try {
            // =============================================
            // 🔥🔥🔥 ELIMINAR TODAS LAS VENTAS CON NUMEROFACTURA = 0
            //     DEL OPERADOR, CLIENTE Y SUCURSAL ACTUAL
            //     - Sin importar ActivoInactivo (0 o 1)
            //     - Para asegurar que NO queden facturas a medias
            //     - ES IMPOSIBLE QUE TENGAN INVENTARIO (nunca se pagaron)
            // =============================================
            
            // 1. OBTENER IDs DE LAS VENTAS SIN FACTURA
            $ventasSinFactura = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->where('IdOperadorIngresa', $operadorId)
                ->where('NumeroFactura', 0)
                ->pluck('IdVentas')
                ->toArray();

            if (!empty($ventasSinFactura)) {
                Log::warning('🗑️ ELIMINANDO VENTAS SIN FACTURA (NumeroFactura = 0) ANTES DE LIQUIDAR', [
                    'operador' => $operadorId,
                    'cliente' => $clienteId,
                    'sucursal' => $sucursalId,
                    'cantidad_ventas' => count($ventasSinFactura),
                    'ids_ventas' => $ventasSinFactura
                ]);

                // 2. ELIMINAR DETALLES DE LAS VENTAS
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas_detalle')
                    ->whereIn('idventas', $ventasSinFactura)
                    ->delete();

                // 3. ELIMINAR LIQUIDACIONES (por si acaso, aunque no deberían tener)
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas_liquidacion')
                    ->whereIn('IdVentas', $ventasSinFactura)
                    ->delete();

                // 4. ELIMINAR LAS VENTAS
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas')
                    ->whereIn('IdVentas', $ventasSinFactura)
                    ->delete();

                Log::info('✅ Ventas sin factura eliminadas correctamente', [
                    'cantidad' => count($ventasSinFactura)
                ]);
            }

            // =============================================
            // CONTINUAR CON LIQUIDACIÓN NORMAL
            // =============================================

            $sumaMontos = array_sum(array_column($request->conceptos, 'monto_confirmacion'));
            $diferencia = round($request->vEntasConfirma - $sumaMontos, 2);

            // Crear liquidación
            $liquidacion = LiquidacionVendedor::create([
                'IdFecha' => $fechaId,
                'IdDiario' => 0,
                'vEntas' => $request->vEntasConfirma,
                'vEntasConfirma' => $request->vEntasConfirma,
                'dIfVendedor' => $diferencia,
                'dIfVendedorConfirma' => $diferencia,
                'ActivoInactivo' => 1,
                'LiquidadoSupervisor' => 0,
                'iDcliente' => $clienteId,
                'iDsucursal' => $sucursalId,
                'iDtipoOperadorVentas' => 1,
                'iDoperadorVendedor' => $operadorId,
            ]);

            // Guardar detalles
            foreach ($request->conceptos as $concepto) {
                LiquidacionVendedorDetalle::create([
                    'iDLiquidacionVendedor' => $liquidacion->iDLiquidacionVendedor,
                    'IdConceptoLiquidacion' => $concepto['id'],
                    'monto_sistema' => $concepto['monto_sistema'] ?? 0,
                    'monto_confirmacion' => $concepto['monto_confirmacion'],
                ]);
            }

            // =============================================
            // CREAR DIARIO Y ASIENTOS
            // =============================================
            
            // Parámetros de cuentas
            $parametrosCuentas = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_parametros_cuentas')
                ->where('IdCliente', $clienteId)
                ->first();

            if (!$parametrosCuentas) {
                throw new \Exception('No se encontraron parámetros de cuentas contables');
            }

            // UFV actual
            $ufvActual = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_factorcambio')
                ->where('IdFecha', $fechaId)
                ->where('IdMoneda', 3)
                ->value('FactorCambio') ?? 1;

            // Identificador del operador (por defecto)
            $identificadorOperador = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador')
                ->where('IdOperador', $operadorId)
                ->value('IdIdentificador');

            // Número de diario
            $maxNumeroDiario = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario')
                ->where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->max('NumeroDiario');
            
            $numeroDiario = ($maxNumeroDiario ?? 0) + 1;

            // Insertar diario
            $diarioId = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario')
                ->insertGetId([
                    'IdFecha' => $fechaId,
                    'IdTipoDiario' => 1,
                    'NumeroDiario' => $numeroDiario,
                    'IdCliente' => $clienteId,
                    'IdSucursal' => $sucursalId,
                    'Contabilizado' => 1,
                    'IdOperadorIngreso' => $operadorId,
                    'FechaIngreso' => now(),
                    'IdoperadorEdita' => $operadorId,
                    'FechaEdita' => now(),
                ]);

            // =============================================
            // 🔥 OBTENER LOS IDENTIFICADORES REALES DE CADA CONCEPTO DESDE LAS VENTAS
            // =============================================
            $liquidacionesVenta = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_liquidacion as l')
                ->join('impuestos_ventas as v', 'l.IdVentas', '=', 'v.IdVentas')
                ->join('impuestos_ventas_liquidacion_concepto as c', 'l.IdCuenta', '=', 'c.IdCuenta')
                ->where('v.IdCliente', $clienteId)
                ->where('v.IdClienteSucursal', $sucursalId)
                ->where('v.IdOperadorIngresa', $operadorId)
                ->where('v.LiquidadoVendedor', 0)
                ->where('v.IdEstado', 1)
                ->where('v.ActivoInactivo', 1)
                ->where('v.NumeroFactura', '>', 0)  // 👈 SOLO CON FACTURA
                ->whereDate('v.FechaVenta', $fechaStr)
                ->select('c.IdConceptoLiquidacion', 'c.requiere_identificador', 'c.usa_identificador_factura', 'l.IdIdentificador')
                ->get();

            // Crear un mapa: [conceptoId] => identificadorId
            $identificadoresRealesPorConcepto = [];
            foreach ($liquidacionesVenta as $liq) {
                $identificadoresRealesPorConcepto[$liq->IdConceptoLiquidacion] = $liq->IdIdentificador;
                
                \Log::info("Concepto ID: {$liq->IdConceptoLiquidacion} - requiere: {$liq->requiere_identificador} - usa_factura: {$liq->usa_identificador_factura} - Identificador: {$liq->IdIdentificador}");
            }

            // =============================================
            // ASIENTOS CONTABLES - VENTAS E IMPUESTOS
            // =============================================
            
            $totalVentaFacturada = round($request->vEntasConfirma, 2);
            $totalVentaFacturadaUFV = round($totalVentaFacturada / $ufvActual, 2);
            
            // Ventas Facturadas (HABER)
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario_propiamente')
                ->insert([
                    'IdDiario' => $diarioId,
                    'IdCuenta' => $parametrosCuentas->VentasFacturadas,
                    'Glosa' => 'Liquidacion Ventas',
                    'D_H' => 'H',
                    'MontoBolivianos' => $totalVentaFacturada,
                    'TipoCambio' => $ufvActual,
                    'MontoOtraMoneda' => $totalVentaFacturadaUFV,
                    'IdIdentificador' => $identificadorOperador,
                    'IdActividad' => 1,
                    'Deducible' => 'D',
                ]);

            // Control Debito Fiscal (DEBE)
            $ivaDF = round($totalVentaFacturada * 0.13, 2);
            $ivaDF_UFV = round($ivaDF / $ufvActual, 2);
            
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario_propiamente')
                ->insert([
                    'IdDiario' => $diarioId,
                    'IdCuenta' => $parametrosCuentas->ControlDFIVA,
                    'Glosa' => 'Liquidacion Ventas',
                    'D_H' => 'D',
                    'MontoBolivianos' => $ivaDF,
                    'TipoCambio' => $ufvActual,
                    'MontoOtraMoneda' => $ivaDF_UFV,
                    'IdIdentificador' => $identificadorOperador,
                    'IdActividad' => 1,
                    'Deducible' => 'D',
                ]);

            // Debito Fiscal IVA (HABER)
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario_propiamente')
                ->insert([
                    'IdDiario' => $diarioId,
                    'IdCuenta' => $parametrosCuentas->DebitoFiscalIVA,
                    'Glosa' => 'Liquidacion Ventas',
                    'D_H' => 'H',
                    'MontoBolivianos' => $ivaDF,
                    'TipoCambio' => 1,
                    'MontoOtraMoneda' => $ivaDF,
                    'IdIdentificador' => $identificadorOperador,
                    'IdActividad' => 1,
                    'Deducible' => 'D',
                ]);

            // IT Pagados (DEBE)
            $itPagados = round($totalVentaFacturada * 0.03, 2);
            $itPagados_UFV = round($itPagados / $ufvActual, 2);
            
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario_propiamente')
                ->insert([
                    'IdDiario' => $diarioId,
                    'IdCuenta' => $parametrosCuentas->ITPagados,
                    'Glosa' => 'Liquidacion Ventas',
                    'D_H' => 'D',
                    'MontoBolivianos' => $itPagados,
                    'TipoCambio' => $ufvActual,
                    'MontoOtraMoneda' => $itPagados_UFV,
                    'IdIdentificador' => $identificadorOperador,
                    'IdActividad' => 1,
                    'Deducible' => 'D',
                ]);

            // IT x Pagar (HABER)
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario_propiamente')
                ->insert([
                    'IdDiario' => $diarioId,
                    'IdCuenta' => $parametrosCuentas->ITxPagar,
                    'Glosa' => 'Liquidacion Ventas',
                    'D_H' => 'H',
                    'MontoBolivianos' => $itPagados,
                    'TipoCambio' => 1,
                    'MontoOtraMoneda' => $itPagados,
                    'IdIdentificador' => $identificadorOperador,
                    'IdActividad' => 1,
                    'Deducible' => 'D',
                ]);

            // =============================================
            // COSTO DE VENTA (SOLO VENTAS CON FACTURA)
            // =============================================
            
            $ventasLiquidadas = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->where('IdOperadorIngresa', $operadorId)
                ->where('LiquidadoVendedor', 0)
                ->where('IdEstado', 1)
                ->where('ActivoInactivo', 1)
                ->where('NumeroFactura', '>', 0)  // 👈 SOLO CON FACTURA
                ->whereDate('FechaVenta', $fechaStr)
                ->pluck('IdVentas')
                ->toArray();

            $totalCostoVentas = 0;
            
            foreach ($ventasLiquidadas as $idVenta) {
                $costoVenta = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_propiamente')
                    ->where('IdTipoDeOperacion', 2)
                    ->where('IdDocumento', $idVenta)
                    ->sum('Bolivianos') ?? 0;
                
                $totalCostoVentas += $costoVenta;
            }
            
            $totalCostoVentasUFV = round($totalCostoVentas / $ufvActual, 2);
            
            // Costo de Venta (DEBE)
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario_propiamente')
                ->insert([
                    'IdDiario' => $diarioId,
                    'IdCuenta' => 2618,
                    'Glosa' => 'Liquidacion Ventas - Costo',
                    'D_H' => 'D',
                    'MontoBolivianos' => $totalCostoVentas,
                    'TipoCambio' => $ufvActual,
                    'MontoOtraMoneda' => $totalCostoVentasUFV,
                    'IdIdentificador' => $identificadorOperador,
                    'IdActividad' => 1,
                    'Deducible' => 'D',
                ]);

            // Inventarios (HABER)
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario_propiamente')
                ->insert([
                    'IdDiario' => $diarioId,
                    'IdCuenta' => 2694,
                    'Glosa' => 'Liquidacion Ventas - Costo',
                    'D_H' => 'H',
                    'MontoBolivianos' => $totalCostoVentas,
                    'TipoCambio' => 1,
                    'MontoOtraMoneda' => $totalCostoVentas,
                    'IdIdentificador' => $identificadorOperador,
                    'IdActividad' => 1,
                    'Deducible' => 'D',
                ]);

            // =============================================
            // 🔥 MÉTODOS DE PAGO - CON IDENTIFICADOR SEGÚN EL TIPO DE CONCEPTO
            // =============================================
            foreach ($request->conceptos as $conceptoData) {
                $monto = $conceptoData['monto_confirmacion'];
                if ($monto <= 0) continue;
                
                $cuentaConcepto = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('impuestos_ventas_liquidacion_concepto')
                    ->where('IdConceptoLiquidacion', $conceptoData['id'])
                    ->first();
                
                if (!$cuentaConcepto) continue;
                
                // 🔥 DETERMINAR QUÉ IDENTIFICADOR USAR SEGÚN LOS FLAGS DEL CONCEPTO
                $idIdentificadorAsiento = $identificadorOperador; // Por defecto: operador
                
                // Verificar si este concepto tiene un identificador real guardado en las ventas
                $identificadorReal = $identificadoresRealesPorConcepto[$conceptoData['id']] ?? null;
                
                if ($cuentaConcepto->requiere_identificador == 1) {
                    // Caso: "Clientes" - debe usar el identificador seleccionado en el pago
                    if ($identificadorReal && $identificadorReal > 0) {
                        $idIdentificadorAsiento = $identificadorReal;
                        \Log::info("✅ Concepto '{$cuentaConcepto->Concepto}' (requiere_id) usa identificador real: {$idIdentificadorAsiento}");
                    } else {
                        \Log::warning("⚠️ Concepto '{$cuentaConcepto->Concepto}' requiere identificador pero no se encontró uno real");
                    }
                } 
                elseif ($cuentaConcepto->usa_identificador_factura == 1) {
                    // Caso: "QR" - debe usar el NIT del cliente comprador
                    if ($identificadorReal && $identificadorReal > 0) {
                        $idIdentificadorAsiento = $identificadorReal;
                        \Log::info("✅ Concepto '{$cuentaConcepto->Concepto}' (usa_factura) usa identificador real: {$idIdentificadorAsiento}");
                    } else {
                        \Log::warning("⚠️ Concepto '{$cuentaConcepto->Concepto}' usa factura pero no se encontró identificador real");
                    }
                }
                else {
                    // Caso: "Efectivo", "Tarjeta" - usar operador (ya está por defecto)
                    \Log::info("ℹ️ Concepto '{$cuentaConcepto->Concepto}' (sin flags) usa operador: {$idIdentificadorAsiento}");
                }
                
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('conta_diario_propiamente')
                    ->insert([
                        'IdDiario' => $diarioId,
                        'IdCuenta' => $cuentaConcepto->IdCuenta,
                        'Glosa' => 'Liquidacion Ventas',
                        'D_H' => 'D',
                        'MontoBolivianos' => $monto,
                        'TipoCambio' => 1,
                        'MontoOtraMoneda' => $monto,
                        'IdIdentificador' => $idIdentificadorAsiento,
                        'IdActividad' => 1,
                        'Deducible' => 'D',
                    ]);
            }

            // =============================================
            // DIFERENCIA
            // =============================================
            $cuentaPersonalVendedor = $parametrosCuentas->CuentaPersonalVendedor ?? 0;
            $diferenciaAbs = abs($diferencia);
            
            if ($diferencia > 0) {
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('conta_diario_propiamente')
                    ->insert([
                        'IdDiario' => $diarioId,
                        'IdCuenta' => $cuentaPersonalVendedor,
                        'Glosa' => 'Liquidacion Ventas',
                        'D_H' => 'D',
                        'MontoBolivianos' => $diferenciaAbs,
                        'TipoCambio' => 1,
                        'MontoOtraMoneda' => $diferenciaAbs,
                        'IdIdentificador' => $identificadorOperador,
                        'IdActividad' => 1,
                        'Deducible' => 'D',
                    ]);
            } elseif ($diferencia < 0) {
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('conta_diario_propiamente')
                    ->insert([
                        'IdDiario' => $diarioId,
                        'IdCuenta' => $cuentaPersonalVendedor,
                        'Glosa' => 'Liquidacion Ventas',
                        'D_H' => 'H',
                        'MontoBolivianos' => $diferenciaAbs,
                        'TipoCambio' => 1,
                        'MontoOtraMoneda' => $diferenciaAbs,
                        'IdIdentificador' => $identificadorOperador,
                        'IdActividad' => 1,
                        'Deducible' => 'D',
                    ]);
            }

            // =============================================
            // ACTUALIZAR LIQUIDACIÓN Y VENTAS (SOLO CON FACTURA)
            // =============================================
            $liquidacion->update(['IdDiario' => $diarioId]);

            // Actualizar ventas por fecha (SOLO LAS QUE TIENEN FACTURA)
            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas')
                ->where('IdCliente', $clienteId)
                ->where('IdClienteSucursal', $sucursalId)
                ->where('IdOperadorIngresa', $operadorId)
                ->where('LiquidadoVendedor', 0)
                ->where('IdEstado', 1)
                ->where('ActivoInactivo', 1)
                ->where('NumeroFactura', '>', 0)  // 👈 SOLO CON FACTURA
                ->whereDate('FechaVenta', $fechaStr)
                ->update(['LiquidadoVendedor' => $diarioId]);

            DB::connection('mysql_gestion_comercial_alimentos')->commit();

            return response()->json([
                'success' => true,
                'liquidacion_id' => $liquidacion->iDLiquidacionVendedor,
                'pdf_url' => route('liquidacion-vendedor.pdf', $liquidacion->iDLiquidacionVendedor),
                'message' => 'Liquidación realizada correctamente. Diario N° ' . $numeroDiario
            ]);

        } catch (\Exception $e) {
            DB::connection('mysql_gestion_comercial_alimentos')->rollBack();
            Log::error('Error al liquidar: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            
            return response()->json([
                'success' => false,
                'message' => 'Error al liquidar: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generar PDF de la liquidación (con CATEGORÍAS, MULTILÍNEA y SIN duplicados)
     */
    public function pdf($id)
    {
        \Log::info('=== GENERANDO PDF LIQUIDACION ===');
        \Log::info('ID Liquidacion: ' . $id);
        
        try {
            $liquidacion = LiquidacionVendedor::with(['detalles.concepto', 'fecha'])
                ->findOrFail($id);
            
            $clienteId = $liquidacion->iDcliente;
            $sucursalId = $liquidacion->iDsucursal;
            $vendedorId = $liquidacion->iDoperadorVendedor;
            $diarioId = $liquidacion->IdDiario;
            $idFechaCorte = $liquidacion->IdFecha;

            // Datos de la empresa
            $empresa = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente')
                ->where('IdCliente', $clienteId)
                ->first();

            $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_cliente_sucursal')
                ->where('IdClienteSucursal', $sucursalId)
                ->first();

            $numeroDiario = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('conta_diario')
                ->where('IdDiario', $diarioId)
                ->value('NumeroDiario');

            $fechaLiquidacion = $liquidacion->fecha ? $liquidacion->fecha->Fecha : now();
            $fechaFormateada = date('d/m/Y', strtotime($fechaLiquidacion));

            $vendedor = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_operador as o')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('o.IdOperador', $vendedorId)
                ->first();

            $nombreVendedor = $vendedor ? $vendedor->Nombre : 'Vendedor';

            // =============================================
            // 🔥 LISTA DE VENTAS - OBTENER DETALLE POR VENTA (SIN DUPLICADOS) - SOLO ACTIVAS
            // =============================================
            $ventasRaw = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas as v')
                ->join('impuestos_ventas_detalle as vd', 'v.IdVentas', '=', 'vd.idventas')
                ->join('inventario_relacion_ventainventario as irv', 'vd.idrelacionventainventario', '=', 'irv.IdDetalleProducto')
                ->where('v.IdCliente', $clienteId)
                ->where('v.IdClienteSucursal', $sucursalId)
                ->where('v.IdOperadorIngresa', $vendedorId)
                ->where('v.LiquidadoVendedor', $diarioId)
                ->where('v.IdEstado', 1)
                ->where('v.ActivoInactivo', 1)  // ✅ CORREGIDO
                ->select(
                    'v.IdComisionista',
                    'irv.IdDetalleProducto',
                    'irv.Detalle as producto',
                    'vd.unidades',
                    'vd.preciounidades',
                    'vd.totalbolivianos'
                )
                ->orderBy('v.IdComisionista')
                ->orderBy('irv.Detalle')
                ->get();

            // 🔥 Obtener categorías por separado
            $categoriasPorProducto = [];
            $productosConCategoria = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_producto_categoria as ipc')
                ->join('inventario_menu_categoria as cat', 'ipc.id_categoria', '=', 'cat.id_categoria')
                ->select('ipc.id_detalle_producto', DB::raw("GROUP_CONCAT(cat.nombre ORDER BY cat.id_categoria SEPARATOR ' > ') as categoria_ruta"))
                ->groupBy('ipc.id_detalle_producto')
                ->get();

            foreach ($productosConCategoria as $item) {
                $categoriasPorProducto[$item->id_detalle_producto] = $item->categoria_ruta;
            }

            // Agrupar por producto en PHP (sumar unidades y total)
            $ventasAgrupadas = [];
            foreach ($ventasRaw as $item) {
                $key = $item->IdComisionista . '_' . $item->IdDetalleProducto;
                
                if (!isset($ventasAgrupadas[$key])) {
                    $ventasAgrupadas[$key] = (object)[
                        'IdComisionista' => $item->IdComisionista,
                        'IdDetalleProducto' => $item->IdDetalleProducto,
                        'producto' => $item->producto,
                        'unidades' => 0,
                        'preciounidades' => $item->preciounidades,
                        'total_linea' => 0,
                        'categoria_ruta' => $categoriasPorProducto[$item->IdDetalleProducto] ?? null,
                    ];
                }
                
                $ventasAgrupadas[$key]->unidades += $item->unidades;
                $ventasAgrupadas[$key]->total_linea += $item->totalbolivianos;
            }

            // Convertir a array indexado
            $ventas = array_values($ventasAgrupadas);

            // Agrupar por comisionista para los totales
            $ventasPorComisionista = [];
            foreach ($ventas as $venta) {
                $comisionistaId = $venta->IdComisionista;
                if (!isset($ventasPorComisionista[$comisionistaId])) {
                    $comisionista = DB::connection('mysql_gestion_comercial_alimentos')
                        ->table('impuestos_ventas_comisionitas as c')
                        ->join('todos_identificador as i', 'c.IdIdentificador', '=', 'i.IdIdentificador')
                        ->where('c.IdComisionista', $comisionistaId)
                        ->first();
                    
                    $ventasPorComisionista[$comisionistaId] = [
                        'nombre' => $comisionista ? $comisionista->Nombre : 'Sin comisionista',
                        'items' => [],
                        'total' => 0
                    ];
                }
                
                $ventasPorComisionista[$comisionistaId]['items'][] = $venta;
                $ventasPorComisionista[$comisionistaId]['total'] += $venta->total_linea;
            }

            // =============================================
            // INVENTARIO ACTUALIZADO
            // =============================================
            $saldosIniciales = [];
            
            $fechaReferenciaObj = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('todos_fecha')
                ->where('IdFecha', $idFechaCorte)
                ->first();
            
            if ($fechaReferenciaObj) {
                $invSaldo = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_propiamente as inv')
                    ->join('inventario_productodetalle as prod', 'inv.IdProducto', '=', 'prod.IdProducto')
                    ->where('inv.IdFecha', '<', $idFechaCorte)
                    ->where('inv.IdCliente', $clienteId)
                    ->where('inv.IdSucursal', $sucursalId)
                    ->select(
                        'inv.IdProducto',
                        'prod.Descripcion as detalle',
                        DB::raw('SUM(CASE WHEN inv.D_H = "D" THEN inv.Unidades ELSE 0 END) as Ingresos'),
                        DB::raw('SUM(CASE WHEN inv.D_H = "H" THEN inv.Unidades ELSE 0 END) as Salidas')
                    )
                    ->groupBy('inv.IdProducto', 'prod.Descripcion')
                    ->get();
                
                foreach ($invSaldo as $row) {
                    $saldosIniciales[$row->IdProducto] = [
                        'detalle' => $row->detalle,
                        'inicial' => $row->Ingresos - $row->Salidas,
                        'ingresos' => 0,
                        'salidas' => 0
                    ];
                }
                
                $invDia = DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_propiamente')
                    ->where('IdFecha', $idFechaCorte)
                    ->where('IdCliente', $clienteId)
                    ->where('IdSucursal', $sucursalId)
                    ->select(
                        'IdProducto',
                        DB::raw('SUM(CASE WHEN D_H = "D" THEN Unidades ELSE 0 END) as Ingresos'),
                        DB::raw('SUM(CASE WHEN D_H = "H" THEN Unidades ELSE 0 END) as Salidas')
                    )
                    ->groupBy('IdProducto')
                    ->get();
                
                foreach ($invDia as $row) {
                    if (!isset($saldosIniciales[$row->IdProducto])) {
                        $producto = DB::connection('mysql_gestion_comercial_alimentos')
                            ->table('inventario_productodetalle')
                            ->where('IdProducto', $row->IdProducto)
                            ->first();
                        
                        $saldosIniciales[$row->IdProducto] = [
                            'detalle' => $producto ? $producto->Descripcion : 'Producto',
                            'inicial' => 0,
                            'ingresos' => $row->Ingresos,
                            'salidas' => $row->Salidas
                        ];
                    } else {
                        $saldosIniciales[$row->IdProducto]['ingresos'] += $row->Ingresos;
                        $saldosIniciales[$row->IdProducto]['salidas'] += $row->Salidas;
                    }
                }
            }
            
            $todosProductos = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_productodetalle')
                ->where('IdCliente', $clienteId)
                ->where('IdSucursal', $sucursalId)
                ->where('ActivoInactivo', 0)
                ->orderBy('Descripcion')
                ->get(['IdProducto', 'Descripcion']);
            
            foreach ($todosProductos as $producto) {
                if (!isset($saldosIniciales[$producto->IdProducto])) {
                    $saldosIniciales[$producto->IdProducto] = [
                        'detalle' => $producto->Descripcion,
                        'inicial' => 0,
                        'ingresos' => 0,
                        'salidas' => 0
                    ];
                }
            }
            
            $conMovimiento = [];
            $sinMovimiento = [];
            
            foreach ($saldosIniciales as $datos) {
                if ($datos['ingresos'] != 0 || $datos['salidas'] != 0) {
                    $conMovimiento[] = $datos;
                } else {
                    $sinMovimiento[] = $datos;
                }
            }
            
            usort($conMovimiento, function($a, $b) {
                return strcmp($a['detalle'], $b['detalle']);
            });
            usort($sinMovimiento, function($a, $b) {
                return strcmp($a['detalle'], $b['detalle']);
            });

            // =============================================
            // FUNCIONES AUXILIARES
            // =============================================
            
            $getProductoHeight = function($producto) {
                return ceil(strlen($producto) / 45) * 4;
            };
            
            $getVentaHeight = function($producto) {
                $charsPerLine = 65;
                $lines = ceil(strlen($producto) / $charsPerLine);
                return max(4, $lines * 4);
            };
            
            // =============================================
            // CREAR PDF
            // =============================================
            
            $pdf = new \TCPDF('P', 'mm', array(100, 300));
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(5, 5, 5);
            $pdf->SetAutoPageBreak(true, 8);
            $pdf->AddPage();
            $pdf->SetFont('times', '', 8);
            
            $x = 5;
            $y = 5;
            
            // =============================================
            // CABECERA
            // =============================================
            $pdf->SetFont('times', 'B', 10);
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, "Arqueo de Venta", 0, 1, 'C');
            $y = $pdf->GetY();
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, "Numero de Diario No " . ($numeroDiario ?? '-'), 0, 1, 'C');
            $y = $pdf->GetY();
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, $empresa->Nombre ?? '', 0, 1, 'C');
            $y = $pdf->GetY();
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, $sucursal->Nombre ?? '', 0, 1, 'C');
            $y = $pdf->GetY();
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, $fechaFormateada, 0, 1, 'C');
            $y = $pdf->GetY();
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, $nombreVendedor, 0, 1, 'C');
            $y = $pdf->GetY() + 3;
            
            // =============================================
            // TABLA CONCEPTOS
            // =============================================
            if ($y > 270) { $pdf->AddPage(); $y = 15; }
            
            $pdf->SetFont('times', 'B', 8);
            $pdf->SetXY($x, $y);
            $pdf->Cell(40, 5, "Concepto", 0, 0, 'L');
            $pdf->Cell(25, 5, "Sistema", 0, 0, 'R');
            $pdf->Cell(25, 5, "Confirmacion", 0, 1, 'R');
            $y = $pdf->GetY();
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 1, "", 'T', 1);
            $y = $pdf->GetY() + 2;
            
            $pdf->SetFont('times', '', 8);
            $pdf->SetXY($x, $y);
            $pdf->Cell(40, 5, 'Tot.Ventas', 0, 0, 'L');
            $pdf->Cell(25, 5, number_format($liquidacion->vEntas, 2, '.', ''), 0, 0, 'R');
            $pdf->Cell(25, 5, number_format($liquidacion->vEntasConfirma, 2, '.', ''), 0, 1, 'R');
            $y = $pdf->GetY();
            
            foreach ($liquidacion->detalles as $detalle) {
                if ($y > 270) { $pdf->AddPage(); $y = 15; }
                
                $nombreConcepto = $detalle->concepto ? $detalle->concepto->Concepto : 'Concepto';
                $pdf->SetXY($x, $y);
                $pdf->Cell(40, 5, $nombreConcepto, 0, 0, 'L');
                $pdf->Cell(25, 5, number_format($detalle->monto_sistema, 2, '.', ''), 0, 0, 'R');
                $pdf->Cell(25, 5, number_format($detalle->monto_confirmacion, 2, '.', ''), 0, 1, 'R');
                $y = $pdf->GetY();
            }
            
            if ($y > 270) { $pdf->AddPage(); $y = 15; }
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 1, "", 'T', 1);
            $y = $pdf->GetY() + 1;
            
            $pdf->SetFont('times', 'B', 8);
            $pdf->SetXY($x, $y);
            $pdf->Cell(40, 5, 'Dif.Ventas', 0, 0, 'L');
            $pdf->Cell(25, 5, number_format($liquidacion->dIfVendedor, 2, '.', ''), 0, 0, 'R');
            $pdf->Cell(25, 5, number_format($liquidacion->dIfVendedorConfirma, 2, '.', ''), 0, 1, 'R');
            $y = $pdf->GetY() + 5;
            
            // =============================================
            // LISTA DE VENTAS POR COMISIONISTA
            // =============================================
            if ($y > 270) { $pdf->AddPage(); $y = 15; }
            
            $pdf->SetFont('times', 'B', 9);
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, "Lista de Ventas", 0, 1, 'C');
            $y = $pdf->GetY() + 2;
            
            $totalGeneralVentas = 0;
            
            foreach ($ventasPorComisionista as $comisionistaId => $comisionistaData) {
                if ($y > 260) { $pdf->AddPage(); $y = 15; }
                
                // Título del comisionista
                $pdf->SetFont('times', 'B', 8);
                $pdf->SetXY($x, $y);
                $pdf->Cell(90, 5, "Comisionista: " . $comisionistaData['nombre'], 0, 1, 'L');
                $y = $pdf->GetY() + 2;
                
                // Cabecera de tabla
                $pdf->SetFont('times', 'B', 8);
                $pdf->SetXY($x, $y);
                $pdf->Cell(60, 5, "Producto", 0, 0, 'L');
                $pdf->Cell(10, 5, "Unid.", 0, 0, 'R');
                $pdf->Cell(10, 5, "P.U.", 0, 0, 'R');
                $pdf->Cell(10, 5, "Total", 0, 1, 'R');
                $y = $pdf->GetY();
                
                $pdf->SetXY($x, $y);
                $pdf->Cell(90, 1, "", 'T', 1);
                $y = $pdf->GetY() + 2;
                
                $pdf->SetFont('times', '', 7);
                
                // Productos del comisionista
                foreach ($comisionistaData['items'] as $venta) {
                    $productoTexto = $venta->producto;
                    if ($venta->categoria_ruta) {
                        $productoTexto = '[' . $venta->categoria_ruta . '] ' . $productoTexto;
                    }
                    
                    $unidades = number_format($venta->unidades, 2, '.', '');
                    $precio = number_format($venta->preciounidades, 2, '.', '');
                    $totalLinea = number_format($venta->total_linea, 2, '.', '');
                    
                    $productoHeight = $getVentaHeight($productoTexto);
                    
                    if ($y + $productoHeight > 270) { 
                        $pdf->AddPage(); 
                        $y = 15;
                        
                        $pdf->SetFont('times', 'B', 8);
                        $pdf->SetXY($x, $y);
                        $pdf->Cell(60, 5, "Producto", 0, 0, 'L');
                        $pdf->Cell(10, 5, "Unid.", 0, 0, 'R');
                        $pdf->Cell(10, 5, "P.U.", 0, 0, 'R');
                        $pdf->Cell(10, 5, "Total", 0, 1, 'R');
                        $y = $pdf->GetY();
                        $pdf->SetXY($x, $y);
                        $pdf->Cell(90, 1, "", 'T', 1);
                        $y = $pdf->GetY() + 2;
                        $pdf->SetFont('times', '', 7);
                    }
                    
                    $pdf->SetXY($x, $y);
                    $pdf->MultiCell(60, 4, $productoTexto, 0, 'L');
                    $productoHeightActual = $pdf->GetY() - $y;
                    
                    $pdf->SetXY($x + 60, $y);
                    $pdf->Cell(10, $productoHeightActual, $unidades, 0, 0, 'R');
                    $pdf->SetXY($x + 70, $y);
                    $pdf->Cell(10, $productoHeightActual, $precio, 0, 0, 'R');
                    $pdf->SetXY($x + 80, $y);
                    $pdf->Cell(10, $productoHeightActual, $totalLinea, 0, 1, 'R');
                    
                    $y = $pdf->GetY();
                }
                
                // Total del comisionista
                $y += 2;
                $pdf->SetFont('times', 'B', 7);
                $pdf->SetXY($x + 40, $y);
                $pdf->Cell(40, 5, "TOTAL " . strtoupper($comisionistaData['nombre']) . ":", 0, 0, 'R');
                $pdf->Cell(10, 5, number_format($comisionistaData['total'], 2, '.', ''), 0, 1, 'R');
                $y = $pdf->GetY() + 3;
                
                $totalGeneralVentas += $comisionistaData['total'];
            }
            
            // Total general
            $y += 2;
            $pdf->SetFont('times', 'B', 8);
            $pdf->SetXY($x + 40, $y);
            $pdf->Cell(40, 5, "TOTAL GENERAL:", 0, 0, 'R');
            $pdf->Cell(10, 5, number_format($totalGeneralVentas, 2, '.', ''), 0, 1, 'R');
            $y = $pdf->GetY() + 5;
            
            // =============================================
            // INVENTARIO ACTUALIZADO
            // =============================================
            if ($y > 270) { $pdf->AddPage(); $y = 15; }
            
            $pdf->SetFont('times', 'B', 9);
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 5, "Inventario actualizado", 0, 1, 'C');
            $y = $pdf->GetY() + 2;
            
            $pdf->SetFont('times', 'B', 8);
            $pdf->SetXY($x, $y);
            $pdf->Cell(50, 5, "Producto", 0, 0, 'L');
            $pdf->Cell(10, 5, "Sal. Ini.", 0, 0, 'R');
            $pdf->Cell(10, 5, "Ingr.", 0, 0, 'R');
            $pdf->Cell(10, 5, "Salida", 0, 0, 'R');
            $pdf->Cell(10, 5, "Saldo", 0, 1, 'R');
            $y = $pdf->GetY();
            
            $pdf->SetXY($x, $y);
            $pdf->Cell(90, 1, "", 'T', 1);
            $y = $pdf->GetY() + 2;
            
            $pdf->SetFont('times', '', 7);
            
            foreach ($conMovimiento as $datos) {
                $detalle = $datos['detalle'];
                $ini = number_format($datos['inicial'], 2, '.', '');
                $ing = number_format($datos['ingresos'], 2, '.', '');
                $sal = number_format($datos['salidas'], 2, '.', '');
                $saldo = number_format($datos['inicial'] + $datos['ingresos'] - $datos['salidas'], 2, '.', '');
                
                $productoHeight = $getProductoHeight($detalle);
                
                if ($y + $productoHeight > 270) { 
                    $pdf->AddPage(); 
                    $y = 15;
                    
                    $pdf->SetFont('times', 'B', 8);
                    $pdf->SetXY($x, $y);
                    $pdf->Cell(50, 5, "Producto", 0, 0, 'L');
                    $pdf->Cell(10, 5, "Sal. Ini.", 0, 0, 'R');
                    $pdf->Cell(10, 5, "Ingr.", 0, 0, 'R');
                    $pdf->Cell(10, 5, "Salida", 0, 0, 'R');
                    $pdf->Cell(10, 5, "Saldo", 0, 1, 'R');
                    $y = $pdf->GetY();
                    $pdf->SetXY($x, $y);
                    $pdf->Cell(90, 1, "", 'T', 1);
                    $y = $pdf->GetY() + 2;
                    $pdf->SetFont('times', '', 7);
                }
                
                $pdf->SetXY($x, $y);
                $pdf->MultiCell(50, 4, $detalle, 0, 'L');
                $productoHeightActual = $pdf->GetY() - $y;
                
                $pdf->SetXY($x + 50, $y);
                $pdf->Cell(10, $productoHeightActual, $ini, 0, 0, 'R');
                $pdf->SetXY($x + 60, $y);
                $pdf->Cell(10, $productoHeightActual, $ing, 0, 0, 'R');
                $pdf->SetXY($x + 70, $y);
                $pdf->Cell(10, $productoHeightActual, $sal, 0, 0, 'R');
                $pdf->SetXY($x + 80, $y);
                $pdf->Cell(10, $productoHeightActual, $saldo, 0, 1, 'R');
                
                $y = $pdf->GetY();
            }
            
            foreach ($sinMovimiento as $datos) {
                $detalle = $datos['detalle'];
                $ini = number_format($datos['inicial'], 2, '.', '');
                $ing = number_format($datos['ingresos'], 2, '.', '');
                $sal = number_format($datos['salidas'], 2, '.', '');
                $saldo = number_format($datos['inicial'] + $datos['ingresos'] - $datos['salidas'], 2, '.', '');
                
                $productoHeight = $getProductoHeight($detalle);
                
                if ($y + $productoHeight > 270) { 
                    $pdf->AddPage(); 
                    $y = 15;
                    
                    $pdf->SetFont('times', 'B', 8);
                    $pdf->SetXY($x, $y);
                    $pdf->Cell(50, 5, "Producto", 0, 0, 'L');
                    $pdf->Cell(10, 5, "Sal. Ini.", 0, 0, 'R');
                    $pdf->Cell(10, 5, "Ingr.", 0, 0, 'R');
                    $pdf->Cell(10, 5, "Salida", 0, 0, 'R');
                    $pdf->Cell(10, 5, "Saldo", 0, 1, 'R');
                    $y = $pdf->GetY();
                    $pdf->SetXY($x, $y);
                    $pdf->Cell(90, 1, "", 'T', 1);
                    $y = $pdf->GetY() + 2;
                    $pdf->SetFont('times', '', 7);
                }
                
                $pdf->SetXY($x, $y);
                $pdf->MultiCell(50, 4, $detalle, 0, 'L');
                $productoHeightActual = $pdf->GetY() - $y;
                
                $pdf->SetXY($x + 50, $y);
                $pdf->Cell(10, $productoHeightActual, $ini, 0, 0, 'R');
                $pdf->SetXY($x + 60, $y);
                $pdf->Cell(10, $productoHeightActual, $ing, 0, 0, 'R');
                $pdf->SetXY($x + 70, $y);
                $pdf->Cell(10, $productoHeightActual, $sal, 0, 0, 'R');
                $pdf->SetXY($x + 80, $y);
                $pdf->Cell(10, $productoHeightActual, $saldo, 0, 1, 'R');
                
                $y = $pdf->GetY();
            }

            $pdf->Output("liquidacion_{$liquidacion->iDLiquidacionVendedor}.pdf", 'I');
            exit;
            
        } catch (\Exception $e) {
            \Log::error('Error PDF liquidacion: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
    //------LIQUIDACIONES-----
    /**
     * Listado de liquidaciones del operador logueado
     */
    public function liquidacionesPorOperador()
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $operadorId = session('operador_id');
        
        // 🔥 USAR QUERY BUILDER CON JOIN (mismo enfoque que sucursal)
        $liquidaciones = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_liquidacion_vendedor as lv')
            ->leftJoin('todos_fecha as f', 'lv.IdFecha', '=', 'f.IdFecha')
            ->where('lv.iDcliente', $clienteId)
            ->where('lv.iDsucursal', $sucursalId)
            ->where('lv.iDoperadorVendedor', $operadorId)
            ->where('lv.ActivoInactivo', 1)
            ->select(
                'lv.*',
                DB::raw("DATE_FORMAT(f.Fecha, '%d/%m/%Y') as fecha_formateada"), // 🔥 YA FORMATEADA
                'f.Fecha as fecha_liquidacion',
                DB::raw('(SELECT NumeroDiario FROM conta_diario WHERE IdDiario = lv.IdDiario) as numero_diario')
            )
            ->orderBy('lv.IdFecha', 'desc')
            ->orderBy('lv.iDLiquidacionVendedor', 'desc')
            ->paginate(20);
        
        // Obtener el nombre del operador actual
        $operador = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_operador as o')
            ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
            ->where('o.IdOperador', $operadorId)
            ->first();
        
        $nombreOperador = $operador ? $operador->Nombre : 'Operador';
        
        return Inertia::render('Gestion/Impuestos/LiquidacionVendedor/IndexOperador', [
            'liquidaciones' => $liquidaciones,
            'titulo' => 'Mis Liquidaciones',
            'subtitulo' => 'Historial de liquidaciones realizadas por ' . $nombreOperador,
            'nombreOperador' => $nombreOperador,
        ]);
    }

    //------LIQUIDACIONES POR SUCURSAL (TODOS LOS OPERADORES)-----
    /**
     * Listado de liquidaciones de TODOS los operadores de la sucursal
     * con número correlativo por sucursal
     */
    public function liquidacionesPorSucursal()
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        
        // 🔥 USAR QUERY BUILDER CON JOIN
        $liquidaciones = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_liquidacion_vendedor as lv')
            ->leftJoin('todos_fecha as f', 'lv.IdFecha', '=', 'f.IdFecha')
            ->join('todos_operador as o', 'lv.iDoperadorVendedor', '=', 'o.IdOperador')
            ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
            ->where('lv.iDcliente', $clienteId)
            ->where('lv.iDsucursal', $sucursalId)
            ->where('lv.ActivoInactivo', 1)
            ->select(
                'lv.*',
                DB::raw("DATE_FORMAT(f.Fecha, '%d/%m/%Y') as fecha_formateada"), // 🔥 YA FORMATEADA
                'f.Fecha as fecha_liquidacion', // Original por si acaso
                'i.Nombre as nombre_operador',
                DB::raw('(SELECT NumeroDiario FROM conta_diario WHERE IdDiario = lv.IdDiario) as numero_diario')
            )
            ->orderBy('lv.IdFecha', 'desc')
            ->orderBy('lv.iDLiquidacionVendedor', 'desc')
            ->paginate(20);
        
        // 🔥 ASIGNAR NÚMERO CORRELATIVO POR SUCURSAL
        $todasLiquidaciones = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_liquidacion_vendedor')
            ->where('iDcliente', $clienteId)
            ->where('iDsucursal', $sucursalId)
            ->where('ActivoInactivo', 1)
            ->orderBy('IdFecha', 'asc')
            ->orderBy('iDLiquidacionVendedor', 'asc')
            ->get(['iDLiquidacionVendedor']);
        
        $correlativoMap = [];
        $contador = 1;
        foreach ($todasLiquidaciones as $item) {
            $correlativoMap[$item->iDLiquidacionVendedor] = $contador++;
        }
        
        // Asignar correlativo a cada liquidación de la paginación
        foreach ($liquidaciones as $liquidacion) {
            $liquidacion->correlativo_sucursal = $correlativoMap[$liquidacion->iDLiquidacionVendedor] ?? '-';
        }
        
        // Obtener información de la sucursal
        $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente_sucursal')
            ->where('IdClienteSucursal', $sucursalId)
            ->first();
        
        $nombreSucursal = $sucursal ? $sucursal->Nombre : 'Sucursal';
        
        // 🔥 RESUMEN POR OPERADOR (estadísticas)
        $resumenOperadores = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_liquidacion_vendedor as lv')
            ->join('todos_operador as o', 'lv.iDoperadorVendedor', '=', 'o.IdOperador')
            ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
            ->where('lv.iDcliente', $clienteId)
            ->where('lv.iDsucursal', $sucursalId)
            ->where('lv.ActivoInactivo', 1)
            ->select(
                'i.Nombre as nombre_operador',
                DB::raw('COUNT(*) as total_liquidaciones'),
                DB::raw('SUM(lv.vEntasConfirma) as total_ventas'),
                DB::raw('SUM(lv.dIfVendedorConfirma) as total_diferencia')
            )
            ->groupBy('i.Nombre')
            ->orderBy('total_ventas', 'desc')
            ->get();
        
        return Inertia::render('Gestion/Impuestos/LiquidacionVendedor/IndexSucursal', [
            'liquidaciones' => $liquidaciones,
            'resumenOperadores' => $resumenOperadores,
            'titulo' => 'Liquidaciones por Sucursal',
            'subtitulo' => 'Historial completo de liquidaciones - ' . $nombreSucursal,
            'nombreSucursal' => $nombreSucursal,
        ]);
    }

    //------LIQUIDACIONES POR SUCURSAL (SUPERUSUARIO)-----
    /**
     * Listado de liquidaciones de TODOS los operadores de una sucursal seleccionada
     * Para superusuarios que pueden ver todas las sucursales del cliente
     * Con filtro por operador
     */
    public function liquidacionesPorSucursalSupervisor(Request $request)
    {
        $clienteId = session('cliente_id');
        
        // 🔥 VALIDAR PARÁMETROS
        $request->validate([
            'sucursal_id' => 'nullable|integer',
            'operador_id' => 'nullable|integer',
        ]);
        
        // 🔥 OBTENER TODAS LAS SUCURSALES
        $todasSucursales = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre as nombre', 'ActivoInactivo']);
        
        if ($todasSucursales->isEmpty()) {
            return back()->with('error', 'No hay sucursales disponibles para este cliente');
        }
        
        $sucursalesParaSelector = $todasSucursales->map(function($item) {
            return [
                'id' => $item->id,
                'nombre' => $item->ActivoInactivo == 1 
                    ? $item->nombre 
                    : $item->nombre,
                'activa' => $item->ActivoInactivo == 1
            ];
        });
        
        // 🔥 OBTENER PARÁMETROS DE LA URL
        $sucursalId = $request->sucursal_id;
        $operadorId = $request->operador_id;
        
        // 🔥 INICIALIZAR VARIABLES
        $operadores = [];
        $liquidaciones = null;
        $resumenOperadores = [];
        $nombreSucursal = '';
        $nombreOperadorSeleccionado = null;
        
        if ($sucursalId) {
            // 🔥 OBTENER OPERADORES DE LA SUCURSAL
            $operadores = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_liquidacion_vendedor as lv')
                ->join('todos_operador as o', 'lv.iDoperadorVendedor', '=', 'o.IdOperador')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('lv.iDcliente', $clienteId)
                ->where('lv.iDsucursal', $sucursalId)
                ->where('lv.ActivoInactivo', 1)
                ->select(
                    'o.IdOperador as id',
                    'i.Nombre as nombre'
                )
                ->distinct()
                ->orderBy('i.Nombre')
                ->get();
            
            // 🔥 CONSTRUIR QUERY DE LIQUIDACIONES
            $query = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_liquidacion_vendedor as lv')
                ->leftJoin('todos_fecha as f', 'lv.IdFecha', '=', 'f.IdFecha')
                ->join('todos_operador as o', 'lv.iDoperadorVendedor', '=', 'o.IdOperador')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('lv.iDcliente', $clienteId)
                ->where('lv.iDsucursal', $sucursalId)
                ->where('lv.ActivoInactivo', 1);
            
            // 🔥 APLICAR FILTRO POR OPERADOR
            if ($operadorId) {
                $query->where('lv.iDoperadorVendedor', $operadorId);
            }
            
            // 🔥 IMPORTANTE: USAR paginate() con appends() para preservar los parámetros
            $liquidaciones = $query->select(
                    'lv.*',
                    DB::raw("DATE_FORMAT(f.Fecha, '%d/%m/%Y') as fecha_formateada"),
                    'f.Fecha as fecha_liquidacion',
                    'i.Nombre as nombre_operador',
                    DB::raw('(SELECT NumeroDiario FROM conta_diario WHERE IdDiario = lv.IdDiario) as numero_diario')
                )
                ->orderBy('lv.IdFecha', 'desc')
                ->orderBy('lv.iDLiquidacionVendedor', 'desc')
                ->paginate(20);
            
            // 🔥 PRESERVAR PARÁMETROS EN LA PAGINACIÓN
            $liquidaciones->appends([
                'sucursal_id' => $sucursalId,
                'operador_id' => $operadorId
            ]);
            
            // 🔥 OBTENER NOMBRE DE SUCURSAL
            $sucursalSeleccionada = $todasSucursales->firstWhere('id', $sucursalId);
            $nombreSucursal = $sucursalSeleccionada ? $sucursalSeleccionada->nombre : 'Sucursal';
            
            // 🔥 RESUMEN POR OPERADOR
            $resumenQuery = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_liquidacion_vendedor as lv')
                ->join('todos_operador as o', 'lv.iDoperadorVendedor', '=', 'o.IdOperador')
                ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                ->where('lv.iDcliente', $clienteId)
                ->where('lv.iDsucursal', $sucursalId)
                ->where('lv.ActivoInactivo', 1);
            
            if ($operadorId) {
                $resumenQuery->where('lv.iDoperadorVendedor', $operadorId);
            }
            
            $resumenOperadores = $resumenQuery->select(
                    'i.Nombre as nombre_operador',
                    DB::raw('COUNT(*) as total_liquidaciones'),
                    DB::raw('SUM(lv.vEntasConfirma) as total_ventas'),
                    DB::raw('SUM(lv.dIfVendedorConfirma) as total_diferencia')
                )
                ->groupBy('i.Nombre')
                ->orderBy('total_ventas', 'desc')
                ->get();
            
            // 🔥 ASIGNAR NÚMERO CORRELATIVO
            $todasLiquidaciones = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('impuestos_ventas_liquidacion_vendedor')
                ->where('iDcliente', $clienteId)
                ->where('iDsucursal', $sucursalId)
                ->where('ActivoInactivo', 1)
                ->orderBy('IdFecha', 'asc')
                ->orderBy('iDLiquidacionVendedor', 'asc')
                ->get(['iDLiquidacionVendedor']);
            
            $correlativoMap = [];
            $contador = 1;
            foreach ($todasLiquidaciones as $item) {
                $correlativoMap[$item->iDLiquidacionVendedor] = $contador++;
            }
            
            foreach ($liquidaciones as $liquidacion) {
                $liquidacion->correlativo_sucursal = $correlativoMap[$liquidacion->iDLiquidacionVendedor] ?? '-';
            }
            
            // 🔥 NOMBRE DEL OPERADOR SELECCIONADO
            if ($operadorId) {
                $operadorSeleccionado = $operadores->firstWhere('id', $operadorId);
                $nombreOperadorSeleccionado = $operadorSeleccionado ? $operadorSeleccionado->nombre : null;
            }
        }
        
        return Inertia::render('Gestion/Impuestos/LiquidacionVendedor/IndexSupervisor', [
            'liquidaciones' => $liquidaciones,
            'resumenOperadores' => $resumenOperadores,
            'sucursales' => $sucursalesParaSelector,
            'sucursalSeleccionada' => $sucursalId,
            'nombreSucursal' => $nombreSucursal,
            'operadores' => $operadores,
            'operadorSeleccionado' => $operadorId,
            'nombreOperadorSeleccionado' => $nombreOperadorSeleccionado,
            'titulo' => 'Liquidaciones por Sucursal',
            'subtitulo' => 'Visión general de todas las liquidaciones por sucursal',
        ]);
    }
    /**
     * Reimprimir PDF de una liquidación existente
     */
    public function reimprimir($id)
    {
        return $this->pdf($id);
    }
    /**
     * Convierte texto a ISO-8859-1 para Excel
     */
    private function toExcelString($texto)
    {
        if (empty($texto)) {
            return '';
        }
        return mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8');
    }

    /**
     * Informe Excel: Liquidaciones por Sucursal y Fecha
     * Muestra todos los vendedores de la sucursal para una fecha determinada
     * con el detalle de cada liquidación y un resumen consolidado por tipo de pago
     */
    /**
    * Mostrar vista del informe Excel de liquidaciones por sucursal
    */
    public function indexInformeExcel()
    {
        $clienteId = session('cliente_id');
        $sucursalId = session('cliente_sucursal_id');
        $tipoOperador = session('tipo_operador') ?? 0;

        // Obtener todas las sucursales del cliente
        $sucursales = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente_sucursal')
            ->where('IdCliente', $clienteId)
            ->orderBy('Nombre')
            ->get(['IdClienteSucursal as id', 'Nombre as nombre']);

        return Inertia::render(
            'Gestion/Impuestos/LiquidacionVendedor/InformeExcelTodosVendedoresLiquidacion',
            [
                'sucursales' => $sucursales,
                'sucursalSeleccionada' => $sucursalId,
                'fecha' => now()->format('Y-m-d'),
                'tipoOperador' => $tipoOperador,
            ]
        );
    }
    /**
     * Verifica si hay liquidaciones para una sucursal y fecha
     * Devuelve JSON con el conteo y datos básicos
     */
    public function verificarLiquidacionesSucursal(Request $request)
    {
        $request->validate([
            'fecha' => 'required|date_format:Y-m-d',
        ]);

        $clienteId    = session('cliente_id');
        $tipoOperador = session('tipo_operador') ?? 0;
        $sucursalId   = ($tipoOperador === 11)
            ? session('cliente_sucursal_id')
            : ($request->sucursal ?? session('cliente_sucursal_id'));

        $fechaInput = $request->fecha;

        $fechaObj = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_fecha')
            ->whereDate('Fecha', $fechaInput)
            ->first();

        if (!$fechaObj) {
            return response()->json([
                'success' => false,
                'message' => 'No existe la fecha en el sistema: ' . $fechaInput,
                'total'   => 0,
            ]);
        }

        $total = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_liquidacion_vendedor')
            ->where('iDcliente', $clienteId)
            ->where('iDsucursal', $sucursalId)
            ->where('IdFecha', $fechaObj->IdFecha)
            ->where('ActivoInactivo', 1)
            ->count();

        return response()->json([
            'success'    => true,
            'total'      => $total,
            'fecha'      => $fechaObj->Fecha,
            'hay_datos'  => $total > 0,
        ]);
    }
    public function exportarLiquidacionesSucursalExcel(Request $request)
    {
        set_time_limit(0);

        $request->validate([
            'fecha' => 'required|date_format:Y-m-d',
        ]);

        $clienteId  = session('cliente_id');
        $tipoOperador = session('tipo_operador') ?? 0;
        $sucursalId = ($tipoOperador === 11)
            ? session('cliente_sucursal_id')
            : ($request->sucursal ?? session('cliente_sucursal_id'));

        $fechaInput = $request->fecha;

        // =============================================
        // RESOLVER IdFecha
        // =============================================
        $fechaObj = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_fecha')
            ->whereDate('Fecha', $fechaInput)
            ->first();

        if (!$fechaObj) {
            return response()->json([
                'error' => 'No existe la fecha en el sistema: ' . $fechaInput
            ], 404);
        }

        $fechaId         = $fechaObj->IdFecha;
        $fechaStr        = $fechaObj->Fecha;
        $fechaFormateada = date('d/m/Y', strtotime($fechaStr));

        // =============================================
        // DATOS DE CABECERA
        // =============================================
        $empresa = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente')
            ->where('IdCliente', $clienteId)
            ->first(['Nombre', 'NIT', 'Direccion', 'Fono']);

        $sucursal = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_cliente_sucursal')
            ->where('IdClienteSucursal', $sucursalId)
            ->first(['Nombre']);

        // =============================================
        // LIQUIDACIONES DE LA SUCURSAL PARA ESA FECHA
        // =============================================
        $liquidaciones = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_liquidacion_vendedor as lv')
            ->join('todos_operador as o', 'lv.iDoperadorVendedor', '=', 'o.IdOperador')
            ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
            ->leftJoin('conta_diario as d', 'lv.IdDiario', '=', 'd.IdDiario')
            ->where('lv.iDcliente', $clienteId)
            ->where('lv.iDsucursal', $sucursalId)
            ->where('lv.IdFecha', $fechaId)
            ->where('lv.ActivoInactivo', 1)
            ->select(
                'lv.iDLiquidacionVendedor',
                'lv.IdDiario',
                'lv.vEntas',
                'lv.vEntasConfirma',
                'lv.dIfVendedor',
                'lv.dIfVendedorConfirma',
                'i.Nombre as nombre_vendedor',
                'i.CI_NIT as ci_nit_vendedor',
                'd.NumeroDiario'
            )
            ->orderBy('i.Nombre')
            ->get();

        if ($liquidaciones->isEmpty()) {
            return response()->json([
                'error' => 'No hay liquidaciones para la fecha seleccionada'
            ], 404);
        }

        // =============================================
        // DETALLES DE CADA LIQUIDACIÓN (CONCEPTOS)
        // =============================================
        $liquidacionIds = $liquidaciones->pluck('iDLiquidacionVendedor')->toArray();

        $detallesRaw = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('impuestos_ventas_liquidacion_vendedor_detalle as det')
            ->join('impuestos_ventas_liquidacion_concepto as c', 'det.IdConceptoLiquidacion', '=', 'c.IdConceptoLiquidacion')
            ->whereIn('det.iDLiquidacionVendedor', $liquidacionIds)
            ->select(
                'det.iDLiquidacionVendedor',
                'det.IdConceptoLiquidacion',
                'c.Concepto',
                'det.monto_sistema',
                'det.monto_confirmacion'
            )
            ->orderBy('c.Concepto')
            ->get();

        // Agrupar detalles por liquidación y por concepto
        $detallesPorLiquidacion = [];
        $resumenPorConcepto     = [];
        $conceptosUnicos        = [];

        foreach ($detallesRaw as $det) {
            $detallesPorLiquidacion[$det->iDLiquidacionVendedor][] = $det;

            $conceptoId = $det->IdConceptoLiquidacion;
            $conceptosUnicos[$conceptoId] = $det->Concepto;

            if (!isset($resumenPorConcepto[$conceptoId])) {
                $resumenPorConcepto[$conceptoId] = [
                    'concepto'           => $det->Concepto,
                    'monto_sistema'      => 0,
                    'monto_confirmacion' => 0,
                ];
            }

            $resumenPorConcepto[$conceptoId]['monto_sistema']      += (float) $det->monto_sistema;
            $resumenPorConcepto[$conceptoId]['monto_confirmacion'] += (float) $det->monto_confirmacion;
        }

        // Ordenar conceptos alfabéticamente
        uasort($conceptosUnicos, function ($a, $b) {
            return strcmp($a, $b);
        });
        uasort($resumenPorConcepto, function ($a, $b) {
            return strcmp($a['concepto'], $b['concepto']);
        });

        // =============================================
        // CREAR EXCEL
        // =============================================
        $spreadsheet = new Spreadsheet();
        $worksheet   = $spreadsheet->getActiveSheet();
        $worksheet->setTitle('Liquidaciones');

        // =============================================
        // CABECERA
        // =============================================
        $worksheet->setCellValue('A1', $this->toExcelString('Liquidaciones por Sucursal - Por Fecha'));
        $worksheet->setCellValue('A2', $this->toExcelString('(Expresado en Bolivianos)'));
        $worksheet->setCellValue('A3', $this->toExcelString('Nombre o Razon Social : ' . ($empresa->Nombre ?? '')));
        $worksheet->setCellValue('A4', $this->toExcelString('Sucursal : ' . ($sucursal->Nombre ?? '')));
        $worksheet->setCellValue('A5', $this->toExcelString('Fecha : ' . $fechaFormateada));

        $worksheet->mergeCells('A1:H1');
        $worksheet->mergeCells('A2:H2');
        $worksheet->mergeCells('A3:H3');
        $worksheet->mergeCells('A4:H4');
        $worksheet->mergeCells('A5:H5');

        $titleStyle = [
            'font' => ['bold' => true, 'size' => 15],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
        ];
        $worksheet->getStyle('A1')->applyFromArray($titleStyle);
        $worksheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 8],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $headerStyle = [
            'font' => ['bold' => true],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'D9E1F2'],
            ],
        ];

        $totalStyle = [
            'font' => ['bold' => true],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FFF2CC'],
            ],
        ];

        // =============================================
        // SECCIÓN 1: RESUMEN POR VENDEDOR Y TIPO DE PAGO
        // =============================================
        $fila = 7;

        $worksheet->setCellValue('A' . $fila, $this->toExcelString('RESUMEN POR VENDEDOR Y TIPO DE PAGO'));
        $worksheet->mergeCells('A' . $fila . ':F' . $fila);
        $worksheet->getStyle('A' . $fila)->applyFromArray([
            'font' => ['bold' => true, 'size' => 11],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $fila++;

        // Cabecera: Vendedor | N° Diario | [conceptos...] | Total | Diferencia
        $worksheet->setCellValue('A' . $fila, $this->toExcelString('Vendedor'));
        $worksheet->setCellValue('B' . $fila, $this->toExcelString('N Diario'));

        $col = 'C';
        foreach ($conceptosUnicos as $conceptoId => $nombreConcepto) {
            $worksheet->setCellValue($col . $fila, $this->toExcelString($nombreConcepto));
            $col++;
        }

        $colTotal = $col;
        $worksheet->setCellValue($colTotal . $fila, $this->toExcelString('Total'));
        $colDif = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($colTotal) + 1
        );
        $worksheet->setCellValue($colDif . $fila, $this->toExcelString('Diferencia'));

        $ultimaCol = $colDif;
        $worksheet->getStyle('A' . $fila . ':' . $ultimaCol . $fila)->applyFromArray($headerStyle);
        $fila++;

        // Construir matriz vendedor × concepto (agrupando por vendedor, puede haber varias liquidaciones)
        $matrizVendedor = [];
        foreach ($liquidaciones as $liq) {
            $vendedorKey = $liq->nombre_vendedor;

            if (!isset($matrizVendedor[$vendedorKey])) {
                $matrizVendedor[$vendedorKey] = [
                    'vendedor'    => $liq->nombre_vendedor,
                    'numerosDiario' => [],
                    'conceptos'   => [],
                    'total'       => 0,
                    'diferencia'  => 0,
                ];
            }

            // Acumular número de diario (si hay varios, se concatenan con coma)
            if ($liq->NumeroDiario) {
                $matrizVendedor[$vendedorKey]['numerosDiario'][] = $liq->NumeroDiario;
            }

            if (isset($detallesPorLiquidacion[$liq->iDLiquidacionVendedor])) {
                foreach ($detallesPorLiquidacion[$liq->iDLiquidacionVendedor] as $det) {
                    $conceptoId = $det->IdConceptoLiquidacion;
                    if (!isset($matrizVendedor[$vendedorKey]['conceptos'][$conceptoId])) {
                        $matrizVendedor[$vendedorKey]['conceptos'][$conceptoId] = 0;
                    }
                    $matrizVendedor[$vendedorKey]['conceptos'][$conceptoId] += (float) $det->monto_confirmacion;
                    $matrizVendedor[$vendedorKey]['total'] += (float) $det->monto_confirmacion;
                }
            }

            $matrizVendedor[$vendedorKey]['diferencia'] += (float) $liq->dIfVendedorConfirma;
        }

        // Totales por columna
        $totalesPorConcepto = [];
        foreach ($conceptosUnicos as $conceptoId => $nombreConcepto) {
            $totalesPorConcepto[$conceptoId] = 0;
        }
        $totalMatrizGeneral = 0;
        $totalMatrizDif     = 0;

        foreach ($matrizVendedor as $data) {
            $worksheet->setCellValue('A' . $fila, $this->toExcelString($data['vendedor']));

            // N° Diario(s)
            $diariosTexto = implode(', ', array_unique($data['numerosDiario']));
            $worksheet->setCellValue('B' . $fila, $this->toExcelString($diariosTexto));

            $col = 'C';
            foreach ($conceptosUnicos as $conceptoId => $nombreConcepto) {
                $monto = $data['conceptos'][$conceptoId] ?? 0;
                $worksheet->setCellValue($col . $fila, $monto);
                $worksheet->getStyle($col . $fila)
                    ->getNumberFormat()->setFormatCode('#,##0.00');
                $totalesPorConcepto[$conceptoId] += $monto;
                $col++;
            }

            $worksheet->setCellValue($colTotal . $fila, $data['total']);
            $worksheet->getStyle($colTotal . $fila)
                ->getNumberFormat()->setFormatCode('#,##0.00');

            $worksheet->setCellValue($colDif . $fila, $data['diferencia']);
            $worksheet->getStyle($colDif . $fila)
                ->getNumberFormat()->setFormatCode('#,##0.00');

            $worksheet->getStyle('A' . $fila . ':' . $ultimaCol . $fila)->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);

            $totalMatrizGeneral += $data['total'];
            $totalMatrizDif     += $data['diferencia'];
            $fila++;
        }

        // Fila TOTAL
        $worksheet->setCellValue('A' . $fila, $this->toExcelString('TOTAL'));
        $col = 'C';
        foreach ($conceptosUnicos as $conceptoId => $nombreConcepto) {
            $worksheet->setCellValue($col . $fila, $totalesPorConcepto[$conceptoId]);
            $worksheet->getStyle($col . $fila)
                ->getNumberFormat()->setFormatCode('#,##0.00');
            $col++;
        }
        $worksheet->setCellValue($colTotal . $fila, $totalMatrizGeneral);
        $worksheet->getStyle($colTotal . $fila)
            ->getNumberFormat()->setFormatCode('#,##0.00');
        $worksheet->setCellValue($colDif . $fila, $totalMatrizDif);
        $worksheet->getStyle($colDif . $fila)
            ->getNumberFormat()->setFormatCode('#,##0.00');

        $worksheet->getStyle('A' . $fila . ':' . $ultimaCol . $fila)->applyFromArray($totalStyle);

        $fila += 2;

    // =============================================
    // SECCIÓN 2: RESUMEN CONSOLIDADO POR TIPO DE PAGO
    // =============================================
    $worksheet->setCellValue('A' . $fila, $this->toExcelString('RESUMEN CONSOLIDADO POR TIPO DE PAGO'));
    $worksheet->mergeCells('A' . $fila . ':B' . $fila);
    $worksheet->getStyle('A' . $fila)->applyFromArray([
        'font' => ['bold' => true, 'size' => 11],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
    ]);
    $fila++;

    // Solo 2 columnas: Concepto | Monto Venta
    $worksheet->setCellValue('A' . $fila, $this->toExcelString('Concepto'));
    $worksheet->setCellValue('B' . $fila, $this->toExcelString('Monto Venta'));

    $worksheet->getStyle('A' . $fila . ':B' . $fila)->applyFromArray($headerStyle);
    $fila++;

    $totalMontoVenta = 0;

    foreach ($resumenPorConcepto as $conceptoId => $data) {
        // 🔥 Usamos monto_confirmacion como "Monto Venta" (el que realmente se cobró)
        $montoVenta = (float) $data['monto_confirmacion'];

        $worksheet->setCellValue('A' . $fila, $this->toExcelString($data['concepto']));
        $worksheet->setCellValue('B' . $fila, $montoVenta);

        $worksheet->getStyle('B' . $fila)
            ->getNumberFormat()->setFormatCode('#,##0.00');

        $worksheet->getStyle('A' . $fila . ':B' . $fila)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $totalMontoVenta += $montoVenta;
        $fila++;
    }

    // Fila TOTAL
    $worksheet->setCellValue('A' . $fila, $this->toExcelString('TOTAL VENTA'));
    $worksheet->setCellValue('B' . $fila, $totalMontoVenta);
    $worksheet->getStyle('B' . $fila)
        ->getNumberFormat()->setFormatCode('#,##0.00');
    $worksheet->getStyle('A' . $fila . ':B' . $fila)->applyFromArray($totalStyle);

        // =============================================
        // AJUSTES DE COLUMNAS Y PÁGINA
        // =============================================
        $worksheet->getColumnDimension('A')->setWidth(30);
        $worksheet->getColumnDimension('B')->setWidth(14);

        $colIndex = 3; // C
        foreach ($conceptosUnicos as $conceptoId => $nombreConcepto) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex);
            $worksheet->getColumnDimension($colLetter)->setWidth(16);
            $colIndex++;
        }
        $colLetterTotal = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex);
        $worksheet->getColumnDimension($colLetterTotal)->setWidth(16);
        $colLetterDif = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex + 1);
        $worksheet->getColumnDimension($colLetterDif)->setWidth(16);

        $worksheet->getPageSetup()->setPrintArea('A1:' . $ultimaCol . $fila);
        $worksheet->getPageMargins()->setTop(0.3);
        $worksheet->getPageMargins()->setRight(0.3);
        $worksheet->getPageMargins()->setLeft(0.3);
        $worksheet->getPageMargins()->setBottom(0.3);
        $worksheet->getPageSetup()->setFitToPage(false);
        $worksheet->getPageSetup()->setScale(70);
        $worksheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 7);

        // =============================================
        // DESCARGAR
        // =============================================
        $nombreArchivo = 'Liquidaciones_Sucursal_' . date('Ymd_His', strtotime($fechaStr)) . '.xls';

        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xls($spreadsheet);
        $writer->save('php://output');
        exit();
    }
}