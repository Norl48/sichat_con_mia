<?php
declare(strict_types=1);

namespace App\Services\Knowledge\Contracts;

/**
 * Un fragmento devuelto por la busqueda, con su score de similitud.
 * Serializable para entregarlo al modelo como resultado de tool.
 */
final class KnowledgeHit
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $content,
        public readonly ?string $module,
        public readonly ?string $sourceFile,
        public readonly float $score,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'titulo' => $this->title,
            'contenido' => $this->content,
            'modulo' => $this->module,
            'fuente' => $this->sourceFile,
            'relevancia' => round($this->score, 4),
        ];
    }
}
