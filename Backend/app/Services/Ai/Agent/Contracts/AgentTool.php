<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Contracts;

use App\Services\Ai\Agent\AgentContext;

/**
 * Una herramienta que el agente IA puede invocar (function calling).
 *
 * Las implementaciones envuelven capacidades reales (ej. el connector
 * Microsip) y devuelven datos serializables. No mandan mensajes ni ramifican
 * el flujo: eso lo decide el loop del agente con la respuesta del modelo.
 */
interface AgentTool
{
    /**
     * Nombre estable (snake_case) que el modelo usa para invocarla.
     */
    public function name(): string;

    /**
     * Descripcion para el modelo: que hace y cuando usarla.
     */
    public function description(): string;

    /**
     * JSON Schema (objeto) de los argumentos que recibe la herramienta.
     *
     * @return array<string, mixed>
     */
    public function parameters(): array;

    /**
     * Ejecuta la herramienta. El resultado se serializa y se devuelve al
     * modelo como mensaje role=tool.
     *
     * @param array<string, mixed> $arguments argumentos ya decodificados
     * @return array<string, mixed>
     */
    public function execute(array $arguments, AgentContext $context): array;
}
