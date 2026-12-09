<?php

namespace App\Services\Inventario;

use App\Models\Gestion\Inventario\ProductoHorneadoMovimiento;
use App\Models\Gestion\Inventario\ProductoHorneadoStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;

class HorneadoService
{
    /**
     * SUMAR horneados (producción). Atómico con lock.
     */
    public function hornear(
        int $clienteId,
        int $sucursalId,
        int $idProductoVendible,
        float $unidades,
        int $operadorId,
        string $glosa = 'Producción de horneados',
        int $idDocumento = 0
    ): array {
        if ($unidades <= 0) {
            throw new \InvalidArgumentException('Las unidades a hornear deben ser mayores a 0.');
        }

        return DB::connection('mysql_gestion_comercial_alimentos')->transaction(function () use (
            $clienteId, $sucursalId, $idProductoVendible, $unidades, $operadorId, $glosa, $idDocumento
        ) {
            $stock = $this->lockStock($clienteId, $sucursalId, $idProductoVendible);
            $nuevoSaldo = (float) $stock->CantidadDisponible + $unidades;

            DB::connection('mysql_gestion_comercial_alimentos')
                ->table('inventario_producto_horneado_stock')
                ->where('IdStockHorneado', $stock->IdStockHorneado)
                ->update([
                    'CantidadDisponible' => $nuevoSaldo,
                    'FechaActualiza' => Carbon::now('America/La_Paz'),
                    'IdOperadorActualiza' => $operadorId,
                ]);

            $this->registrarMovimiento(
                $clienteId, $sucursalId, $idProductoVendible,
                'PRODUCCION', $unidades, $nuevoSaldo,
                $idDocumento, $glosa, $operadorId
            );

            Log::info('🔥 Horneado sumado', [
                'producto_vendible' => $idProductoVendible,
                'unidades' => $unidades,
                'nuevo_saldo' => $nuevoSaldo,
            ]);

            return ['saldo' => $nuevoSaldo, 'sumado' => $unidades];
        });
    }

    /**
     * RESTAR por venta. Atómico con lock. Lanza excepción si no alcanza.
     * Acepta un array [idProductoVendible => unidades] para aplicar todo o nada.
     */
    public function descontarPorVenta(
        int $clienteId,
        int $sucursalId,
        array $productosVendidos, // [idProductoVendible => cantidad]
        int $ventaId,
        int $operadorId,
        string $glosaBase = 'Venta'
    ): void {
        if (empty($productosVendidos)) return;

        DB::connection('mysql_gestion_comercial_alimentos')->transaction(function () use (
            $clienteId, $sucursalId, $productosVendidos, $ventaId, $operadorId, $glosaBase
        ) {
            // 1) Bloquear TODAS las filas involucradas en orden ascendente (evita deadlocks)
            $ids = array_keys($productosVendidos);
            sort($ids);

            $stocks = [];
            foreach ($ids as $idProducto) {
                $stocks[$idProducto] = $this->lockStock($clienteId, $sucursalId, $idProducto);
            }

            // 2) Validar todo antes de tocar nada
            foreach ($productosVendidos as $idProducto => $cantidad) {
                $cantidad = (float) $cantidad;
                if ($cantidad <= 0) continue;
                $disponible = (float) $stocks[$idProducto]->CantidadDisponible;
                if ($disponible < $cantidad) {
                    $nombre = DB::connection('mysql_gestion_comercial_alimentos')
                        ->table('inventario_relacion_ventainventario')
                        ->where('IdDetalleProducto', $idProducto)
                        ->value('Detalle') ?? "Producto #{$idProducto}";
                    throw new \RuntimeException(
                        "Stock insuficiente de '{$nombre}': disponible {$disponible}, requerido {$cantidad}."
                    );
                }
            }

            // 3) Aplicar descuentos + movimientos
            foreach ($productosVendidos as $idProducto => $cantidad) {
                $cantidad = (float) $cantidad;
                if ($cantidad <= 0) continue;

                $nuevoSaldo = (float) $stocks[$idProducto]->CantidadDisponible - $cantidad;

                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_producto_horneado_stock')
                    ->where('IdStockHorneado', $stocks[$idProducto]->IdStockHorneado)
                    ->update([
                        'CantidadDisponible' => $nuevoSaldo,
                        'FechaActualiza' => Carbon::now('America/La_Paz'),
                        'IdOperadorActualiza' => $operadorId,
                    ]);

                $this->registrarMovimiento(
                    $clienteId, $sucursalId, $idProducto,
                    'VENTA', -$cantidad, $nuevoSaldo,
                    $ventaId, "{$glosaBase} #{$ventaId}", $operadorId
                );
            }
        });
    }

    /**
     * LOCK: SELECT ... FOR UPDATE. Crea fila con 0 si no existe (evita race en el INSERT).
     */
    private function lockStock(int $clienteId, int $sucursalId, int $idProductoVendible): object
    {
        $conn = DB::connection('mysql_gestion_comercial_alimentos');

        $stock = $conn->table('inventario_producto_horneado_stock')
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdProductoVendible', $idProductoVendible)
            ->lockForUpdate()
            ->first();

        if ($stock) return $stock;

        // No existe → crear con 0 usando INSERT IGNORE (seguro bajo concurrencia por UNIQUE)
        $conn->table('inventario_producto_horneado_stock')->insertOrIgnore([
            'IdCliente' => $clienteId,
            'IdSucursal' => $sucursalId,
            'IdProductoVendible' => $idProductoVendible,
            'CantidadDisponible' => 0,
            'FechaActualiza' => Carbon::now('America/La_Paz'),
            'IdOperadorActualiza' => 0,
        ]);

        // Re-leer con lock
        return $conn->table('inventario_producto_horneado_stock')
            ->where('IdCliente', $clienteId)
            ->where('IdSucursal', $sucursalId)
            ->where('IdProductoVendible', $idProductoVendible)
            ->lockForUpdate()
            ->first();
    }

    private function registrarMovimiento(
        int $clienteId, int $sucursalId, int $idProductoVendible,
        string $tipo, float $unidades, float $saldo,
        int $idDocumento, string $glosa, int $operadorId
    ): void {
        $fecha = Carbon::now('America/La_Paz');
        $idFecha = $this->obtenerIdFecha($fecha->toDateString());

        ProductoHorneadoMovimiento::create([
            'IdCliente' => $clienteId,
            'IdSucursal' => $sucursalId,
            'IdProductoVendible' => $idProductoVendible,
            'Tipo' => $tipo,
            'Unidades' => $unidades,
            'SaldoResultante' => $saldo,
            'IdDocumento' => $idDocumento,
            'Glosa' => $glosa,
            'IdFecha' => $idFecha,
            'FechaHora' => $fecha,
            'IdOperador' => $operadorId,
        ]);
    }

    private function obtenerIdFecha(string $fecha): int
    {
        $conn = DB::connection('mysql_gestion_comercial_alimentos');
        $id = $conn->table('todos_fecha')->where('Fecha', $fecha)->value('IdFecha');
        if ($id) return $id;
        return $conn->table('todos_fecha')->insertGetId([
            'Fecha' => $fecha,
            'ActivoInactivo' => 1,
            'CierreSucursal' => 0,
            'CierrePermanente' => 0,
        ]);
    }
}