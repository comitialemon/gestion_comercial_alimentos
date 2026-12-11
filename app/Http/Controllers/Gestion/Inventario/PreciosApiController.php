<?php

namespace App\Http\Controllers\Gestion\Inventario;

use App\Http\Controllers\Controller;
use App\Models\Gestion\Inventario\PrecioSolicitud;
use App\Models\Gestion\Inventario\PrecioSolicitudVoto;
use App\Services\Inventario\PrecioSolicitudService;
use Illuminate\Http\Request;

class PreciosApiController extends Controller
{
    protected PrecioSolicitudService $service;

    public function __construct(PrecioSolicitudService $service)
    {
        $this->service = $service;
    }

    /**
     * GET: precios actuales de un producto.
     */
    public function getPrecios($idProducto)
    {
        try {
            $data = $this->service->getPreciosActuales(
                (int) session('cliente_id'),
                (int) $idProducto
            );
            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * GET: solicitudes pendientes del aprobador actual (para la campanita).
     */
    public function pendientesAprobador()
    {
        $operadorId = (int) session('operador_id');

        $solicitudes = PrecioSolicitud::whereHas('votos', function ($q) use ($operadorId) {
                $q->where('IdOperadorAprobador', $operadorId)
                ->where('Estado', 'pendiente');
            })
            ->with([
                'producto',
                'detalles.sucursalAfectada',
                'detalles.comisionistaAfectado',
                'votos' => function ($q) use ($operadorId) {
                    $q->where('IdOperadorAprobador', $operadorId);
                },
            ])
            ->orderByDesc('FechaSolicitud')
            ->limit(20)
            ->get()
            ->map(function ($s) {
                $op = \DB::connection('mysql_gestion_comercial_alimentos')
                    ->table('todos_operador as o')
                    ->join('todos_identificador as i', 'o.IdIdentificador', '=', 'i.IdIdentificador')
                    ->where('o.IdOperador', $s->IdOperadorSolicita)
                    ->first(['i.Nombre as nombre']);

                return [
                    'IdSolicitud' => $s->IdSolicitud,
                    'IdVoto' => $s->votos->first()?->IdVoto,   // 🔥 ESTO ES CLAVE
                    'producto' => $s->producto,
                    'detalles' => $s->detalles->map(fn($d) => [
                        'IdSolicitudDetalle' => $d->IdSolicitudDetalle,
                        'TipoPrecio' => $d->TipoPrecio,
                        'PrecioAnterior' => (float) $d->PrecioAnterior,
                        'PrecioNuevo' => (float) $d->PrecioNuevo,
                        'Accion' => $d->Accion,
                        'sucursal_nombre' => $d->sucursalAfectada?->Nombre,
                        'comisionista_nombre' => $d->comisionistaAfectado?->Nombre,
                    ]),
                    'solicitante' => $op->nombre ?? 'Desconocido',
                    'FechaSolicitud' => $s->FechaSolicitud,
                ];
            });

        return response()->json($solicitudes);
    }
    public function buscarComisionistas(Request $request)
    {
        $term = $request->get('q', '');
        
        $query = \DB::connection('mysql_gestion_comercial_alimentos')
            ->table('todos_identificador');

        if (!empty($term)) {
            $query->where(function($q) use ($term) {
                $q->where('Nombre', 'like', "%{$term}%")
                ->orWhere('CI_NIT', 'like', "%{$term}%");
            });
        }

        $resultados = $query->orderBy('Nombre')
            ->limit(50) // Traemos solo los primeros 50 resultados
            ->get(['IdIdentificador as id', 'CI_NIT as ci', 'Nombre as nombre']);

        return response()->json($resultados);
    }
}