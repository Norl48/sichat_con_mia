<?php
declare(strict_types=1);

namespace App\Providers;

use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\Drivers\WebChatDriver;
use App\Services\Flow\Drivers\WhatsAppDriver;
use App\Services\Ai\DeepSeekClient;
use App\Services\Flow\FlowDispatcher;
use App\Services\Flow\FlowExecutionTracker;
use App\Services\Flow\FlowExecutor;
use App\Services\Flow\FlowInputInterpreter;
use App\Services\Flow\FlowIntegrationService;
use App\Services\Flow\FlowResolver;
use App\Services\Flow\FlowResumeService;
use App\Services\Flow\Handlers\AgentNodeHandler;
use App\Services\Flow\Handlers\MiaAgentNodeHandler;
use App\Services\Flow\Handlers\AiClassifyNodeHandler;
use App\Services\Flow\Handlers\AiCollectNodeHandler;
use App\Services\Flow\Handlers\AiMessageNodeHandler;
use App\Services\Flow\Handlers\AudioNodeHandler;
use App\Services\Flow\Handlers\CancelProcessNodeHandler;
use App\Services\Flow\Handlers\ConditionNodeHandler;
use App\Services\Flow\Handlers\DelayNodeHandler;
use App\Services\Flow\Handlers\DocumentNodeHandler;
use App\Services\Flow\Handlers\EndNodeHandler;
use App\Services\Flow\Handlers\HandoffHumanNodeHandler;
use App\Services\Flow\Handlers\ImageNodeHandler;
use App\Services\Flow\Handlers\InteractiveButtonsNodeHandler;
use App\Services\Flow\Handlers\InteractiveListNodeHandler;
use App\Services\Flow\Handlers\LocationRequestNodeHandler;
use App\Services\Flow\Handlers\MessageNodeHandler;
use App\Services\Flow\Handlers\Microsip\AgregarCarritoHandler;
use App\Services\Flow\Handlers\Microsip\ArticuloPickerHandler;
use App\Services\Flow\Handlers\Microsip\BuscarArticuloHandler;
use App\Services\Flow\Handlers\Microsip\CheckStockHandler;
use App\Services\Flow\Handlers\Microsip\CrearPedidoHandler;
use App\Services\Flow\Handlers\Microsip\IdentificarClienteHandler;
use App\Services\Flow\Handlers\Microsip\MicrosipMockHandler;
use App\Services\Flow\Handlers\Microsip\MostrarArticuloHandler;
use App\Services\Flow\Handlers\Microsip\QuitarCarritoHandler;
use App\Services\Flow\Handlers\Microsip\ShowCartHandler;
use App\Services\Flow\Handlers\Microsip\VaciarCarritoHandler;
use App\Services\Flow\Handlers\SendPaymentLinkNodeHandler;
use App\Services\Flow\Handlers\StartNodeHandler;
use App\Services\Flow\Handlers\SurveyNodeHandler;
use App\Services\Flow\Handlers\VideoNodeHandler;
use App\Services\Flow\Handlers\WaitInputNodeHandler;
use Illuminate\Support\ServiceProvider;

class FlowMakerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChannelDriverRegistry::class);
        $this->app->singleton(FlowIntegrationService::class);
        $this->app->singleton(FlowExecutionTracker::class);
        $this->app->singleton(FlowResolver::class);
        $this->app->singleton(FlowInputInterpreter::class);
        $this->app->singleton(FlowExecutor::class);
        $this->app->singleton(FlowDispatcher::class);
        $this->app->singleton(FlowResumeService::class);
        $this->app->bind(DeepSeekClient::class, fn () => DeepSeekClient::fromConfig());
    }

    public function boot(): void
    {
        $registry = $this->app->make(ChannelDriverRegistry::class);
        $registry->register($this->app->make(WhatsAppDriver::class));
        $registry->register($this->app->make(WebChatDriver::class));

        $integration = $this->app->make(FlowIntegrationService::class);

        $handlers = [
            StartNodeHandler::class,
            EndNodeHandler::class,
            MessageNodeHandler::class,
            ImageNodeHandler::class,
            VideoNodeHandler::class,
            AudioNodeHandler::class,
            DocumentNodeHandler::class,
            LocationRequestNodeHandler::class,
            InteractiveButtonsNodeHandler::class,
            InteractiveListNodeHandler::class,
            ConditionNodeHandler::class,
            WaitInputNodeHandler::class,
            DelayNodeHandler::class,
            HandoffHumanNodeHandler::class,
            CancelProcessNodeHandler::class,
            SendPaymentLinkNodeHandler::class,
            AiMessageNodeHandler::class,
            AiCollectNodeHandler::class,
            AiClassifyNodeHandler::class,
            AgentNodeHandler::class,
            MiaAgentNodeHandler::class,
            SurveyNodeHandler::class,
        ];

        foreach ($handlers as $handlerClass) {
            $integration->registerHandler($this->app->make($handlerClass));
        }

        // Handlers Microsip reales (Fase 1). En canal simulacion delegan al
        // MicrosipMockHandler; en WhatsApp pegan al connector real.
        $microsipHandlers = [
            IdentificarClienteHandler::class,
            BuscarArticuloHandler::class,
            ArticuloPickerHandler::class,
            MostrarArticuloHandler::class,
            AgregarCarritoHandler::class,
            ShowCartHandler::class,
            QuitarCarritoHandler::class,
            VaciarCarritoHandler::class,
            CheckStockHandler::class,
            CrearPedidoHandler::class,
        ];

        foreach ($microsipHandlers as $handlerClass) {
            $integration->registerHandler($this->app->make($handlerClass));
        }

        // Tipos sin handler real (Fase 2 / proximamente): se quedan en mock.
        $microsipTypes = [
            'microsip_articulo_picker',
            'microsip_buscar_articulo',
            'microsip_mostrar_articulo',
            'microsip_agregar_carrito',
            'microsip_show_cart',
            'microsip_identificar_cliente',
            'microsip_consulta_saldo',
            'microsip_check_stock',
            'microsip_crear_pedido',
            'microsip_crear_remision',
            'microsip_crear_factura',
            'microsip_venta_mostrador',
        ];

        foreach ($microsipTypes as $type) {
            if (!$integration->hasHandler($type)) {
                $integration->registerHandler(new MicrosipMockHandler(
                    $this->app->make(ChannelDriverRegistry::class),
                    $this->app->make(FlowExecutionTracker::class),
                    $type,
                ));
            }
        }
    }
}
