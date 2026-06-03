<?php
declare(strict_types=1);

namespace App\Models\Knowledge;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string $source
 * @property string $status
 * @property string|null $module
 * @property string|null $source_file
 * @property string|null $title
 * @property string|null $source_path
 * @property string $content
 * @property int $tokens
 * @property array<int, float>|null $embedding
 * @property string|null $embedding_model
 * @property string|null $content_hash
 */
class KnowledgeChunk extends Model
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_CONSULTOR = 'consultor';

    public const STATUS_APROBADO = 'aprobado';
    public const STATUS_PENDIENTE = 'pendiente';

    public const TENANT_GLOBAL = 'global';

    protected $table = 'knowledge_chunks';

    protected $fillable = [
        'tenant_id', 'source', 'status', 'module', 'source_file',
        'title', 'source_path', 'content', 'tokens',
        'embedding', 'embedding_model', 'content_hash',
    ];

    protected $casts = [
        'embedding' => 'array',
        'tokens' => 'integer',
    ];
}
