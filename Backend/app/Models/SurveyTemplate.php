<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurveyTemplate extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'description',
        'template_name',
        'language_code',
        'with_image',
        'image_filename',
        'questions_schema',
        'is_active',
    ];

    protected $casts = [
        'with_image'       => 'boolean',
        'is_active'        => 'boolean',
        'questions_schema' => 'array',
    ];

    public function respuestas(): HasMany
    {
        return $this->hasMany(RespuestaEncuesta::class, 'survey_template_id');
    }

    /**
     * Devuelve la pregunta cuya 'key' coincide, o null.
     * Se usa para mapear cada llave del response_json al texto + tipo + opciones.
     */
    public function findQuestion(string $key): ?array
    {
        foreach ($this->questions_schema ?? [] as $q) {
            if (($q['key'] ?? null) === $key) {
                return $q;
            }
        }
        return null;
    }
}
