<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Operacion\Pedidos\ClientesMayoristas\PedidoClienteContrato;
use Carbon\Carbon;

class VencerContratosPedidosClientes extends Command
{
    protected $signature = 'contratos:vencer-pedidos-clientes';
    protected $description = 'Marca como VENCIDO los contratos PedidoClientes cuya FechaFin ya pasó';

    public function handle()
    {
        $hoy = Carbon::today();

        $vencidos = PedidoClienteContrato::where('Estado', PedidoClienteContrato::ESTADO_VIGENTE)
            ->whereDate('FechaFin', '<', $hoy)
            ->get();

        $contador = 0;

        foreach ($vencidos as $contrato) {
            $contrato->update([
                'Estado'         => PedidoClienteContrato::ESTADO_VENCIDO,
                'FechaActualiza' => now(),
            ]);
            $contador++;
        }

        $this->info("Se marcaron {$contador} contrato(s) como VENCIDO.");

        return self::SUCCESS;
    }
}