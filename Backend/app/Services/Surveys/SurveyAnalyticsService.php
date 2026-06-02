<?php
declare(strict_types=1);

namespace App\Services\Surveys;

use App\Models\RespuestaEncuesta;
use App\Models\SurveyTemplate;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SurveyAnalyticsService
{
    /**
     * Devuelve el payload completo del dashboard para una plantilla.
     *
     * @param array $filters {from?: string|null, to?: string|null, user_id?: int|null}
     */
    public function buildDashboard(SurveyTemplate $template, array $filters): array
    {
        [$from, $to] = $this->normalizeRange($filters);
        $userId     = $filters['user_id']     ?? null;
        $botPhoneId = $filters['bot_phone_id'] ?? null;

        $base = RespuestaEncuesta::where('survey_template_id', $template->id)
            ->whereBetween('created_at', [$from, $to])
            ->when($userId,     fn ($q) => $q->where('id_usuario',   $userId))
            ->when($botPhoneId, fn ($q) => $q->where('bot_phone_id', $botPhoneId));

        $sentCount      = (clone $base)->count();
        $completed      = (clone $base)->where('status', RespuestaEncuesta::STATUS_COMPLETED)->get();
        $completedCount = $completed->count();
        $completionRate = $sentCount > 0 ? round(($completedCount / $sentCount) * 100, 1) : 0.0;

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to'   => $to->toDateString(),
                'days' => $from->diffInDays($to) + 1,
            ],
            'kpis' => [
                'sent'            => $sentCount,
                'completed'       => $completedCount,
                'pending'         => max(0, $sentCount - $completedCount),
                'completion_rate' => $completionRate,
            ],
            'nps'       => $this->buildNps($template, $completed),
            'trend'     => $this->buildTrend($completed, $from, $to),
            'questions' => $this->buildQuestionsBreakdown($template, $completed),
        ];
    }

    /**
     * Tendencia diaria de respuestas completadas en el rango.
     *
     * @return array<int, array{date: string, count: int}>
     */
    private function buildTrend(Collection $completed, Carbon $from, Carbon $to): array
    {
        $byDay = [];
        foreach ($completed as $r) {
            $day = ($r->answered_at ?? $r->created_at)->toDateString();
            $byDay[$day] = ($byDay[$day] ?? 0) + 1;
        }

        // Rellenar dias sin respuestas con 0
        $result = [];
        $cursor = $from->copy()->startOfDay();
        $end    = $to->copy()->startOfDay();
        while ($cursor <= $end) {
            $day      = $cursor->toDateString();
            $result[] = ['date' => $day, 'count' => $byDay[$day] ?? 0];
            $cursor->addDay();
        }
        return $result;
    }

    /**
     * Por cada pregunta del schema, agrupa las respuestas y devuelve breakdowns
     * listos para graficar.
     *
     * @return array<int, array{key:string, text:string, type:string, breakdown?:array, samples?:array, total:int}>
     */
    private function buildQuestionsBreakdown(SurveyTemplate $template, Collection $completed): array
    {
        $schema = $template->questions_schema ?? [];
        $result = [];

        foreach ($schema as $q) {
            $key = $q['key'] ?? null;
            if ($key === null) continue;

            $type  = $q['type'] ?? 'text';
            $entry = [
                'key'   => $key,
                'text'  => $q['text'] ?? $key,
                'type'  => $type,
                'total' => 0,
            ];

            // Recolectar todos los valores para esta pregunta
            $values = [];
            foreach ($completed as $r) {
                $decoded = $this->decodeResponse($r->respuesta_encuesta);
                if (!isset($decoded[$key])) continue;

                if ($type === 'check' && is_array($decoded[$key])) {
                    foreach ($decoded[$key] as $v) {
                        $values[] = SurveyValueCleaner::clean($v);
                    }
                } else {
                    $values[] = SurveyValueCleaner::clean($decoded[$key]);
                }
            }

            $values         = array_values(array_filter($values, fn ($v) => $v !== ''));
            $entry['total'] = count($values);

            if (in_array($type, ['radio', 'check', 'rating'], true)) {
                // Agrupar por clave normalizada (minusculas + sin acentos).
                // El label canonico es: la opcion del schema si coincide,
                // o la primera variante vista en los datos.
                $grouped   = []; // normalized_key => count
                $canonical = []; // normalized_key => label para mostrar
                foreach ($values as $v) {
                    $norm = SurveyValueCleaner::normalize($v);
                    $grouped[$norm] = ($grouped[$norm] ?? 0) + 1;
                    if (!isset($canonical[$norm])) {
                        $canonical[$norm] = $v;
                    }
                }

                // Reconstruir $counts con el label canonico como clave.
                $counts = [];
                foreach ($grouped as $norm => $c) {
                    $counts[$canonical[$norm]] = $c;
                }
                arsort($counts);

                // Si hay options definidas en el schema, ordenarlas por ellas y
                // agrupar variantes que normalicen igual a la opcion del schema.
                if (!empty($q['options']) && is_array($q['options'])) {
                    $ordered = [];
                    foreach ($q['options'] as $opt) {
                        $normOpt = SurveyValueCleaner::normalize((string) $opt);
                        $sum = 0;
                        foreach ($grouped as $norm => $c) {
                            if ($norm === $normOpt) {
                                $sum += $c;
                            }
                        }
                        $ordered[(string) $opt] = $sum;
                    }
                    // Valores presentes en datos que no tienen opcion en el schema
                    foreach ($grouped as $norm => $c) {
                        $matchesOption = false;
                        foreach ($q['options'] as $opt) {
                            if (SurveyValueCleaner::normalize((string) $opt) === $norm) {
                                $matchesOption = true;
                                break;
                            }
                        }
                        if (!$matchesOption) {
                            $ordered[$canonical[$norm]] = $c;
                        }
                    }
                    $counts = $ordered;
                }
                $entry['breakdown'] = $counts;
            } else {
                // text / number: hasta 10 muestras
                $entry['samples'] = array_slice($values, 0, 10);
                if ($type === 'number') {
                    $nums = array_map('floatval', array_filter($values, fn ($v) => is_numeric($v)));
                    if (!empty($nums)) {
                        $entry['stats'] = [
                            'avg' => round(array_sum($nums) / count($nums), 2),
                            'min' => min($nums),
                            'max' => max($nums),
                        ];
                    }
                }
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * La columna respuesta_encuesta tiene doble json_encode (bug historico).
     * Devuelve un array asociativo de la respuesta.
     */
    private function decodeResponse(?string $raw): array
    {
        if ($raw === null || $raw === '') return [];
        $first = json_decode($raw, true);
        if (is_string($first)) {
            $second = json_decode($first, true);
            return is_array($second) ? $second : [];
        }
        return is_array($first) ? $first : [];
    }

    /**
     * Si el schema tiene una pregunta con is_nps:true, calcula el NPS sobre
     * las respuestas validas (numericos 0-10). Promotores 9-10, pasivos 7-8,
     * detractores 0-6. NPS = %promotores - %detractores.
     *
     * Si hay mas de una pregunta NPS se usa la primera (soft warning en UI).
     * Si no hay ninguna devuelve enabled:false.
     */
    private function buildNps(SurveyTemplate $template, Collection $completed): array
    {
        $npsQuestion = null;
        foreach ($template->questions_schema ?? [] as $q) {
            if (!empty($q['is_nps'])) {
                $npsQuestion = $q;
                break;
            }
        }

        if ($npsQuestion === null) {
            return ['enabled' => false];
        }

        $key = $npsQuestion['key'] ?? null;
        if ($key === null) {
            return ['enabled' => false];
        }

        $promoters  = 0;
        $passives   = 0;
        $detractors = 0;

        foreach ($completed as $r) {
            $decoded = $this->decodeResponse($r->respuesta_encuesta);
            if (!isset($decoded[$key])) continue;

            $raw     = is_array($decoded[$key]) ? ($decoded[$key][0] ?? '') : $decoded[$key];
            $cleaned = SurveyValueCleaner::clean($raw);

            if (!is_numeric($cleaned)) continue;
            $n = (int) $cleaned;
            if ($n < 0 || $n > 10) continue;

            if ($n >= 9) {
                $promoters++;
            } elseif ($n >= 7) {
                $passives++;
            } else {
                $detractors++;
            }
        }

        $total = $promoters + $passives + $detractors;
        $score = $total > 0 ? (int) round((($promoters - $detractors) / $total) * 100) : 0;

        return [
            'enabled'       => true,
            'question_key'  => $key,
            'question_text' => $npsQuestion['text'] ?? $key,
            'score'         => $score,
            'promoters'     => $promoters,
            'passives'      => $passives,
            'detractors'    => $detractors,
            'total'         => $total,
        ];
    }

    /**
     * Normaliza el rango de fechas. Default: ultimos 30 dias.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function normalizeRange(array $filters): array
    {
        $to   = !empty($filters['to'])   ? Carbon::parse($filters['to'])->endOfDay()     : Carbon::today()->endOfDay();
        $from = !empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from > $to) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }
        return [$from, $to];
    }
}
