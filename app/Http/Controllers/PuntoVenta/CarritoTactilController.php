<?php

namespace App\Http\Controllers\PuntoVenta;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class CarritoTactilController extends Controller
{
    public function index()
    {
        $modoMesa = session('venta_tactil_modo') === 'mesa';
        $ventaId = session('venta_tactil_id');
        $mesaId = session('venta_tactil_mesa_id');

        return Inertia::render('PuntoVenta/CarritoTactil', [
            'modoMesa' => $modoMesa,
            'ventaId' => $ventaId,
            'mesaId' => $mesaId,
        ]);
    }
}