<?php

namespace App\Http\Controllers\Operacion\Pedidos\ClientesMayoristas;

use App\Http\Controllers\Controller;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContrato;
use App\Models\Operacion\Pedidos\ClientesMayoristas\OperadorPedidoCliente;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PedidoClienteContratoController extends Controller
{
    public function index(Request $request)
    {
        $clienteId = session('cliente_id');

        if (!$clienteId) {
            return redirect()->route('contexto.index')
                ->with('error', 'Debes seleccionar una empresa primero');
        }

        $query = PedidoClienteContrato::porCliente($clienteId)
            ->with(['identificador'])
            ->orderByDesc('IdContrato');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('identificador', function ($q) use ($search) {
                $q->where('Nombre', 'like', "%{$search}%")
                  ->orWhere('CI_NIT', 'like', "%{$search}%");
            });
        }

        if ($request->filled('estado') && $request->estado !== '') {
            $query->where('Estado', $request->estado);
        }

        $contratos = $query->paginate(20)->withQueryString();

        // Operadores PedidoClientes de esta empresa (para crear contrato)
        $operadoresAsignados = OperadorPedidoCliente::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->with(['operador.identificador', 'asignacion.sucursal'])
            ->get()
            ->map(function ($opc) {
                $operador = $opc->operador;
                if (!$operador) return null;

                return [
                    'IdOperadorPedidoCliente' => $opc->IdOperadorPedidoCliente,
                    'IdOperador'              => $operador->IdOperador,
                    'IdIdentificador'         => $operador->IdIdentificador,
                    'Nombre'                  => $operador->identificador?->Nombre ?? 'Sin nombre',
                    'CI_NIT'                  => $operador->identificador?->CI_NIT ?? '',
                    'Iniciales'               => $operador->Iniciales,
                    'NombreAcceso'            => $operador->NombreAcceso,
                    'Sucursal'                => $opc->asignacion?->sucursal?->Nombre ?? '-',
                ];
            })
            ->filter()
            ->unique('IdIdentificador')
            ->values();

        return Inertia::render('Operacion/ClientesMayoristas/Contratos/Index', [
            'contratos'           => $contratos,
            'operadoresAsignados' => $operadoresAsignados,
            'filtros'             => [
                'search' => $request->search,
                'estado' => $request->estado,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');

        if (!$clienteId) {
            return response()->json([
                'success' => false,
                'message' => 'Debes seleccionar una empresa primero'
            ], 422);
        }

        $request->validate([
            'IdIdentificador' => 'required|integer|exists:todos_identificador,IdIdentificador',
            'FechaInicio'     => 'required|date',
            'FechaFin'        => 'required|date|after_or_equal:FechaInicio',
            'NumeroContrato'  => 'nullable|string|max:50',
            'Observaciones'   => 'nullable|string',
        ]);

        $tieneOperadorCliente = OperadorPedidoCliente::where('IdCliente', $clienteId)
            ->where('ActivoInactivo', 1)
            ->whereHas('operador', function ($q) use ($request) {
                $q->where('IdIdentificador', $request->IdIdentificador);
            })
            ->exists();

        if (!$tieneOperadorCliente) {
            return response()->json([
                'success' => false,
                'message' => 'Esta persona no tiene un Operador PedidoClientes asignado a esta empresa.'
            ], 422);
        }

        $vigente = PedidoClienteContrato::vigenteActual($clienteId, (int) $request->IdIdentificador);

        if ($vigente) {
            return response()->json([
                'success' => false,
                'message' => "Esta persona ya tiene un contrato vigente hasta el {$vigente->FechaFin->format('d/m/Y')}. Cancélalo o espera a que venza antes de crear otro.",
                'contrato_vigente' => [
                    'IdContrato'  => $vigente->IdContrato,
                    'FechaInicio' => $vigente->FechaInicio->format('Y-m-d'),
                    'FechaFin'    => $vigente->FechaFin->format('Y-m-d'),
                ],
            ], 422);
        }

        try {
            DB::beginTransaction();

            PedidoClienteContrato::vencerVigentesAnteriores(
                $clienteId,
                (int) $request->IdIdentificador,
                $operadorId
            );

            $contrato = PedidoClienteContrato::create([
                'IdCliente'         => $clienteId,
                'IdIdentificador'   => (int) $request->IdIdentificador,
                'NumeroContrato'    => $request->NumeroContrato,
                'FechaInicio'       => $request->FechaInicio,
                'FechaFin'          => $request->FechaFin,
                'Estado'            => PedidoClienteContrato::ESTADO_VIGENTE,
                'Observaciones'     => $request->Observaciones,
                'IdOperadorInserta' => $operadorId,
                'FechaInserta'      => now(),
            ]);

            DB::commit();

            return response()->json([
                'success'  => true,
                'message'  => 'Contrato creado correctamente.',
                'contrato' => $contrato->load('identificador'),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al crear contrato: ' . $e->getMessage(), ['request' => $request->all()]);
            return response()->json([
                'success' => false,
                'message' => 'Error al crear contrato: ' . $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');

        $contrato = PedidoClienteContrato::porCliente($clienteId)->findOrFail($id);

        if ($contrato->Estado === PedidoClienteContrato::ESTADO_CANCELADO) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede editar un contrato cancelado.'
            ], 422);
        }

        $request->validate([
            'FechaInicio'    => 'required|date',
            'FechaFin'       => 'required|date|after_or_equal:FechaInicio',
            'NumeroContrato' => 'nullable|string|max:50',
            'Observaciones'  => 'nullable|string',
        ]);

        try {
            $contrato->update([
                'FechaInicio'         => $request->FechaInicio,
                'FechaFin'            => $request->FechaFin,
                'NumeroContrato'      => $request->NumeroContrato,
                'Observaciones'       => $request->Observaciones,
                'IdOperadorActualiza' => $operadorId,
                'FechaActualiza'      => now(),
            ]);

            return response()->json([
                'success'  => true,
                'message'  => 'Contrato actualizado correctamente.',
                'contrato' => $contrato->fresh()->load('identificador'),
            ]);

        } catch (\Exception $e) {
            Log::error('Error al actualizar contrato: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar contrato: ' . $e->getMessage()
            ], 500);
        }
    }

    public function cancelar(Request $request, $id)
    {
        $clienteId  = session('cliente_id');
        $operadorId = session('operador_id');

        $request->validate([
            'MotivoCancelacion' => 'required|string|min:5|max:500',
        ], [
            'MotivoCancelacion.required' => 'Debes indicar el motivo de la cancelación.',
            'MotivoCancelacion.min'      => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        $contrato = PedidoClienteContrato::porCliente($clienteId)->findOrFail($id);

        if ($contrato->Estado === PedidoClienteContrato::ESTADO_CANCELADO) {
            return response()->json([
                'success' => false,
                'message' => 'El contrato ya está cancelado.'
            ], 422);
        }

        if ($contrato->Estado === PedidoClienteContrato::ESTADO_VENCIDO) {
            return response()->json([
                'success' => false,
                'message' => 'El contrato ya está vencido, no se puede cancelar.'
            ], 422);
        }

        try {
            $contrato->update([
                'Estado'              => PedidoClienteContrato::ESTADO_CANCELADO,
                'MotivoCancelacion'   => $request->MotivoCancelacion,
                'FechaCancelacion'    => now(),
                'IdOperadorActualiza' => $operadorId,
                'FechaActualiza'      => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Contrato cancelado correctamente.',
            ]);

        } catch (\Exception $e) {
            Log::error('Error al cancelar contrato: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al cancelar contrato: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show($id)
    {
        $clienteId = session('cliente_id');

        $contrato = PedidoClienteContrato::porCliente($clienteId)
            ->with(['identificador'])
            ->findOrFail($id);

        return response()->json([
            'success'  => true,
            'contrato' => $contrato,
        ]);
    }
}