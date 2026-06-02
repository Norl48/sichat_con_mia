<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Helpers\ApiResponse;
use App\Http\Requests\Admin\SurveyTemplate\StoreSurveyTemplateRequest;
use App\Http\Requests\Admin\SurveyTemplate\UpdateSurveyTemplateRequest;
use App\Models\SurveyTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SurveyTemplateController extends Controller
{
    /**
     * Listado para el catalogo del nodo Encuesta (Tanda 1) y para el panel
     * CRUD (Tanda 2). Acepta ?only_active=1 para filtrar solo activas.
     */
    public function index(Request $request): JsonResponse
    {
        $query = SurveyTemplate::query();
        if ($request->boolean('only_active', false)) {
            $query->where('is_active', true);
        }

        $templates = $query->orderBy('name')->get()->map(function (SurveyTemplate $t) {
            return [
                'id'                  => $t->id,
                'slug'                => $t->slug,
                'name'                => $t->name,
                'description'         => $t->description,
                'template_name'       => $t->template_name,
                'language_code'       => $t->language_code,
                'with_image'          => $t->with_image,
                'image_filename'      => $t->image_filename,
                'questions_schema'    => $t->questions_schema ?? [],
                'is_active'           => $t->is_active,
                'responses_total'     => $t->respuestas()->count(),
                'responses_completed' => $t->respuestas()->where('status', 'completed')->count(),
                'created_at'          => $t->created_at?->toIso8601String(),
                'updated_at'          => $t->updated_at?->toIso8601String(),
            ];
        });

        return ApiResponse::response('success', 'OK', $templates, 200);
    }

    public function show(SurveyTemplate $surveyTemplate): JsonResponse
    {
        return ApiResponse::response('success', 'OK', $surveyTemplate, 200);
    }

    public function store(StoreSurveyTemplateRequest $request): JsonResponse
    {
        $validated              = $request->validated();
        $validated['slug']      = $this->uniqueSlug($validated['slug'] ?? $validated['name']);
        $validated['is_active'] = $validated['is_active'] ?? true;

        $template = SurveyTemplate::create($validated);

        return ApiResponse::response('success', 'Plantilla creada', $template, 201);
    }

    public function update(UpdateSurveyTemplateRequest $request, SurveyTemplate $surveyTemplate): JsonResponse
    {
        $validated = $request->validated();

        // El slug del legacy queda fijo (referencia historica para los reportes).
        if ($surveyTemplate->slug === 'satisfaccion_legacy') {
            unset($validated['slug']);
        } elseif (isset($validated['slug']) && $validated['slug'] !== $surveyTemplate->slug) {
            $validated['slug'] = $this->uniqueSlug($validated['slug'], $surveyTemplate->id);
        }

        $surveyTemplate->update($validated);

        return ApiResponse::response('success', 'Plantilla actualizada', $surveyTemplate->fresh(), 200);
    }

    public function destroy(SurveyTemplate $surveyTemplate): JsonResponse
    {
        if ($surveyTemplate->slug === 'satisfaccion_legacy') {
            return ApiResponse::response('error', 'La plantilla legacy no se puede eliminar', [], 422);
        }

        if ($surveyTemplate->respuestas()->exists()) {
            return ApiResponse::response(
                'error',
                'No se puede eliminar: hay respuestas asociadas. Desactívala en su lugar.',
                [],
                422,
            );
        }

        $surveyTemplate->delete();

        return ApiResponse::response('success', 'Plantilla eliminada', [], 200);
    }

    public function toggleActive(SurveyTemplate $surveyTemplate): JsonResponse
    {
        $surveyTemplate->update(['is_active' => !$surveyTemplate->is_active]);

        return ApiResponse::response(
            'success',
            $surveyTemplate->is_active ? 'Plantilla activada' : 'Plantilla desactivada',
            $surveyTemplate->fresh(),
            200,
        );
    }

    /**
     * Garantiza unicidad del slug. Si esta tomado agrega -2, -3, etc.
     * Permite reusar el slug propio cuando se edita sin cambiarlo.
     */
    private function uniqueSlug(string $base, ?int $exceptId = null): string
    {
        $base = Str::slug($base);
        if ($base === '') {
            $base = 'plantilla';
        }
        $slug = $base;
        $i    = 2;
        while (
            SurveyTemplate::where('slug', $slug)
                ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
                ->exists()
        ) {
            $slug = "{$base}-{$i}";
            $i++;
        }
        return $slug;
    }

    /**
     * Payload del dashboard: KPIs, tendencia, breakdown por pregunta.
     */
    public function analytics(SurveyTemplate $surveyTemplate, Request $request, \App\Services\Surveys\SurveyAnalyticsService $service): JsonResponse
    {
        $filters = $request->validate([
            'from'         => 'nullable|date',
            'to'           => 'nullable|date',
            'user_id'      => 'nullable|integer|exists:users,id',
            'bot_phone_id' => 'nullable|integer|exists:bot_phone_numbers,id',
        ]);

        $data = $service->buildDashboard($surveyTemplate, $filters);
        return ApiResponse::response('success', 'OK', $data, 200);
    }

    /**
     * Listado paginado de respuestas individuales (para la tabla del dashboard).
     */
    public function responses(SurveyTemplate $surveyTemplate, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from'         => 'nullable|date',
            'to'           => 'nullable|date',
            'user_id'      => 'nullable|integer|exists:users,id',
            'bot_phone_id' => 'nullable|integer|exists:bot_phone_numbers,id',
            'status'       => 'nullable|string|in:pending,completed',
            'page'         => 'nullable|integer|min:1',
            'per_page'     => 'nullable|integer|min:1|max:100',
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = \App\Models\RespuestaEncuesta::with(['contacto:id,name,phone', 'usuario:id,name'])
            ->where('survey_template_id', $surveyTemplate->id)
            ->when(!empty($validated['from']), fn ($q) => $q->whereDate('created_at', '>=', $validated['from']))
            ->when(!empty($validated['to']),   fn ($q) => $q->whereDate('created_at', '<=', $validated['to']))
            ->when(!empty($validated['user_id']),      fn ($q) => $q->where('id_usuario',   $validated['user_id']))
            ->when(!empty($validated['bot_phone_id']), fn ($q) => $q->where('bot_phone_id', $validated['bot_phone_id']))
            ->when(!empty($validated['status']),       fn ($q) => $q->where('status',       $validated['status']))
            ->orderBy('created_at', 'desc');

        $paginated = $query->paginate($perPage);

        // Decodificar respuesta_encuesta (doble json_encode) para que el frontend
        // reciba un objeto, no un string anidado.
        $items = $paginated->getCollection()->map(function ($r) {
            $decoded = null;
            if ($r->respuesta_encuesta) {
                $first   = json_decode($r->respuesta_encuesta, true);
                $decoded = is_string($first) ? json_decode($first, true) : $first;
            }
            return [
                'id'          => $r->id,
                'status'      => $r->status,
                'flow_token'  => $r->flow_token,
                'contacto'    => $r->contacto ? ['id' => $r->contacto->id, 'name' => $r->contacto->name, 'phone' => $r->contacto->phone] : null,
                'usuario'     => $r->usuario  ? ['id' => $r->usuario->id,  'name' => $r->usuario->name]  : null,
                'response'    => $decoded ?: null,
                'created_at'  => $r->created_at?->toIso8601String(),
                'answered_at' => $r->answered_at?->toIso8601String(),
            ];
        });

        return ApiResponse::response('success', 'OK', [
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ],
        ], 200);
    }

    /**
     * Drill-down: lista de respuestas que contestaron un valor especifico a
     * una pregunta especifica. Filtra en PHP porque respuesta_encuesta tiene
     * doble json_encode (bug historico) y JSON_EXTRACT no funciona directo.
     * Limite duro de 100 resultados.
     */
    public function drilldown(SurveyTemplate $surveyTemplate, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from'         => 'nullable|date',
            'to'           => 'nullable|date',
            'user_id'      => 'nullable|integer|exists:users,id',
            'bot_phone_id' => 'nullable|integer|exists:bot_phone_numbers,id',
            'question_key' => 'required|string|max:60',
            'answer_value' => 'required|string|max:500',
        ]);

        $questionKey = $validated['question_key'];
        $targetValue = \App\Services\Surveys\SurveyValueCleaner::normalize($validated['answer_value']);

        $all = \App\Models\RespuestaEncuesta::with(['contacto:id,name,phone', 'usuario:id,name'])
            ->where('survey_template_id', $surveyTemplate->id)
            ->where('status', \App\Models\RespuestaEncuesta::STATUS_COMPLETED)
            ->whereNotNull('respuesta_encuesta')
            ->when(!empty($validated['from']),         fn ($q) => $q->whereDate('created_at', '>=', $validated['from']))
            ->when(!empty($validated['to']),           fn ($q) => $q->whereDate('created_at', '<=', $validated['to']))
            ->when(!empty($validated['user_id']),      fn ($q) => $q->where('id_usuario',   $validated['user_id']))
            ->when(!empty($validated['bot_phone_id']), fn ($q) => $q->where('bot_phone_id', $validated['bot_phone_id']))
            ->orderBy('created_at', 'desc')
            ->get();

        $matched      = [];
        $matchedCount = 0;
        $limit        = 100;

        foreach ($all as $r) {
            $decoded = $this->decodeResponseJson($r->respuesta_encuesta);
            if (!isset($decoded[$questionKey])) continue;

            $rawValue = $decoded[$questionKey];
            $matches  = false;

            if (is_array($rawValue)) {
                foreach ($rawValue as $v) {
                    if (\App\Services\Surveys\SurveyValueCleaner::normalize((string) $v) === $targetValue) {
                        $matches = true;
                        break;
                    }
                }
            } else {
                $matches = \App\Services\Surveys\SurveyValueCleaner::normalize((string) $rawValue) === $targetValue;
            }

            if ($matches) {
                $matchedCount++;
                if (count($matched) < $limit) {
                    $matched[] = [
                        'id'          => $r->id,
                        'contacto'    => $r->contacto ? ['id' => $r->contacto->id, 'name' => $r->contacto->name, 'phone' => $r->contacto->phone] : null,
                        'usuario'     => $r->usuario  ? ['id' => $r->usuario->id,  'name' => $r->usuario->name]  : null,
                        'answered_at' => $r->answered_at?->toIso8601String(),
                        'created_at'  => $r->created_at?->toIso8601String(),
                    ];
                }
            }
        }

        return ApiResponse::response('success', 'OK', [
            'data' => $matched,
            'meta' => [
                'total'     => $matchedCount,
                'returned'  => count($matched),
                'limit'     => $limit,
                'truncated' => $matchedCount > $limit,
            ],
        ], 200);
    }

    /**
     * Decodifica respuesta_encuesta tolerando el doble json_encode legacy.
     */
    private function decodeResponseJson(?string $raw): array
    {
        if ($raw === null || $raw === '') return [];
        $first = json_decode($raw, true);
        if (is_string($first)) {
            $second = json_decode($first, true);
            return is_array($second) ? $second : [];
        }
        return is_array($first) ? $first : [];
    }
}
