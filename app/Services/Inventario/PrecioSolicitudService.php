<?php

namespace App\Services\Inventario;

use App\Models\Gestion\Inventario\PrecioBitacora;
use App\Models\Gestion\Inventario\PrecioSolicitud;
use App\Models\Gestion\Inventario\PrecioSolicitudDetalle;
use App\Models\Gestion\Inventario\PrecioSolicitudVoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class PrecioSolicitudService
{
    /**
     * Crea una solicitud de cambio de precio.
     */
    public function crearSolicitud(
        int $clienteId,
        int $sucursalId,
        int $idProductoVenta,
        int $operadorId,
        array $cambios,
        ?string $motivo = null,
        ?string $observacion = null,
        ?string $fechaVigencia = null // 🔥 NUEVO PARÁMETRO
    ): PrecioSolicitud {
        if (empty($cambios)) {
            throw new \InvalidArgumentException('Debe incluir al menos un cambio de precio.');
        }

        $todosAprobadores = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('producto_aprobacion_config')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->get();

        if ($todosAprobadores->isEmpty()) {
            throw new \RuntimeException('No hay aprobadores configurados para este cliente.');
        }

        $otrosAprobadores = $todosAprobadores->filter(fn($a) => (int) $a->IdOperador !== $operadorId);
        $aprobadores = $otrosAprobadores->isNotEmpty() ? $otrosAprobadores : $todosAprobadores;

        return DB::connection('mysql_gestion_comercial_alimentos')->transaction(function () use (
            $clienteId, $sucursalId, $idProductoVenta, $operadorId, $cambios,
            $motivo, $observacion, $aprobadores, $fechaVigencia
        ) {
            $solicitud = PrecioSolicitud::create([
                'IdCliente' => $clienteId,
                'IdSucursal' => $sucursalId,
                'IdProductoVenta' => $idProductoVenta,
                'IdOperadorSolicita' => $operadorId,
                'Estado' => PrecioSolicitud::ESTADO_PENDIENTE,
                'Motivo' => $motivo,
                'Observacion' => $observacion,
                'FechaVigencia' => $fechaVigencia ?? now()->toDateString(), // 🔥 Guardamos la fecha elegida
                'FechaSolicitud' => now(),
            ]);

            foreach ($cambios as $cambio) {
                PrecioSolicitudDetalle::create([
                    'IdSolicitud' => $solicitud->IdSolicitud,
                    'TipoPrecio' => $cambio['tipo'],
                    'IdSucursalAfectada' => $cambio['sucursal'] ?? null,
                    'IdIdentificadorAfectado' => $cambio['identificador'] ?? null,
                    'PrecioAnterior' => $cambio['anterior'] ?? 0,
                    'PrecioNuevo' => $cambio['nuevo'] ?? 0,
                    'Accion' => $cambio['accion'] ?? 'ACTUALIZAR',
                ]);
            }

            foreach ($aprobadores as $a) {
                DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('inventario_precio_solicitud_voto')
                    ->insert([
                        'IdSolicitud' => $solicitud->IdSolicitud,
                        'IdOperadorAprobador' => $a->IdOperador,
                        'Estado' => 'pendiente',
                        'FechaVoto' => null,
                        'Comentario' => null,
                    ]);
            }

            return $solicitud->fresh('detalles', 'votos');
        });
    }

    /**
     * Registra un voto (aprobar o rechazar).
     */
    public function votar(int $idVoto, int $operadorId, string $estado, ?string $comentario = null): PrecioSolicitud
    {
        $voto = PrecioSolicitudVoto::where('IdVoto', $idVoto)
            ->where('IdOperadorAprobador', $operadorId)
            ->firstOrFail();

        if ($voto->Estado !== PrecioSolicitudVoto::ESTADO_PENDIENTE) {
            throw new \RuntimeException('Este voto ya fue registrado.');
        }

        return DB::connection('mysql_gestion_comercial_alimentos')->transaction(function () use ($voto, $operadorId, $estado, $comentario) {
            $voto->update([
                'Estado' => $estado,
                'Comentario' => $comentario,
                'FechaVoto' => now(),
            ]);

            $solicitud = PrecioSolicitud::with('votos', 'detalles')->findOrFail($voto->IdSolicitud);
            return $this->recalcularEstadoSolicitud($solicitud, $operadorId);
        });
    }

    /**
     * Cancela una solicitud pendiente.
     */
    public function cancelar(int $idSolicitud, int $operadorId): PrecioSolicitud
    {
        $solicitud = PrecioSolicitud::findOrFail($idSolicitud);

        if ((int) $solicitud->IdOperadorSolicita !== (int) $operadorId) {
            throw new \RuntimeException('Solo el solicitante puede cancelar esta solicitud.');
        }

        if ($solicitud->Estado !== PrecioSolicitud::ESTADO_PENDIENTE) {
            throw new \RuntimeException('Solo se pueden cancelar solicitudes pendientes.');
        }

        $solicitud->update([
            'Estado' => PrecioSolicitud::ESTADO_CANCELADA,
            'IdOperadorActualiza' => $operadorId,
            'FechaActualiza' => now(),
        ]);

        PrecioSolicitudVoto::where('IdSolicitud', $idSolicitud)
            ->where('Estado', PrecioSolicitudVoto::ESTADO_PENDIENTE)
            ->update([
                'Estado' => PrecioSolicitudVoto::ESTADO_RECHAZADO,
                'Comentario' => 'Cancelada por el solicitante',
                'FechaVoto' => now(),
            ]);

        return $solicitud;
    }

    /**
     * Aplica los precios a las tablas reales (usado cuando se cumple la fecha o por el cron).
     */
    public function aplicarCambios(PrecioSolicitud $solicitud, int $operadorAprueba): void
    {
        DB::connection('mysql_gestion_comercial_alimentos')->transaction(function () use ($solicitud, $operadorAprueba) {
            foreach ($solicitud->detalles as $detalle) {
                $this->aplicarLinea($solicitud, $detalle, $operadorAprueba);
            }
            
            $solicitud->update([
                'IdOperadorActualiza' => $operadorAprueba,
                'FechaActualiza' => now(),
            ]);
        });
    }

    /**
     * Aplica una línea específica (Base, Sucursal, Mayorista).
     */
    private function aplicarLinea(PrecioSolicitud $solicitud, PrecioSolicitudDetalle $detalle, int $operadorAprueba): void
    {
        $idProducto = $solicitud->IdProductoVenta;
        $nuevo = (float) $detalle->PrecioNuevo;
        $conn = DB::connection('mysql_gestion_comercial_alimentos');

        switch ($detalle->TipoPrecio) {
            case PrecioSolicitudDetalle::TIPO_BASE:
                $conn->table('inventario_relacion_ventainventario')
                    ->where('IdDetalleProducto', $idProducto)
                    ->update(['PrecioVenta' => $nuevo]);
                break;

            case PrecioSolicitudDetalle::TIPO_SUCURSAL:
                $idSuc = (int) $detalle->IdSucursalAfectada;
                $existe = $conn->table('inventario_relacion_ventainventario_preciosucursal')
                    ->where('IdProducto', $idProducto)->where('IdSucursal', $idSuc)->exists();

                if ($existe) {
                    $conn->table('inventario_relacion_ventainventario_preciosucursal')
                        ->where('IdProducto', $idProducto)->where('IdSucursal', $idSuc)
                        ->update(['Precio' => $nuevo]);
                } else {
                    $conn->table('inventario_relacion_ventainventario_preciosucursal')
                        ->insert([
                            'IdProducto' => $idProducto, 'IdSucursal' => $idSuc, 'Precio' => $nuevo,
                            'PrecioDiferenciadoA' => 'Sucursal', 'IdCliente' => $solicitud->IdCliente,
                            'IdOperadorInserta' => $operadorAprueba, 'FechaInserta' => now(),
                            'IdOperadorActualiza' => $operadorAprueba, 'FechaActualiza' => now(),
                        ]);
                }
                break;

            case PrecioSolicitudDetalle::TIPO_MAYORISTA:
                $idSuc = (int) $detalle->IdSucursalAfectada;
                $idIdent = (int) $detalle->IdIdentificadorAfectado;
                $existe = $conn->table('inventario_relacion_ventainventario_preciomayorista')
                    ->where('IdProducto', $idProducto)->where('IdSucursal', $idSuc)->where('IdIdentificador', $idIdent)->exists();

                if ($existe) {
                    $conn->table('inventario_relacion_ventainventario_preciomayorista')
                        ->where('IdProducto', $idProducto)->where('IdSucursal', $idSuc)->where('IdIdentificador', $idIdent)
                        ->update(['Precio' => $nuevo]);
                } else {
                    $conn->table('inventario_relacion_ventainventario_preciomayorista')
                        ->insert([
                            'IdProducto' => $idProducto, 'IdSucursal' => $idSuc, 'IdIdentificador' => $idIdent,
                            'Precio' => $nuevo, 'IdCliente' => $solicitud->IdCliente,
                            'IdOperadorInserta' => $operadorAprueba, 'FechaInserta' => now(),
                            'IdOperadorActualiza' => $operadorAprueba, 'FechaActualiza' => now(),
                        ]);
                }
                break;
        }

        // Guardar en Bitácora (historial)
        PrecioBitacora::create([
            'IdCliente' => $solicitud->IdCliente,
            'IdSucursal' => $solicitud->IdSucursal,
            'IdProductoVenta' => $idProducto,
            'TipoPrecio' => $detalle->TipoPrecio,
            'IdSucursalAfectada' => $detalle->IdSucursalAfectada,
            'IdIdentificadorAfectado' => $detalle->IdIdentificadorAfectado,
            'PrecioAnterior' => $detalle->PrecioAnterior,
            'PrecioNuevo' => $detalle->PrecioNuevo,
            'Accion' => $detalle->Accion,
            'IdSolicitud' => $solicitud->IdSolicitud,
            'IdOperadorSolicita' => $solicitud->IdOperadorSolicita,
            'IdOperadorAprueba' => $operadorAprueba,
            'FechaVigencia' => $solicitud->FechaVigencia, // 🔥 Guardamos la fecha de vigencia en la bitácora
            'FechaAplicado' => now(),
        ]);
    }

    /**
     * Verifica el estado de la solicitud y aplica si corresponde.
     */
    private function recalcularEstadoSolicitud(PrecioSolicitud $solicitud, int $operadorAprueba): PrecioSolicitud
    {
        $votos = $solicitud->votos;
        $rechazados = $votos->where('Estado', PrecioSolicitudVoto::ESTADO_RECHAZADO)->count();
        $pendientes = $votos->where('Estado', PrecioSolicitudVoto::ESTADO_PENDIENTE)->count();

        if ($rechazados > 0) {
            $solicitud->update([
                'Estado' => PrecioSolicitud::ESTADO_RECHAZADA,
                'IdOperadorActualiza' => $operadorAprueba,
                'FechaActualiza' => now(),
            ]);
            Log::info('❌ Solicitud de precio RECHAZADA', ['IdSolicitud' => $solicitud->IdSolicitud]);
            return $solicitud->fresh('votos', 'detalles');
        }

        if ($pendientes === 0) {
            $solicitud->update([
                'Estado' => PrecioSolicitud::ESTADO_APROBADA,
                'IdOperadorActualiza' => $operadorAprueba,
                'FechaActualiza' => now(),
            ]);

            // 🔥 VALIDACIÓN DE FECHA: ¿Es hoy, pasado o futuro?
            $hoy = Carbon::today();
            $fechaVigencia = Carbon::parse($solicitud->FechaVigencia);

            if ($fechaVigencia->lte($hoy)) {
                // Si la fecha de vigencia es hoy o en el pasado, se aplica DE INMEDIATO
                $this->aplicarCambios($solicitud->fresh('detalles'), $operadorAprueba);
                Log::info('✅ Solicitud APROBADA y aplicada en línea', ['IdSolicitud' => $solicitud->IdSolicitud]);
            } else {
                // Si la fecha es futura, solo se aprueba y queda esperando al cron
                Log::info('⏳ Solicitud APROBADA, esperando fecha de vigencia', [
                    'IdSolicitud' => $solicitud->IdSolicitud,
                    'Vigencia' => $solicitud->FechaVigencia
                ]);
            }

            return $solicitud->fresh('votos', 'detalles');
        }

        return $solicitud->fresh('votos', 'detalles');
    }

    /**
     * Obtiene los precios actuales de un producto.
     */
    public function getPreciosActuales(int $clienteId, int $idProducto): array
    {
        $conn = DB::connection('mysql_gestion_comercial_alimentos');

        $base = $conn->table('inventario_relacion_ventainventario')
            ->where('IdDetalleProducto', $idProducto)
            ->first(['IdDetalleProducto', 'Codigo', 'Detalle', 'PrecioVenta']);

        if (!$base) throw new \RuntimeException('Producto no encontrado.');

        $preciosSucursal = $conn->table('inventario_relacion_ventainventario_preciosucursal as ps')
            ->join('todos_cliente_sucursal as s', 'ps.IdSucursal', '=', 's.IdClienteSucursal')
            ->where('ps.IdProducto', $idProducto)->where('ps.IdCliente', $clienteId)
            ->get(['ps.IdPrecio', 'ps.IdSucursal', 'ps.Precio', 's.Nombre as sucursal_nombre', 's.NumeroSucursal as sucursal_numero']);

        $preciosMayorista = $conn->table('inventario_relacion_ventainventario_preciomayorista as pm')
            ->join('todos_cliente_sucursal as s', 'pm.IdSucursal', '=', 's.IdClienteSucursal')
            ->join('todos_identificador as i', 'pm.IdIdentificador', '=', 'i.IdIdentificador')
            ->where('pm.IdProducto', $idProducto)->where('pm.IdCliente', $clienteId)
            ->get(['pm.IdPrecioMayorista', 'pm.IdSucursal', 'pm.IdIdentificador', 'pm.Precio', 's.Nombre as sucursal_nombre', 's.NumeroSucursal as sucursal_numero', 'i.CI_NIT as comisionista_ci', 'i.Nombre as comisionista_nombre']);

        return [
            'producto' => $base,
            'precio_base' => (float) $base->PrecioVenta,
            'precios_sucursal' => $preciosSucursal,
            'precios_mayorista' => $preciosMayorista,
        ];
    }
}