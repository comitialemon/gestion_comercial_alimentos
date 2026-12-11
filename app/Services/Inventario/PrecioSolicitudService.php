<?php

namespace App\Services\Inventario;

use App\Models\Gestion\Inventario\PrecioBitacora;
use App\Models\Gestion\Inventario\PrecioSolicitud;
use App\Models\Gestion\Inventario\PrecioSolicitudDetalle;
use App\Models\Gestion\Inventario\PrecioSolicitudVoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PrecioSolicitudService
{
    public function crearSolicitud(
        int $clienteId,
        int $sucursalId,
        int $idProductoVenta,
        int $operadorId,
        array $cambios,
        ?string $motivo = null,
        ?string $observacion = null
    ): PrecioSolicitud {
        if (empty($cambios)) {
            throw new \InvalidArgumentException('Debe incluir al menos un cambio de precio.');
        }

        // 🔥 TRAER APROBADORES DIRECTO DE LA TABLA
        $todosAprobadores = DB::connection('mysql_gestion_comercial_alimentos')
            ->table('producto_aprobacion_config')
            ->where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 0)
            ->get();

        if ($todosAprobadores->isEmpty()) {
            throw new \RuntimeException('No hay aprobadores configurados para este cliente.');
        }

        // Excluir al solicitante SOLO SI hay otros aprobadores
        $otrosAprobadores = $todosAprobadores->filter(fn($a) => (int) $a->IdOperador !== $operadorId);
        $aprobadores = $otrosAprobadores->isNotEmpty() ? $otrosAprobadores : $todosAprobadores;

        return DB::connection('mysql_gestion_comercial_alimentos')->transaction(function () use (
            $clienteId, $sucursalId, $idProductoVenta, $operadorId, $cambios,
            $motivo, $observacion, $aprobadores
        ) {
            $solicitud = PrecioSolicitud::create([
                'IdCliente' => $clienteId,
                'IdSucursal' => $sucursalId,
                'IdProductoVenta' => $idProductoVenta,
                'IdOperadorSolicita' => $operadorId,
                'Estado' => PrecioSolicitud::ESTADO_PENDIENTE,
                'Motivo' => $motivo,
                'Observacion' => $observacion,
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

            // 🔥 CREAR LOS VOTOS PENDIENTES SIEMPRE (INCLUSO SI ES EL MISMO)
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

            Log::info('📝 Solicitud de precio creada y pendiente de aprobación', [
                'IdSolicitud' => $solicitud->IdSolicitud,
                'Producto' => $idProductoVenta,
                'Aprobadores' => $aprobadores->count(),
            ]);

            return $solicitud->fresh('detalles', 'votos');
        });
    }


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

            $solicitud = PrecioSolicitud::with('votos', 'detalles')
                ->findOrFail($voto->IdSolicitud);

            return $this->recalcularEstadoSolicitud($solicitud, $operadorId);
        });
    }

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

    private function aplicarCambios(PrecioSolicitud $solicitud, int $operadorAprueba): void
    {
        foreach ($solicitud->detalles as $detalle) {
            $this->aplicarLinea($solicitud, $detalle, $operadorAprueba);
        }
    }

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
                    ->where('IdProducto', $idProducto)
                    ->where('IdSucursal', $idSuc)
                    ->exists();

                if ($existe) {
                    $conn->table('inventario_relacion_ventainventario_preciosucursal')
                        ->where('IdProducto', $idProducto)
                        ->where('IdSucursal', $idSuc)
                        ->update(['Precio' => $nuevo]);
                } else {
                    $conn->table('inventario_relacion_ventainventario_preciosucursal')
                        ->insert([
                            'IdProducto' => $idProducto,
                            'IdSucursal' => $idSuc,
                            'Precio' => $nuevo,
                            'PrecioDiferenciadoA' => 'Sucursal',
                            'IdCliente' => $solicitud->IdCliente,
                            'IdOperadorInserta' => $operadorAprueba,
                            'FechaInserta' => now(),
                            'IdOperadorActualiza' => $operadorAprueba,
                            'FechaActualiza' => now(),
                        ]);
                }
                break;

            case PrecioSolicitudDetalle::TIPO_MAYORISTA:
                $idSuc = (int) $detalle->IdSucursalAfectada;
                $idIdent = (int) $detalle->IdIdentificadorAfectado;
                $existe = $conn->table('inventario_relacion_ventainventario_preciomayorista')
                    ->where('IdProducto', $idProducto)
                    ->where('IdSucursal', $idSuc)
                    ->where('IdIdentificador', $idIdent)
                    ->exists();

                if ($existe) {
                    $conn->table('inventario_relacion_ventainventario_preciomayorista')
                        ->where('IdProducto', $idProducto)
                        ->where('IdSucursal', $idSuc)
                        ->where('IdIdentificador', $idIdent)
                        ->update(['Precio' => $nuevo]);
                } else {
                    $conn->table('inventario_relacion_ventainventario_preciomayorista')
                        ->insert([
                            'IdProducto' => $idProducto,
                            'IdSucursal' => $idSuc,
                            'IdIdentificador' => $idIdent,
                            'Precio' => $nuevo,
                            'IdCliente' => $solicitud->IdCliente,
                            'IdOperadorInserta' => $operadorAprueba,
                            'FechaInserta' => now(),
                            'IdOperadorActualiza' => $operadorAprueba,
                            'FechaActualiza' => now(),
                        ]);
                }
                break;
        }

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
            'FechaAplicado' => now(),
        ]);
    }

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
            $this->aplicarCambios($solicitud->fresh('detalles'), $operadorAprueba);
            Log::info('✅ Solicitud de precio APROBADA y aplicada', ['IdSolicitud' => $solicitud->IdSolicitud]);
            return $solicitud->fresh('votos', 'detalles');
        }

        return $solicitud->fresh('votos', 'detalles');
    }

    public function getPreciosActuales(int $clienteId, int $idProducto): array
    {
        $conn = DB::connection('mysql_gestion_comercial_alimentos');

        $base = $conn->table('inventario_relacion_ventainventario')
            ->where('IdDetalleProducto', $idProducto)
            ->first(['IdDetalleProducto', 'Codigo', 'Detalle', 'PrecioVenta']);

        if (!$base) {
            throw new \RuntimeException('Producto no encontrado.');
        }

        $preciosSucursal = $conn->table('inventario_relacion_ventainventario_preciosucursal as ps')
            ->join('todos_cliente_sucursal as s', 'ps.IdSucursal', '=', 's.IdClienteSucursal')
            ->where('ps.IdProducto', $idProducto)
            ->where('ps.IdCliente', $clienteId)
            ->get([
                'ps.IdPrecio',
                'ps.IdSucursal',
                'ps.Precio',
                's.Nombre as sucursal_nombre',
                's.NumeroSucursal as sucursal_numero',
            ]);

        $preciosMayorista = $conn->table('inventario_relacion_ventainventario_preciomayorista as pm')
            ->join('todos_cliente_sucursal as s', 'pm.IdSucursal', '=', 's.IdClienteSucursal')
            ->join('todos_identificador as i', 'pm.IdIdentificador', '=', 'i.IdIdentificador')
            ->where('pm.IdProducto', $idProducto)
            ->where('pm.IdCliente', $clienteId)
            ->get([
                'pm.IdPrecioMayorista',
                'pm.IdSucursal',
                'pm.IdIdentificador',
                'pm.Precio',
                's.Nombre as sucursal_nombre',
                's.NumeroSucursal as sucursal_numero',
                'i.CI_NIT as comisionista_ci',
                'i.Nombre as comisionista_nombre',
            ]);

        return [
            'producto' => $base,
            'precio_base' => (float) $base->PrecioVenta,
            'precios_sucursal' => $preciosSucursal,
            'precios_mayorista' => $preciosMayorista,
        ];
    }
}