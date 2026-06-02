<?php

namespace App\Providers;

use App\Services\Microsip\Live\MicrosipCatalogService;
use App\Services\Microsip\Live\MicrosipClienteService;
use App\Services\Microsip\Live\MicrosipPriceService;
use App\Services\Microsip\Connector\MicrosipConnectorClient;
use App\Services\Microsip\MicrosipBotClient;
use App\Services\Microsip\Sync\ArticulosSync;
use App\Services\Microsip\Sync\ClavesArticulosSync;
use App\Services\Microsip\Sync\GruposLineasSync;
use App\Services\Microsip\Sync\LineasArticulosSync;
use App\Services\Microsip\Sync\PrecioListaSync;
use App\Services\Microsip\Sync\PreciosEmpresaSync;
use Illuminate\Support\ServiceProvider;

class MicrosipServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/microsip.php', 'microsip');

        $this->app->singleton(MicrosipBotClient::class, fn () => MicrosipBotClient::fromConfig());
        $this->app->singleton(MicrosipConnectorClient::class, fn () => MicrosipConnectorClient::fromConfig());

        // Servicios en vivo
        $this->app->singleton(MicrosipCatalogService::class);
        $this->app->singleton(MicrosipPriceService::class);
        $this->app->singleton(MicrosipClienteService::class);

        // Servicios de sync
        $this->app->singleton(GruposLineasSync::class);
        $this->app->singleton(LineasArticulosSync::class);
        $this->app->singleton(ArticulosSync::class);
        $this->app->singleton(ClavesArticulosSync::class);
        $this->app->singleton(PreciosEmpresaSync::class);
        $this->app->singleton(PrecioListaSync::class);
    }

    public function boot(): void
    {
        // El registro del scheduler vive en Console\Kernel; aqui solo dejamos
        // la config publicable por si el usuario quiere customizarla.
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/microsip.php' => config_path('microsip.php'),
            ], 'microsip-config');
        }
    }
}
