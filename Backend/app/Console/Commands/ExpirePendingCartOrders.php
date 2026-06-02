<?php

namespace App\Console\Commands;

use App\Models\CartOrder;
use Illuminate\Console\Command;

/**
 * Marca como expirados los carritos que el vendedor envio y el cliente nunca
 * respondio (siguen en 'pending' pasado N horas). No crea ni cancela pedidos:
 * solo cierra el carrito para que un boton apretado tarde no dispare nada
 * (procesarRespuesta ignora todo lo que no este 'pending').
 */
class ExpirePendingCartOrders extends Command
{
    protected $signature = 'cart-orders:expire-pending
                            {--hours=24 : Expirar carritos pending mas viejos que N horas}
                            {--dry-run : Solo mostrar lo que expiraria sin tocar nada}';

    protected $description = 'Marca como expirados los carritos pending sin respuesta del cliente';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subHours($hours);

        $query = CartOrder::where('status', CartOrder::STATUS_PENDING)
            ->where('created_at', '<', $cutoff);

        $count = $query->count();
        $this->info("Encontrados {$count} carritos pending creados antes de {$cutoff->toDateTimeString()}");

        if ($count === 0) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->table(
                ['ID', 'Contacto', 'Total', 'Created'],
                $query->take(10)->get(['id', 'contact_id', 'total', 'created_at'])->toArray()
            );
            $this->warn('Dry-run: no se expiro nada.');

            return self::SUCCESS;
        }

        $query->update(['status' => CartOrder::STATUS_EXPIRED]);
        $this->info("Expirados {$count} carritos pending.");

        return self::SUCCESS;
    }
}
