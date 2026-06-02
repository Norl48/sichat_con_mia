<?php

namespace Tests\Unit;

use App\Services\Ai\Agent\AgentContext;
use App\Services\Ai\Agent\AgentToolRegistry;
use App\Services\Ai\Agent\Contracts\AgentTool;
use PHPUnit\Framework\TestCase;

/**
 * Fase 0 del agente IA: el registro construye el payload `tools` en formato
 * OpenAI/DeepSeek y resuelve por nombre. Test puro (PHPUnit\TestCase): sin
 * DB ni contenedor, igual que el resto de tests del proyecto.
 */
class AgentToolRegistryTest extends TestCase
{
    private function fakeTool(string $name): AgentTool
    {
        return new class($name) implements AgentTool {
            public function __construct(private string $toolName) {}

            public function name(): string
            {
                return $this->toolName;
            }

            public function description(): string
            {
                return 'desc de ' . $this->toolName;
            }

            public function parameters(): array
            {
                return ['type' => 'object', 'properties' => [], 'required' => []];
            }

            public function execute(array $arguments, AgentContext $context): array
            {
                return ['ok' => true, 'tool' => $this->toolName];
            }
        };
    }

    public function test_get_devuelve_null_si_no_existe(): void
    {
        $registry = new AgentToolRegistry();

        $this->assertNull($registry->get('inexistente'));
        $this->assertFalse($registry->has('inexistente'));
    }

    public function test_definitions_arma_formato_openai(): void
    {
        $registry = new AgentToolRegistry();
        $registry->register($this->fakeTool('buscar_articulo'));

        $defs = $registry->definitions();

        $this->assertCount(1, $defs);
        $this->assertSame('function', $defs[0]['type']);
        $this->assertSame('buscar_articulo', $defs[0]['function']['name']);
        $this->assertSame('desc de buscar_articulo', $defs[0]['function']['description']);
        $this->assertSame(
            ['type' => 'object', 'properties' => [], 'required' => []],
            $defs[0]['function']['parameters'],
        );
    }

    public function test_definitions_filtra_por_habilitadas(): void
    {
        $registry = new AgentToolRegistry();
        $registry->register($this->fakeTool('buscar_articulo'));
        $registry->register($this->fakeTool('consultar_stock'));
        $registry->register($this->fakeTool('crear_pedido'));

        $defs = $registry->definitions(['buscar_articulo', 'consultar_stock']);

        $names = array_map(fn ($d) => $d['function']['name'], $defs);
        $this->assertSame(['buscar_articulo', 'consultar_stock'], $names);
    }

    public function test_get_resuelve_la_herramienta_registrada(): void
    {
        $registry = new AgentToolRegistry();
        $tool = $this->fakeTool('consultar_stock');
        $registry->register($tool);

        $this->assertTrue($registry->has('consultar_stock'));
        $this->assertSame($tool, $registry->get('consultar_stock'));
    }
}
