<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ReiniciarHorneadosDia extends Command
{
    protected $signature = 'horneados:reiniciar-dia';
    protected $description = 'Reinicia a 0 el stock de productos horneados al cambiar de día, registrando el movimiento en el historial';

    public function handle()
    {
        $hoy = Carbon::today('America/La_Paz')->toDateString();
        $ahora = Carbon::now('America/La_Paz');
        $idFecha = $this->obtenerIdFecha($hoy);

        $this->info("🔄 Reiniciando horneados del día {$hoy}...");

        $contador = 0;

        DB::connection('mysql_gestion_comercial_alimentos')->transaction(function () use ($hoy, $ahora, $idFecha, &$contador) {
            // 🔥 Traer TODAS las filas de stock con cantidad > 0 (todos los clientes, todas las sucursales)
            $stocks = DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_producto_horneado_stock')
                ->where('CantidadDisponible', '>', 0)
                ->lockForUpdate()
                ->get();

            foreach ($stocks as $stock) {
                $cantidadAnterior = (float) $stock->CantidadDisponible;

                // 1. Actualizar el stock a 0
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_producto_horneado_stock')
                    ->where('IdStockHorneado', $stock->IdStockHorneado)
                    ->update([
                        'CantidadDisponible' => 0,
                        'FechaActualiza' => $ahora,
                        'IdOperadorActualiza' => 0,
                    ]);

                // 2. Registrar el movimiento de reinicio
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_producto_horneado_movimiento')
                    ->insert([
                        'IdCliente' => $stock->IdCliente,
                        'IdSucursal' => $stock->IdSucursal,
                        'IdProductoVendible' => $stock->IdProductoVendible,
                        'Tipo' => 'REINICIO_DIA',
                        'Unidades' => -$cantidadAnterior, // negativo porque es salida
                        'SaldoResultante' => 0,
                        'IdDocumento' => 0,
                        'Glosa' => 'Reinicio automático por cambio de día',
                        'IdFecha' => $idFecha,
                        'FechaHora' => $ahora,
                        'IdOperador' => 0, // 0 = sistema
                    ]);

                $contador++;
            }
        });

        $this->info("✅ Reinicio completado. Productos reiniciados: {$contador}");

        Log::info('🔄 Reinicio diario de horneados ejecutado', [
            'fecha' => $hoy,
            'productos_reiniciados' => $contador,
        ]);

        return 0;
    }

    private function obtenerIdFecha(string $fecha): int
    {
        $conn = DB::connection('mysql_gestion_comercial_alimentos');
        $id = $conn->table('todos_fecha')->where('Fecha', $fecha)->value('IdFecha');

        if ($id) return (int) $id;

        return (int) $conn->table('todos_fecha')->insertGetId([
            'Fecha' => $fecha,
            'ActivoInactivo' => 1,
            'CierreSucursal' => 0,
            'CierrePermanente' => 0,
        ]);
    }
}