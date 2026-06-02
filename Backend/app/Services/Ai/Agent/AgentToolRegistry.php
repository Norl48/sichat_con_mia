<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent;

use App\Services\Ai\Agent\Contracts\AgentTool;

/**
 * Registro de herramientas disponibles para el agente. Construye el array
 * `tools` en formato OpenAI/DeepSeek y resuelve una herramienta por nombre
 * al recibir un tool_call.
 */
final class AgentToolRegistry
{
    /**
     * @var array<string, AgentTool>
     */
    private array $tools = [];

    public function register(AgentTool $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    public function get(string $name): ?AgentTool
    {
        return $this->tools[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * Definiciones para el payload de DeepSeek. Si $only no es null, solo
     * incluye esas herramientas (las habilitadas en el nodo).
     *
     * @param array<int, string>|null $only
     * @return array<int, array<string, mixed>>
     */
    public function definitions(?array $only = null): array
    {
        $definitions = [];

        foreach ($this->tools as $name => $tool) {
            if ($only !== null && !in_array($name, $only, true)) {
                continue;
            }

            $definitions[] = [
                'type' => 'function',
                'function' => [
                    'name' => $tool->name(),
                    'description' => $tool->description(),
                    'parameters' => $tool->parameters(),
                ],
            ];
        }

        return $definitions;
    }
}
