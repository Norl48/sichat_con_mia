<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;
use App\Services\Ai\Agent\Contracts\AgentTool;
use App\Services\Knowledge\Contracts\KnowledgeSearch;

/**
 * Herramienta de conocimiento: busca en la ayuda del ERP (manuales .chm
 * indexados + resoluciones de consultores aprobadas) y devuelve los
 * fragmentos relevantes para que el modelo redacte la respuesta.
 *
 * NO depende de ninguna tabla ni servicio concreto: usa la interfaz
 * KnowledgeSearch. En Fase 1 resuelve contra MySQL local; en Fase 2 contra
 * el servicio central. La tool es la misma.
 *
 * El tenant (franquicia) se lee del payload del nodo ('tenant_id'); si no se
 * configura, usa 'global'. El modulo del ERP es opcional y lo puede pasar el
 * propio modelo si la duda es claramente de un area.
 */
final class BuscarEnAyudaTool implements AgentTool
{
    public function __construct(private readonly KnowledgeSearch $knowledge)
    {
    }

    public function name(): string
    {
        return 'buscar_en_ayuda';
    }

    public function description(): string
    {
        return 'Busca en la documentacion y ayuda del ERP Microsip para responder dudas '
            . 'de uso, configuracion o procedimientos (por ejemplo: como hacer una poliza, '
            . 'configurar un impuesto, generar un reporte). Usala SIEMPRE antes de responder '
            . 'una duda de como se usa el sistema; no inventes pasos. Si la ayuda no cubre la '
            . 'duda, dilo y considera pasar_a_humano.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'consulta' => [
                    'type' => 'string',
                    'description' => 'La duda del cliente en lenguaje natural, lo mas especifica posible.',
                ],
                'modulo' => [
                    'type' => 'string',
                    'description' => 'Modulo del ERP si es evidente (Contabilidad, Inventarios, '
                        . 'Ventas, Compras, Nomina, Bancos...). Omitelo si no estas seguro.',
                ],
            ],
            'required' => ['consulta'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(array $arguments, AgentContext $context): array
    {
        $consulta = trim((string) ($arguments['consulta'] ?? ''));
        if ($consulta === '') {
            return ['error' => 'Indica la duda a buscar en consulta.'];
        }

        $modulo = trim((string) ($arguments['modulo'] ?? '')) ?: null;
        $tenant = (string) ($context->nodePayload()['tenant_id'] ?? 'global');

        $hits = $this->knowledge->search($consulta, $tenant, 4, $modulo);

        if ($hits === []) {
            return [
                'encontrado' => false,
                'nota' => 'No hay informacion en la ayuda para esta duda. Considera pasar_a_humano.',
            ];
        }

        return [
            'encontrado' => true,
            'fragmentos' => array_map(static fn ($h) => $h->toArray(), $hits),
            'instruccion' => 'Responde SOLO con base en estos fragmentos. Si no alcanzan para '
                . 'resolver con certeza, dilo y ofrece pasar a un asesor humano.',
        ];
    }
}
