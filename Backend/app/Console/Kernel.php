<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
        $schedule->command('campaigns:send-pending')->everyMinute();

        $schedule->command('cleanup:simulation-contacts --hours=24')
            ->daily()->at('03:00')->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/cleanup-sim.log'));

        // Cierra los carritos del panel admin que el cliente nunca respondio.
        $schedule->command('cart-orders:expire-pending --hours=24')
            ->daily()->at('03:10')->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/cart-orders-expire.log'));

        // Sincronizacion incremental de Microsip cada N minutos.
        // Apagado por default (config('microsip.sync.enabled')); el usuario lo
        // enciende con MICROSIP_SYNC_ENABLED=true cuando confirme que funciona.
        if (config('microsip.sync.enabled')) {
            $interval = (int) config('microsip.sync.interval_minutes', 15);
            $schedule->command('microsip:sync')
                ->cron("*/{$interval} * * * *")
                ->withoutOverlapping(20)
                ->onOneServer()
                ->runInBackground()
                ->appendOutputTo(storage_path('logs/microsip-sync.log'));
        }

        // Expira solicitudes de autorizacion Microsip que llevan mas de N minutos sin respuesta.
        $schedule->command('microsip:expire-authorizations')
            ->everyMinute()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/microsip-expire.log'));

        // Reintento automatico de documentos pendientes/error en Microsip.
        if (config('microsip.retry.enabled')) {
            $retryInterval = (int) config('microsip.retry.interval_minutes', 10);
            $schedule->command('microsip:reenviar-pendientes')
                ->cron("*/{$retryInterval} * * * *")
                ->withoutOverlapping(15)
                ->onOneServer()
                ->runInBackground()
                ->appendOutputTo(storage_path('logs/microsip-retry.log'));
        }
    }

    protected $commands = [
        \App\Console\Commands\SendPendingCampaigns::class,
        \App\Console\Commands\MicrosipSyncCommand::class,
    ];
    

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
