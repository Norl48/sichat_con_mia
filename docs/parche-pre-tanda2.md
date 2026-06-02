# Parche Pre-Tanda 2 — Ajustes al seeder de Tanda 1

Antes de entrar a Tanda 2 (panel CRUD), aplicamos dos correcciones al `SurveyTemplateLegacySeeder.php` basadas en el análisis post-aplicación:

1. **Backfill de `answered_at`**: hoy queda en `null` para registros viejos completados, lo que va a romper filtros del dashboard de Tanda 3.
2. **Idempotencia robusta**: hoy el seeder puede fallar con conflicto de PK si la tabla `survey_templates` ya tiene una fila con `id = 1` pero `slug` distinto (caso típico de ambientes con datos de prueba).

---

## Prompt P1 — Reescribir `SurveyTemplateLegacySeeder.php`

> En Sichat, reemplaza COMPLETO el contenido de `Backend/database/seeders/SurveyTemplateLegacySeeder.php` con la versión robusta:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace Database\Seeders;
>
> use Illuminate\Database\Seeder;
> use Illuminate\Support\Facades\DB;
>
> class SurveyTemplateLegacySeeder extends Seeder
> {
>     public function run(): void
>     {
>         // Guard 1: si el slug ya existe (idempotente), solo correr el backfill
>         // y salir. Esto permite re-ejecutar el seeder sin efectos secundarios.
>         $existing = DB::table('survey_templates')->where('slug', 'satisfaccion_legacy')->first();
>         if ($existing) {
>             $this->backfillRespuestas((int) $existing->id);
>             $this->command?->info("SurveyTemplateLegacySeeder: ya existe id={$existing->id}, solo backfill.");
>             return;
>         }
>
>         // Guard 2: si hay OTRA fila ocupando id=1 con slug distinto (por
>         // ejemplo, una plantilla de prueba), no forzamos id=1: insertamos
>         // sin id explicito (autoincrement) y usamos el id resultante.
>         $idOneOcupado = DB::table('survey_templates')->where('id', 1)->exists();
>
>         $configs = DB::table('configs')
>             ->whereIn('key', ['nameSurvey', 'lenguageSurvey', 'withImagen', 'imagenEncuesta'])
>             ->pluck('value', 'key');
>
>         $templateName = trim((string) $configs->get('nameSurvey', 'encuesta_sibot'));
>         $languageCode = trim((string) $configs->get('lenguageSurvey', 'es_MX'));
>         $withImage = in_array($configs->get('withImagen'), ['S', '1', 1, true], true);
>         $imageFilename = (string) $configs->get('imagenEncuesta', '');
>
>         $schema = [
>             ['key' => 'screen_0__0', 'text' => '¿Qué área te atendió?', 'type' => 'radio', 'options' => []],
>             ['key' => 'screen_1__0', 'text' => '¿Cómo calificarías la atención recibida?', 'type' => 'radio', 'options' => []],
>             ['key' => 'screen_2__0', 'text' => '¿El problema fue resuelto satisfactoriamente?', 'type' => 'radio', 'options' => []],
>             ['key' => 'screen_3__0', 'text' => '¿El tiempo de respuesta fue adecuado?', 'type' => 'check', 'options' => []],
>             ['key' => 'screen_4__0', 'text' => '¿Cómo calificarías la amabilidad y profesionalismo del agente?', 'type' => 'radio', 'options' => []],
>         ];
>
>         $row = [
>             'slug' => 'satisfaccion_legacy',
>             'name' => 'Encuesta de satisfacción (legacy)',
>             'description' => 'Plantilla original con 5 preguntas hardcodeadas. Migrada en Tanda 1.',
>             'template_name' => $templateName,
>             'language_code' => $languageCode,
>             'with_image' => $withImage,
>             'image_filename' => $imageFilename !== '' ? $imageFilename : null,
>             'questions_schema' => json_encode($schema),
>             'is_active' => true,
>             'created_at' => now(),
>             'updated_at' => now(),
>         ];
>
>         if (!$idOneOcupado) {
>             $row['id'] = 1;
>             $insertedId = 1;
>             DB::table('survey_templates')->insert($row);
>         } else {
>             // id=1 esta ocupado por otra plantilla: insertamos sin id forzado.
>             $this->command?->warn('SurveyTemplateLegacySeeder: id=1 ya ocupado por otro slug, se inserta con autoincrement.');
>             $insertedId = (int) DB::table('survey_templates')->insertGetId($row);
>         }
>
>         $this->backfillRespuestas($insertedId);
>         $this->command?->info("SurveyTemplateLegacySeeder: legacy creado con id={$insertedId}.");
>     }
>
>     /**
>      * Asigna survey_template_id a las respuestas viejas que no lo tienen, y
>      * para las contestadas (respuesta_encuesta no null) marca status=completed
>      * y answered_at=updated_at (mejor aproximacion al momento de respuesta;
>      * en el flujo legacy updated_at se tocaba al guardar la respuesta).
>      */
>     private function backfillRespuestas(int $templateId): void
>     {
>         // Asignar template a las que no lo tienen.
>         DB::table('respuestas_encuestas')
>             ->whereNull('survey_template_id')
>             ->update(['survey_template_id' => $templateId]);
>
>         // Marcar contestadas como completed + answered_at = updated_at.
>         // Solo tocamos las que aun estan en 'pending' (default) para no pisar
>         // un answered_at ya seteado por el codigo nuevo.
>         DB::table('respuestas_encuestas')
>             ->whereNotNull('respuesta_encuesta')
>             ->where('status', 'pending')
>             ->update([
>                 'status' => 'completed',
>                 'answered_at' => DB::raw('updated_at'),
>             ]);
>     }
> }
> ```
>
> Cambios respecto a la versión anterior:
>
> - **Guard de idempotencia robusto**: si ya existe la fila por slug, solo corre el backfill (no intenta insertar). Si id=1 está ocupado por otra plantilla, inserta con autoincrement en vez de fallar con conflicto de PK.
> - **Backfill de `answered_at`**: para registros viejos con `respuesta_encuesta` no null y `status='pending'` (los que el primer seeder dejó en pending pero ya tenían respuesta), se actualiza a `status='completed'` Y `answered_at=updated_at`.
> - **Idempotencia del backfill**: el segundo update solo toca los que están en `status='pending'`, para no pisar registros que ya fueron actualizados por el código nuevo en producción.

---

## Prompt P2 — Re-ejecutar el seeder

> En Sichat (Backend), corre:
>
> ```bash
> php artisan db:seed --class=Database\\Seeders\\SurveyTemplateLegacySeeder
> ```
>
> El seeder es idempotente: si ya se corrió antes, va a detectar la plantilla legacy existente y solo aplicará el backfill de `answered_at` a los registros viejos. Output esperado:
>
> ```
> SurveyTemplateLegacySeeder: ya existe id=1, solo backfill.
> ```
>
> (o `id=<otro>` si el guard de id=1 entró en juego).

---

## Prompt P3 — Verificación

> En `php artisan tinker`:
>
> ```php
> \App\Models\SurveyTemplate::count();                                              // ≥ 1
> \App\Models\SurveyTemplate::where('slug', 'satisfaccion_legacy')->exists();       // true
>
> // Verificar el backfill de answered_at
> \App\Models\RespuestaEncuesta::where('status', 'completed')->whereNull('answered_at')->count();  // 0
> \App\Models\RespuestaEncuesta::where('status', 'completed')->whereNotNull('answered_at')->count(); // = total completadas
>
> // Verificar que ningún registro viejo quedó sin template
> \App\Models\RespuestaEncuesta::whereNull('survey_template_id')->count();          // 0
>
> // Una muestra
> $r = \App\Models\RespuestaEncuesta::whereNotNull('respuesta_encuesta')->first();
> dump($r->answered_at, $r->updated_at);   // deben ser identicos o muy cercanos
> ```

---

Con esto cerramos formalmente la Tanda 1 (con tu análisis incorporado). Ya podemos pasar a Tanda 2.
