<?php
declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SurveyTemplateLegacySeeder extends Seeder
{
    public function run(): void
    {
        // Guard 1: si el slug ya existe (idempotente), solo correr el backfill
        // y salir. Esto permite re-ejecutar el seeder sin efectos secundarios.
        $existing = DB::table('survey_templates')->where('slug', 'satisfaccion_legacy')->first();
        if ($existing) {
            $this->backfillRespuestas((int) $existing->id);
            $this->command?->info("SurveyTemplateLegacySeeder: ya existe id={$existing->id}, solo backfill.");
            return;
        }

        // Guard 2: si hay OTRA fila ocupando id=1 con slug distinto (por
        // ejemplo, una plantilla de prueba), no forzamos id=1: insertamos
        // sin id explicito (autoincrement) y usamos el id resultante.
        $idOneOcupado = DB::table('survey_templates')->where('id', 1)->exists();

        $configs = DB::table('configs')
            ->whereIn('key', ['nameSurvey', 'lenguageSurvey', 'withImagen', 'imagenEncuesta'])
            ->pluck('value', 'key');

        $templateName  = trim((string) $configs->get('nameSurvey', 'encuesta_sibot'));
        $languageCode  = trim((string) $configs->get('lenguageSurvey', 'es_MX'));
        $withImage     = in_array($configs->get('withImagen'), ['S', '1', 1, true], true);
        $imageFilename = (string) $configs->get('imagenEncuesta', '');

        $schema = [
            ['key' => 'screen_0__0', 'text' => '¿Qué área te atendió?', 'type' => 'radio', 'options' => []],
            ['key' => 'screen_1__0', 'text' => '¿Cómo calificarías la atención recibida?', 'type' => 'radio', 'options' => []],
            ['key' => 'screen_2__0', 'text' => '¿El problema fue resuelto satisfactoriamente?', 'type' => 'radio', 'options' => []],
            ['key' => 'screen_3__0', 'text' => '¿El tiempo de respuesta fue adecuado?', 'type' => 'check', 'options' => []],
            ['key' => 'screen_4__0', 'text' => '¿Cómo calificarías la amabilidad y profesionalismo del agente?', 'type' => 'radio', 'options' => []],
        ];

        $row = [
            'slug'             => 'satisfaccion_legacy',
            'name'             => 'Encuesta de satisfacción (legacy)',
            'description'      => 'Plantilla original con 5 preguntas hardcodeadas. Migrada en Tanda 1.',
            'template_name'    => $templateName,
            'language_code'    => $languageCode,
            'with_image'       => $withImage,
            'image_filename'   => $imageFilename !== '' ? $imageFilename : null,
            'questions_schema' => json_encode($schema),
            'is_active'        => true,
            'created_at'       => now(),
            'updated_at'       => now(),
        ];

        if (!$idOneOcupado) {
            $row['id'] = 1;
            $insertedId = 1;
            DB::table('survey_templates')->insert($row);
        } else {
            // id=1 esta ocupado por otra plantilla: insertamos sin id forzado.
            $this->command?->warn('SurveyTemplateLegacySeeder: id=1 ya ocupado por otro slug, se inserta con autoincrement.');
            $insertedId = (int) DB::table('survey_templates')->insertGetId($row);
        }

        $this->backfillRespuestas($insertedId);
        $this->command?->info("SurveyTemplateLegacySeeder: legacy creado con id={$insertedId}.");
    }

    /**
     * Asigna survey_template_id a las respuestas viejas que no lo tienen, y
     * para las contestadas (respuesta_encuesta no null) marca status=completed
     * y answered_at=updated_at (mejor aproximacion al momento de respuesta).
     */
    private function backfillRespuestas(int $templateId): void
    {
        DB::table('respuestas_encuestas')
            ->whereNull('survey_template_id')
            ->update(['survey_template_id' => $templateId]);

        // Solo toca los que aun estan en 'pending' para no pisar un
        // answered_at ya seteado por el codigo nuevo en produccion.
        DB::table('respuestas_encuestas')
            ->whereNotNull('respuesta_encuesta')
            ->where('status', 'pending')
            ->update([
                'status'      => 'completed',
                'answered_at' => DB::raw('updated_at'),
            ]);
    }
}
