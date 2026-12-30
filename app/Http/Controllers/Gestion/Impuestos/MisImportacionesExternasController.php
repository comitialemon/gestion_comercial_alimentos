<?php

namespace App\Http\Controllers\Gestion\Impuestos;

use App\Http\Controllers\Controller;
use App\Services\Impuestos\VentaExternaReporteService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MisImportacionesExternasController extends Controller
{
    private function g() { return \DB::connection('mysql_gestion_comercial_alimentos'); }

    public function index()
    {
        $clienteId  = (int) session('cliente_id');
        $sucursalId = (int) session('cliente_sucursal_id');
        $operadorId = (int) session('operador_id');

        if (!$clienteId || !$sucursalId) {
            return redirect()->route('contexto.index')
                ->with('error', 'Debes seleccionar una empresa y sucursal primero');
        }

        $importaciones = $this->g()
            ->table('impuestos_ventas_externas_importacion as i')
            ->leftJoin('todos_turno as t', 't.IdTurno', '=', 'i.IdTurno')
            ->where('i.IdCliente', $clienteId)
            ->where('i.IdClienteSucursal', $sucursalId)
            ->where('i.IdOperadorImporta', $operadorId)
            ->groupBy('i.ArchivoOrigen', 'i.FechaImportacion', 'i.IdTurno', 't.Nombre')
            ->selectRaw('
                i.ArchivoOrigen as archivo,
                i.FechaImportacion as fecha_importacion,
                i.IdTurno as id_turno,
                t.Nombre as turno_nombre,
                COUNT(*) as total_registros,
                SUM(i.Cantidad) as total_unidades,
                SUM(i.PrecioNeto) as total_monto
            ')
            ->orderByDesc('i.FechaImportacion')
            ->limit(100)
            ->get()
            ->map(fn($r) => [
                'archivo'           => $r->archivo,
                'fecha_importacion' => $r->fecha_importacion,
                'id_turno'          => $r->id_turno ? (int) $r->id_turno : null,
                'turno_nombre'      => $r->turno_nombre,
                'total_registros'   => (int) $r->total_registros,
                'total_unidades'    => (float) $r->total_unidades,
                'total_monto'       => (float) $r->total_monto,
            ])
            ->values();

        return Inertia::render('Gestion/Impuestos/VentaExternaImportacion/MisImportacionesExternas', [
            'importaciones'  => $importaciones,
            'sucursalNombre' => session('cliente_sucursal_nombre'),
            'turnoNombre'    => session('turno_nombre'),
        ]);
    }

    public function descargarReciboPdf(Request $request, VentaExternaReporteService $service)
    {
        $service->generarReciboPdf([
            'archivo'           => $request->query('archivo'),
            'fecha_importacion' => $request->query('fecha_importacion'),
        ]);
    }

    public function descargarRevisionExcel(Request $request, VentaExternaReporteService $service)
    {
        $service->generarRevisionExcel([
            'archivo'           => $request->query('archivo'),
            'fecha_importacion' => $request->query('fecha_importacion'),
            'operador_id'       => (int) session('operador_id'), // 🔥 solo del operador actual
        ]);
    }
}