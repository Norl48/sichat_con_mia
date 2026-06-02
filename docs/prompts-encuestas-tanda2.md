# Tanda 2 — Panel CRUD de plantillas de encuesta

## Objetivo

Habilitar la creación/edición/eliminación de plantillas de encuesta desde el UI, para que el admin no dependa de seeders para agregar encuestas nuevas. Esta tanda construye sobre lo que dejó Tanda 1 (`survey_templates` ya existe con el template legacy id=1).

**Lo que entrega:**

- `SurveyTemplateController`: completa con `index`, `show`, `store`, `update`, `destroy`, `toggleActive`. El endpoint `index` ya creado en Tanda 1 se sustituye.
- `StoreSurveyTemplateRequest` y `UpdateSurveyTemplateRequest`: validación con FormRequest (patrón sichat).
- Vista nueva `Encuestas.vue` en `/encuestas`, con dos tabs internas: **Plantillas** (CRUD) y **Dashboard** (placeholder hasta Tanda 3). Se monta en el sidebar bajo un grupo nuevo `encuestas`.
- `SurveyTemplatesService.js`: cliente axios del CRUD.
- `SurveyTemplateDialog.vue`: dialog de crear/editar plantilla con editor de preguntas (key, text, type, options).
- Grupo `encuestas` en el sidebar del admin (`menuGroups` del `DashboardLayoutAdmin.vue`).

**Diseño consciente:**

- El listado del CRUD vive en una **tab** dentro de `/encuestas`, no en una ruta separada. La otra tab (Dashboard) se llena en Tanda 3.
- El editor de preguntas del dialog es genérico: soporta tipos `radio`, `check`, `rating`, `text`, `number`, y `options` para los que aplique. Esto es la pieza que en Tanda 1 quedó en el `questions_schema` y aquí se vuelve editable.
- La plantilla legacy (`slug='satisfaccion_legacy'`) NO se puede eliminar (validación en backend). Se puede editar para corregir typos, pero su slug queda fijo.

---

## Prompt 1 — `SurveyTemplateController` completo (sustituye al de Tanda 1)

> En Sichat, reemplaza COMPLETO el contenido de `Backend/app/Http/Controllers/Admin/SurveyTemplateController.php` con la versión CRUD completa. El método `index()` de Tanda 1 se mantiene pero ahora hay cinco más, y el `index` devuelve un payload más rico (con conteo de respuestas, útil para el listado).
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Http\Controllers\Admin;
>
> use App\Http\Controllers\Controller;
> use App\Http\Helpers\ApiResponse;
> use App\Http\Requests\Admin\SurveyTemplate\StoreSurveyTemplateRequest;
> use App\Http\Requests\Admin\SurveyTemplate\UpdateSurveyTemplateRequest;
> use App\Models\SurveyTemplate;
> use Illuminate\Http\JsonResponse;
> use Illuminate\Http\Request;
> use Illuminate\Support\Str;
>
> class SurveyTemplateController extends Controller
> {
>     /**
>      * Listado para el catalogo del nodo Encuesta (Tanda 1) y para el panel
>      * CRUD (Tanda 2). En el panel CRUD el frontend filtra por is_active si
>      * quiere ver solo activas.
>      */
>     public function index(Request $request): JsonResponse
>     {
>         $query = SurveyTemplate::query();
>         if ($request->boolean('only_active', false)) {
>             $query->where('is_active', true);
>         }
>
>         $templates = $query->orderBy('name')->get()->map(function (SurveyTemplate $t) {
>             return [
>                 'id' => $t->id,
>                 'slug' => $t->slug,
>                 'name' => $t->name,
>                 'description' => $t->description,
>                 'template_name' => $t->template_name,
>                 'language_code' => $t->language_code,
>                 'with_image' => $t->with_image,
>                 'image_filename' => $t->image_filename,
>                 'questions_schema' => $t->questions_schema ?? [],
>                 'is_active' => $t->is_active,
>                 'responses_total' => $t->respuestas()->count(),
>                 'responses_completed' => $t->respuestas()->where('status', 'completed')->count(),
>                 'created_at' => $t->created_at?->toIso8601String(),
>                 'updated_at' => $t->updated_at?->toIso8601String(),
>             ];
>         });
>
>         return ApiResponse::response('success', 'OK', $templates, 200);
>     }
>
>     public function show(SurveyTemplate $surveyTemplate): JsonResponse
>     {
>         return ApiResponse::response('success', 'OK', $surveyTemplate, 200);
>     }
>
>     public function store(StoreSurveyTemplateRequest $request): JsonResponse
>     {
>         $validated = $request->validated();
>         $validated['slug'] = $this->uniqueSlug($validated['slug'] ?? $validated['name']);
>         $validated['is_active'] = $validated['is_active'] ?? true;
>
>         $template = SurveyTemplate::create($validated);
>
>         return ApiResponse::response('success', 'Plantilla creada', $template, 201);
>     }
>
>     public function update(UpdateSurveyTemplateRequest $request, SurveyTemplate $surveyTemplate): JsonResponse
>     {
>         $validated = $request->validated();
>
>         // El slug del legacy queda fijo (referencia historica para los reportes).
>         if ($surveyTemplate->slug === 'satisfaccion_legacy') {
>             unset($validated['slug']);
>         } elseif (isset($validated['slug']) && $validated['slug'] !== $surveyTemplate->slug) {
>             $validated['slug'] = $this->uniqueSlug($validated['slug'], $surveyTemplate->id);
>         }
>
>         $surveyTemplate->update($validated);
>
>         return ApiResponse::response('success', 'Plantilla actualizada', $surveyTemplate->fresh(), 200);
>     }
>
>     public function destroy(SurveyTemplate $surveyTemplate): JsonResponse
>     {
>         if ($surveyTemplate->slug === 'satisfaccion_legacy') {
>             return ApiResponse::response('error', 'La plantilla legacy no se puede eliminar', [], 422);
>         }
>
>         if ($surveyTemplate->respuestas()->exists()) {
>             return ApiResponse::response(
>                 'error',
>                 'No se puede eliminar: hay respuestas asociadas. Desactívala en su lugar.',
>                 [],
>                 422,
>             );
>         }
>
>         $surveyTemplate->delete();
>
>         return ApiResponse::response('success', 'Plantilla eliminada', [], 200);
>     }
>
>     public function toggleActive(SurveyTemplate $surveyTemplate): JsonResponse
>     {
>         $surveyTemplate->update(['is_active' => !$surveyTemplate->is_active]);
>         return ApiResponse::response(
>             'success',
>             $surveyTemplate->is_active ? 'Plantilla activada' : 'Plantilla desactivada',
>             $surveyTemplate->fresh(),
>             200,
>         );
>     }
>
>     /**
>      * Garantiza unicidad del slug. Si esta tomado, agrega -2, -3, etc.
>      * Se permite reusar el slug propio (cuando se edita y no cambia).
>      */
>     private function uniqueSlug(string $base, ?int $exceptId = null): string
>     {
>         $base = Str::slug($base);
>         if ($base === '') {
>             $base = 'plantilla';
>         }
>         $slug = $base;
>         $i = 2;
>         while (
>             SurveyTemplate::where('slug', $slug)
>                 ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
>                 ->exists()
>         ) {
>             $slug = "{$base}-{$i}";
>             $i++;
>         }
>         return $slug;
>     }
> }
> ```
>
> **Nota sobre el `index` con conteos**: las dos llamadas `count()` por cada template son OK mientras haya pocas plantillas (decenas). Si en el futuro hay cientos de plantillas el N+1 se nota; en ese caso se reemplaza por un `selectRaw` con subqueries o por `withCount(['respuestas', 'respuestas as responses_completed' => fn($q) => $q->where('status', 'completed')])`. Por ahora la versión simple es legible y suficiente.

---

## Prompt 2 — FormRequests de validación

> En Sichat, crea dos FormRequests para validar create/update. El patrón es idéntico al de `StoreFlowRequest` que ya existe.
>
> Crea la carpeta `Backend/app/Http/Requests/Admin/SurveyTemplate/` (si no existe).
>
> **Archivo 1**: `Backend/app/Http/Requests/Admin/SurveyTemplate/StoreSurveyTemplateRequest.php`
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Http\Requests\Admin\SurveyTemplate;
>
> use Illuminate\Foundation\Http\FormRequest;
>
> class StoreSurveyTemplateRequest extends FormRequest
> {
>     public function authorize(): bool
>     {
>         return true;
>     }
>
>     public function rules(): array
>     {
>         return [
>             'slug' => 'nullable|string|max:80|regex:/^[a-z0-9_\-]+$/',
>             'name' => 'required|string|max:160',
>             'description' => 'nullable|string|max:500',
>             'template_name' => 'required|string|max:160',
>             'language_code' => 'nullable|string|max:16',
>             'with_image' => 'nullable|boolean',
>             'image_filename' => 'nullable|string|max:255',
>             'questions_schema' => 'required|array|min:1',
>             'questions_schema.*.key' => 'required|string|max:60',
>             'questions_schema.*.text' => 'required|string|max:500',
>             'questions_schema.*.type' => 'required|string|in:radio,check,rating,text,number',
>             'questions_schema.*.options' => 'nullable|array',
>             'questions_schema.*.options.*' => 'string|max:200',
>             'is_active' => 'nullable|boolean',
>         ];
>     }
>
>     public function messages(): array
>     {
>         return [
>             'slug.regex' => 'El slug solo puede contener letras minúsculas, números, guiones y guiones bajos.',
>             'questions_schema.required' => 'La plantilla debe tener al menos una pregunta.',
>             'questions_schema.*.key.required' => 'Cada pregunta debe tener una clave (ej: screen_0__0).',
>             'questions_schema.*.text.required' => 'Cada pregunta debe tener un texto.',
>             'questions_schema.*.type.in' => 'El tipo de pregunta debe ser: radio, check, rating, text o number.',
>         ];
>     }
> }
> ```
>
> **Archivo 2**: `Backend/app/Http/Requests/Admin/SurveyTemplate/UpdateSurveyTemplateRequest.php`
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Http\Requests\Admin\SurveyTemplate;
>
> use Illuminate\Foundation\Http\FormRequest;
>
> class UpdateSurveyTemplateRequest extends FormRequest
> {
>     public function authorize(): bool
>     {
>         return true;
>     }
>
>     public function rules(): array
>     {
>         // En update todos los campos pueden ser opcionales (PATCH semantico),
>         // pero si vienen, deben pasar las mismas reglas.
>         return [
>             'slug' => 'sometimes|nullable|string|max:80|regex:/^[a-z0-9_\-]+$/',
>             'name' => 'sometimes|required|string|max:160',
>             'description' => 'sometimes|nullable|string|max:500',
>             'template_name' => 'sometimes|required|string|max:160',
>             'language_code' => 'sometimes|nullable|string|max:16',
>             'with_image' => 'sometimes|nullable|boolean',
>             'image_filename' => 'sometimes|nullable|string|max:255',
>             'questions_schema' => 'sometimes|required|array|min:1',
>             'questions_schema.*.key' => 'required_with:questions_schema|string|max:60',
>             'questions_schema.*.text' => 'required_with:questions_schema|string|max:500',
>             'questions_schema.*.type' => 'required_with:questions_schema|string|in:radio,check,rating,text,number',
>             'questions_schema.*.options' => 'nullable|array',
>             'questions_schema.*.options.*' => 'string|max:200',
>             'is_active' => 'sometimes|nullable|boolean',
>         ];
>     }
> }
> ```

---

## Prompt 3 — Rutas CRUD

> En Sichat, edita `Backend/routes/Admin/RoutesSurveyTemplates.php`. El archivo ya existe con la ruta GET (de Tanda 1). Reemplázalo COMPLETO con el CRUD completo:
>
> ```php
> <?php
>
> use App\Http\Controllers\Admin\SurveyTemplateController;
> use Illuminate\Support\Facades\Route;
>
> Route::prefix('admin')->group(function () {
>     Route::get('/survey-templates', [SurveyTemplateController::class, 'index']);
>     Route::get('/survey-templates/{surveyTemplate}', [SurveyTemplateController::class, 'show']);
>     Route::post('/survey-templates', [SurveyTemplateController::class, 'store']);
>     Route::put('/survey-templates/{surveyTemplate}', [SurveyTemplateController::class, 'update']);
>     Route::delete('/survey-templates/{surveyTemplate}', [SurveyTemplateController::class, 'destroy']);
>     Route::post('/survey-templates/{surveyTemplate}/toggle-active', [SurveyTemplateController::class, 'toggleActive']);
> });
> ```
>
> Verifica con: `php artisan route:list | grep survey-templates`. Deben aparecer 6 rutas.

---

## Prompt 4 — Service axios

> En Sichat (Frontend), crea `Frontend/src/services/SurveyTemplatesService.js`:
>
> ```js
> import axios from 'axios'
>
> const BASE = '/admin/survey-templates'
>
> export default {
>     list(params = {}) {
>         return axios.get(BASE, { params })
>     },
>     show(id) {
>         return axios.get(`${BASE}/${id}`)
>     },
>     create(data) {
>         return axios.post(BASE, data)
>     },
>     update(id, data) {
>         return axios.put(`${BASE}/${id}`, data)
>     },
>     remove(id) {
>         return axios.delete(`${BASE}/${id}`)
>     },
>     toggleActive(id) {
>         return axios.post(`${BASE}/${id}/toggle-active`)
>     },
> }
> ```

---

## Prompt 5 — Componente: dialog de editar/crear plantilla

> En Sichat (Frontend), crea `Frontend/src/components/Admin/Encuestas/SurveyTemplateDialog.vue`. Es el dialog modal para crear o editar una plantilla, con un editor de preguntas en línea (cada pregunta tiene key, text, type, y options si es radio/check). Mismo patrón visual que `Contactos.vue` y `MicrosipDocumentos.vue`.
>
> Crea la carpeta `Frontend/src/components/Admin/Encuestas/` si no existe.
>
> ```vue
> <template>
>     <v-dialog :model-value="modelValue" max-width="900" persistent class="sichat-dialog" @update:model-value="$emit('update:modelValue', $event)">
>         <v-card>
>             <v-card-title class="d-flex align-center pa-4">
>                 <v-icon class="me-2" color="sibot">mdi-poll</v-icon>
>                 <span>{{ isEdit ? 'Editar plantilla' : 'Nueva plantilla' }}</span>
>                 <v-spacer />
>                 <v-btn icon="mdi-close" variant="text" @click="cerrar" />
>             </v-card-title>
>
>             <v-divider />
>
>             <v-card-text class="pa-4">
>                 <v-form ref="formRef" lazy-validation>
>                     <div class="form-grid form-grid--2col">
>                         <v-text-field
>                             v-model="form.name"
>                             label="Nombre"
>                             :rules="[required]"
>                             variant="outlined"
>                             density="comfortable"
>                             rounded="lg"
>                             prepend-inner-icon="mdi-tag-outline"
>                         />
>                         <v-text-field
>                             v-model="form.slug"
>                             label="Slug (identificador URL)"
>                             :rules="slugRules"
>                             :disabled="isLegacy"
>                             :hint="isLegacy ? 'El slug del legacy no se puede cambiar' : 'Se genera automático si lo dejas vacío'"
>                             persistent-hint
>                             variant="outlined"
>                             density="comfortable"
>                             rounded="lg"
>                             prepend-inner-icon="mdi-link-variant"
>                         />
>                     </div>
>
>                     <v-textarea
>                         v-model="form.description"
>                         label="Descripción"
>                         rows="2"
>                         auto-grow
>                         variant="outlined"
>                         density="comfortable"
>                         rounded="lg"
>                         class="mt-3"
>                     />
>
>                     <div class="form-grid form-grid--2col mt-3">
>                         <v-text-field
>                             v-model="form.template_name"
>                             label="Nombre del template en Meta"
>                             :rules="[required]"
>                             :hint="'Debe coincidir EXACTO con el nombre del template en Meta Business'"
>                             persistent-hint
>                             variant="outlined"
>                             density="comfortable"
>                             rounded="lg"
>                             prepend-inner-icon="mdi-whatsapp"
>                         />
>                         <v-text-field
>                             v-model="form.language_code"
>                             label="Idioma"
>                             placeholder="es_MX"
>                             variant="outlined"
>                             density="comfortable"
>                             rounded="lg"
>                             prepend-inner-icon="mdi-translate"
>                         />
>                     </div>
>
>                     <div class="d-flex align-center mt-3" style="gap: 16px">
>                         <v-switch v-model="form.with_image" label="Con imagen de header" color="sibot" density="compact" hide-details inset />
>                         <v-text-field
>                             v-if="form.with_image"
>                             v-model="form.image_filename"
>                             label="Archivo en /imagenes"
>                             placeholder="encuesta.png"
>                             variant="outlined"
>                             density="compact"
>                             hide-details
>                             style="max-width: 320px"
>                         />
>                     </div>
>
>                     <v-switch v-model="form.is_active" label="Activa" color="sibot" density="compact" hide-details inset class="mt-2" />
>
>                     <v-divider class="my-4" />
>
>                     <div class="d-flex align-center mb-2">
>                         <span class="text-subtitle-2">Preguntas</span>
>                         <v-spacer />
>                         <v-btn size="small" variant="tonal" color="sibot" prepend-icon="mdi-plus" @click="addQuestion">
>                             Agregar pregunta
>                         </v-btn>
>                     </div>
>
>                     <v-alert v-if="form.questions_schema.length === 0" type="info" variant="tonal" density="compact" class="mb-3">
>                         La plantilla necesita al menos una pregunta para guardarse.
>                     </v-alert>
>
>                     <div v-for="(q, idx) in form.questions_schema" :key="idx" class="question-card pa-3 mb-3">
>                         <div class="d-flex align-center mb-2">
>                             <v-chip size="x-small" class="me-2">{{ idx + 1 }}</v-chip>
>                             <span class="text-caption text-grey">Pregunta</span>
>                             <v-spacer />
>                             <v-btn icon="mdi-arrow-up" size="x-small" variant="text" :disabled="idx === 0" @click="moveQuestion(idx, -1)" />
>                             <v-btn icon="mdi-arrow-down" size="x-small" variant="text" :disabled="idx === form.questions_schema.length - 1" @click="moveQuestion(idx, 1)" />
>                             <v-btn icon="mdi-delete-outline" size="x-small" variant="text" color="error" @click="removeQuestion(idx)" />
>                         </div>
>
>                         <div class="form-grid form-grid--2col">
>                             <v-text-field
>                                 v-model="q.key"
>                                 label="Clave (key)"
>                                 :rules="[required]"
>                                 :hint="'Debe coincidir con la key del response_json (ej: screen_0__0)'"
>                                 persistent-hint
>                                 variant="outlined"
>                                 density="compact"
>                                 rounded="lg"
>                             />
>                             <v-select
>                                 v-model="q.type"
>                                 :items="typeOptions"
>                                 item-title="label"
>                                 item-value="value"
>                                 label="Tipo"
>                                 variant="outlined"
>                                 density="compact"
>                                 rounded="lg"
>                                 @update:model-value="onTypeChange(q, $event)"
>                             />
>                         </div>
>
>                         <v-textarea
>                             v-model="q.text"
>                             label="Texto de la pregunta"
>                             :rules="[required]"
>                             rows="2"
>                             auto-grow
>                             variant="outlined"
>                             density="compact"
>                             rounded="lg"
>                             class="mt-2"
>                         />
>
>                         <div v-if="needsOptions(q.type)" class="mt-2">
>                             <div class="text-caption text-grey mb-1">Opciones</div>
>                             <v-combobox
>                                 v-model="q.options"
>                                 chips
>                                 closable-chips
>                                 multiple
>                                 variant="outlined"
>                                 density="compact"
>                                 rounded="lg"
>                                 placeholder="Escribe una opción y presiona Enter"
>                                 hint="Estas opciones se usan en el dashboard para agrupar respuestas; deben coincidir con lo que envía Meta."
>                                 persistent-hint
>                             />
>                         </div>
>                     </div>
>                 </v-form>
>             </v-card-text>
>
>             <v-divider />
>
>             <v-card-actions class="pa-4">
>                 <v-spacer />
>                 <v-btn variant="text" @click="cerrar">Cancelar</v-btn>
>                 <v-btn class="sichat-primary-action" rounded="lg" :loading="saving" @click="guardar">
>                     <v-icon start>mdi-content-save-outline</v-icon>
>                     {{ isEdit ? 'Guardar cambios' : 'Crear plantilla' }}
>                 </v-btn>
>             </v-card-actions>
>         </v-card>
>     </v-dialog>
> </template>
>
> <script setup>
> import { ref, computed, watch } from 'vue'
> import SurveyTemplatesService from '@/services/SurveyTemplatesService'
> import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs'
>
> const props = defineProps({
>     modelValue: { type: Boolean, default: false },
>     template: { type: Object, default: null }, // null = crear; objeto = editar
> })
> const emit = defineEmits(['update:modelValue', 'saved'])
>
> const formRef = ref(null)
> const saving = ref(false)
>
> const blankForm = () => ({
>     slug: '',
>     name: '',
>     description: '',
>     template_name: '',
>     language_code: 'es_MX',
>     with_image: false,
>     image_filename: '',
>     questions_schema: [],
>     is_active: true,
> })
>
> const form = ref(blankForm())
>
> const isEdit = computed(() => props.template !== null && props.template?.id !== undefined)
> const isLegacy = computed(() => props.template?.slug === 'satisfaccion_legacy')
>
> const typeOptions = [
>     { value: 'radio', label: 'Selección única (radio)' },
>     { value: 'check', label: 'Selección múltiple (check)' },
>     { value: 'rating', label: 'Calificación numérica' },
>     { value: 'text', label: 'Texto libre' },
>     { value: 'number', label: 'Número' },
> ]
>
> const required = (v) => (v !== null && v !== undefined && String(v).trim() !== '') || 'Campo requerido'
> const slugRules = [
>     (v) => !v || /^[a-z0-9_\-]+$/.test(v) || 'Solo minúsculas, números, guiones y guiones bajos',
> ]
>
> function needsOptions(type) {
>     return type === 'radio' || type === 'check'
> }
>
> function onTypeChange(q, newType) {
>     if (!needsOptions(newType)) {
>         q.options = []
>     } else if (!Array.isArray(q.options)) {
>         q.options = []
>     }
> }
>
> function addQuestion() {
>     const number = form.value.questions_schema.length
>     form.value.questions_schema.push({
>         key: `screen_${number}__0`,
>         text: '',
>         type: 'radio',
>         options: [],
>     })
> }
>
> function removeQuestion(idx) {
>     form.value.questions_schema.splice(idx, 1)
> }
>
> function moveQuestion(idx, delta) {
>     const newIdx = idx + delta
>     if (newIdx < 0 || newIdx >= form.value.questions_schema.length) return
>     const [moved] = form.value.questions_schema.splice(idx, 1)
>     form.value.questions_schema.splice(newIdx, 0, moved)
> }
>
> function cerrar() {
>     emit('update:modelValue', false)
> }
>
> async function guardar() {
>     const { valid } = await formRef.value.validate()
>     if (!valid) return
>     if (form.value.questions_schema.length === 0) {
>         showErrorDialogTemprary('Agrega al menos una pregunta.')
>         return
>     }
>
>     saving.value = true
>     try {
>         // Normalizar payload (no mandar slug vacío para que backend lo genere)
>         const payload = { ...form.value }
>         if (!payload.slug) delete payload.slug
>         if (!payload.image_filename) payload.image_filename = null
>
>         if (isEdit.value) {
>             await SurveyTemplatesService.update(props.template.id, payload)
>             showSuccessDialog('Plantilla actualizada')
>         } else {
>             await SurveyTemplatesService.create(payload)
>             showSuccessDialog('Plantilla creada')
>         }
>         emit('saved')
>         cerrar()
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     } finally {
>         saving.value = false
>     }
> }
>
> // Cargar el template cuando el dialog se abre en modo editar.
> watch(() => props.modelValue, (open) => {
>     if (open) {
>         if (props.template) {
>             form.value = {
>                 slug: props.template.slug ?? '',
>                 name: props.template.name ?? '',
>                 description: props.template.description ?? '',
>                 template_name: props.template.template_name ?? '',
>                 language_code: props.template.language_code ?? 'es_MX',
>                 with_image: !!props.template.with_image,
>                 image_filename: props.template.image_filename ?? '',
>                 questions_schema: JSON.parse(JSON.stringify(props.template.questions_schema ?? [])),
>                 is_active: props.template.is_active ?? true,
>             }
>         } else {
>             form.value = blankForm()
>         }
>     }
> })
> </script>
>
> <style scoped>
> .question-card {
>     border: 1px solid #e5e7eb;
>     border-radius: 8px;
>     background: #f9fafb;
> }
> .form-grid {
>     display: grid;
>     gap: 12px;
> }
> .form-grid--2col {
>     grid-template-columns: 1fr 1fr;
> }
> @media (max-width: 700px) {
>     .form-grid--2col { grid-template-columns: 1fr; }
> }
> </style>
> ```

---

## Prompt 6 — Vista `Encuestas.vue` con tabs (Plantillas + Dashboard)

> En Sichat (Frontend), crea `Frontend/src/views/Admin/Encuestas.vue`. Es la página que se monta en `/encuestas` con dos tabs internas: **Plantillas** (CRUD funcional) y **Dashboard** (placeholder con mensaje "Próximamente — Tanda 3").
>
> ```vue
> <template>
>     <div class="page-container">
>         <header class="page-header">
>             <span class="sichat-brand-pill">
>                 <v-icon size="14" class="me-1">mdi-poll</v-icon>
>                 Encuestas
>             </span>
>             <h1 class="page-header-title">Encuestas</h1>
>             <p class="page-header-subtitle">Administra plantillas y consulta resultados de las encuestas enviadas por WhatsApp.</p>
>         </header>
>
>         <v-tabs v-model="tab" color="sibot" class="mb-4">
>             <v-tab value="dashboard"><v-icon start>mdi-view-dashboard-outline</v-icon> Dashboard</v-tab>
>             <v-tab value="plantillas"><v-icon start>mdi-file-document-multiple-outline</v-icon> Plantillas</v-tab>
>         </v-tabs>
>
>         <v-window v-model="tab">
>             <!-- TAB DASHBOARD: placeholder para Tanda 3 -->
>             <v-window-item value="dashboard">
>                 <div class="data-card empty-state" style="padding: 64px 24px; text-align: center;">
>                     <v-icon size="48" color="grey-lighten-1">mdi-chart-line</v-icon>
>                     <h2 style="margin-top: 12px;">Dashboard de resultados</h2>
>                     <p style="color: #6b7280; margin-top: 8px;">
>                         Próximamente: KPIs, gráficas por pregunta, filtros y listado de respuestas (Tanda 3).
>                     </p>
>                     <p style="color: #9ca3af; margin-top: 16px; font-size: 14px;">
>                         Mientras tanto, puedes exportar resultados desde
>                         <router-link to="/reportes" style="color: inherit; font-weight: 600;">Reportes</router-link>.
>                     </p>
>                 </div>
>             </v-window-item>
>
>             <!-- TAB PLANTILLAS: CRUD -->
>             <v-window-item value="plantillas">
>                 <div class="d-flex align-center mb-3">
>                     <v-text-field
>                         v-model="filtroBusqueda"
>                         placeholder="Buscar por nombre o slug…"
>                         prepend-inner-icon="mdi-magnify"
>                         variant="outlined"
>                         density="compact"
>                         hide-details
>                         rounded="lg"
>                         clearable
>                         style="max-width: 360px"
>                     />
>                     <v-checkbox v-model="soloActivas" label="Solo activas" hide-details density="compact" color="sibot" class="ms-3" />
>                     <v-spacer />
>                     <v-btn class="sichat-primary-action" rounded="lg" elevation="0" @click="abrirCrear">
>                         <v-icon start>mdi-plus</v-icon>
>                         Nueva plantilla
>                     </v-btn>
>                 </div>
>
>                 <v-data-table
>                     :headers="headers"
>                     :items="plantillasFiltradas"
>                     :loading="loading"
>                     density="comfortable"
>                     class="data-card"
>                     no-data-text="No hay plantillas. Crea la primera con el botón de arriba."
>                 >
>                     <template #item.name="{ item }">
>                         <div>
>                             <div class="font-weight-medium">{{ item.name }}</div>
>                             <div class="text-caption text-grey">{{ item.slug }}</div>
>                         </div>
>                     </template>
>
>                     <template #item.template_name="{ item }">
>                         <v-chip size="x-small" variant="tonal">{{ item.template_name }}</v-chip>
>                         <span class="ms-2 text-caption text-grey">{{ item.language_code }}</span>
>                     </template>
>
>                     <template #item.questions_count="{ item }">
>                         {{ (item.questions_schema || []).length }}
>                     </template>
>
>                     <template #item.responses_completed="{ item }">
>                         <v-chip size="x-small" variant="tonal" color="success">{{ item.responses_completed }}</v-chip>
>                         <span class="ms-1 text-caption text-grey">/ {{ item.responses_total }}</span>
>                     </template>
>
>                     <template #item.is_active="{ item }">
>                         <v-chip
>                             :color="item.is_active ? 'success' : 'grey'"
>                             size="x-small"
>                             variant="tonal"
>                             @click="toggleActiva(item)"
>                             style="cursor: pointer"
>                         >
>                             {{ item.is_active ? 'Activa' : 'Inactiva' }}
>                         </v-chip>
>                     </template>
>
>                     <template #item.acciones="{ item }">
>                         <v-btn icon="mdi-pencil-outline" size="x-small" variant="text" @click="abrirEditar(item)" />
>                         <v-btn
>                             icon="mdi-delete-outline"
>                             size="x-small"
>                             variant="text"
>                             color="error"
>                             :disabled="item.slug === 'satisfaccion_legacy' || item.responses_total > 0"
>                             :title="item.slug === 'satisfaccion_legacy' ? 'La legacy no se puede eliminar' : (item.responses_total > 0 ? 'Tiene respuestas asociadas; desactívala en su lugar' : '')"
>                             @click="eliminar(item)"
>                         />
>                     </template>
>                 </v-data-table>
>             </v-window-item>
>         </v-window>
>
>         <SurveyTemplateDialog
>             v-model="dialogOpen"
>             :template="plantillaSeleccionada"
>             @saved="cargar"
>         />
>     </div>
> </template>
>
> <script setup>
> import { ref, computed, onMounted } from 'vue'
> import SurveyTemplatesService from '@/services/SurveyTemplatesService'
> import SurveyTemplateDialog from '@/components/Admin/Encuestas/SurveyTemplateDialog.vue'
> import { showErrorDialogTemprary, showSuccessDialog, showConfirmDialog } from '@/Utils/Dialogs'
>
> const tab = ref('dashboard')
> const loading = ref(false)
> const plantillas = ref([])
> const filtroBusqueda = ref('')
> const soloActivas = ref(false)
> const dialogOpen = ref(false)
> const plantillaSeleccionada = ref(null)
>
> const headers = [
>     { title: 'Nombre / slug', key: 'name' },
>     { title: 'Template Meta', key: 'template_name' },
>     { title: 'Preguntas', key: 'questions_count', align: 'center', width: '110px' },
>     { title: 'Respuestas', key: 'responses_completed', align: 'center', width: '130px' },
>     { title: 'Estado', key: 'is_active', align: 'center', width: '110px' },
>     { title: 'Acciones', key: 'acciones', align: 'end', sortable: false, width: '120px' },
> ]
>
> const plantillasFiltradas = computed(() => {
>     let arr = plantillas.value
>     if (soloActivas.value) arr = arr.filter((p) => p.is_active)
>     const q = (filtroBusqueda.value || '').toLowerCase().trim()
>     if (q) arr = arr.filter((p) => (p.name || '').toLowerCase().includes(q) || (p.slug || '').toLowerCase().includes(q))
>     return arr
> })
>
> async function cargar() {
>     loading.value = true
>     try {
>         const { data } = await SurveyTemplatesService.list()
>         plantillas.value = data.dataset ?? data.data ?? []
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     } finally {
>         loading.value = false
>     }
> }
>
> function abrirCrear() {
>     plantillaSeleccionada.value = null
>     dialogOpen.value = true
> }
>
> function abrirEditar(item) {
>     plantillaSeleccionada.value = item
>     dialogOpen.value = true
> }
>
> async function toggleActiva(item) {
>     try {
>         await SurveyTemplatesService.toggleActive(item.id)
>         await cargar()
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     }
> }
>
> async function eliminar(item) {
>     const ok = await showConfirmDialog(`¿Eliminar la plantilla "${item.name}"? Esta acción no se puede deshacer.`)
>     if (!ok) return
>     try {
>         await SurveyTemplatesService.remove(item.id)
>         showSuccessDialog('Plantilla eliminada')
>         await cargar()
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     }
> }
>
> onMounted(() => {
>     cargar()
>     // Si quieres que arranque en plantillas mientras no haya dashboard:
>     // tab.value = 'plantillas'
> })
> </script>
>
> <style scoped>
> .page-container {
>     padding: 24px;
>     max-width: 1400px;
>     margin: 0 auto;
> }
> .page-header {
>     margin-bottom: 24px;
> }
> .page-header-title {
>     font-size: 28px;
>     font-weight: 700;
>     margin: 8px 0 4px;
> }
> .page-header-subtitle {
>     color: #6b7280;
>     margin: 0;
> }
> .data-card {
>     background: white;
>     border-radius: 12px;
>     border: 1px solid #e5e7eb;
> }
> .empty-state h2 {
>     font-size: 20px;
>     font-weight: 600;
> }
> </style>
> ```
>
> **Decisión de UX**: la tab arranca en "dashboard" para que en Tanda 3 ya quede como entrada principal. Mientras tanto, la tab muestra placeholder. Si quieres que arranque en "plantillas" mientras desarrollas Tanda 3, descomenta la línea `tab.value = 'plantillas'` en `onMounted`.

---

## Prompt 7 — Sidebar: agregar grupo "Encuestas"

> En Sichat (Frontend), hay que registrar la ruta `/encuestas` y agregar el grupo `encuestas` al sidebar.
>
> **Cambio 1** — `Frontend/src/views/Admin/DashboardLayoutAdmin.vue`. En el array `menuGroups` (cerca de la línea 29-35), agrega una entrada nueva. Insértala entre `comunicacion` y `automatizacion` (ese es el orden lógico: comunicación → automatización → encuestas → microsip → sistema). Reemplaza el bloque `const menuGroups = [...]` con:
>
> ```js
> const menuGroups = [
>   { key: 'panel', name: 'menu-panel', title: 'Panel', icon: 'mdi-view-dashboard-outline' },
>   { key: 'equipo', name: 'menu-equipo', title: 'Equipo', icon: 'mdi-account-group-outline' },
>   { key: 'comunicacion', name: 'menu-comunicacion', title: 'Comunicacion', icon: 'mdi-message-processing-outline' },
>   { key: 'automatizacion', name: 'menu-automatizacion', title: 'Automatizacion', icon: 'mdi-graph-outline' },
>   { key: 'encuestas', name: 'menu-encuestas', title: 'Encuestas', icon: 'mdi-poll' },
>   { key: 'microsip', name: 'menu-microsip', title: 'Microsip', icon: 'mdi-database-outline' },
>   { key: 'sistema', name: 'menu-sistema', title: 'Sistema', icon: 'mdi-cog-outline' },
> ];
> ```
>
> **Cambio 2** — `Frontend/src/router/routesAdmin.js`. Registra la ruta nueva. Localiza la entrada de `/reportes` (cerca de la línea 119) y, después de ella, agrega:
>
> ```js
> {
>   path: "/encuestas",
>   name: "Encuestas",
>   component: () => import("../views/Admin/Encuestas.vue"),
>   meta: {
>     icon: "mdi-poll",
>     menuGroup: "encuestas",
>     isAdmin: true,
>   },
> },
> ```
>
> Después de aplicar ambos cambios, recarga el frontend. Debe aparecer el grupo "Encuestas" en el sidebar con un único ítem "Encuestas". Al hacer click, la URL cambia a `/encuestas` y carga la vista con las dos tabs.

---

## Prompt 8 — Smoke test

> Verifica que Tanda 2 quedó bien:
>
> 1. Backend: `php artisan route:list | grep survey-templates` muestra 6 rutas (index, show, store, update, destroy, toggle-active).
> 2. Frontend: el sidebar tiene un grupo nuevo "Encuestas" con un ítem "Encuestas" (icono mdi-poll). Al click, navega a `/encuestas` y muestra dos tabs: Dashboard y Plantillas.
> 3. Tab Dashboard: muestra el placeholder con el enlace a /reportes.
> 4. Tab Plantillas: debe aparecer al menos una fila (la legacy "Encuesta de satisfacción (legacy)"). Verifica que muestre 5 preguntas y el conteo de respuestas que tiene en BD.
> 5. **Crear nueva plantilla**: aprieta "Nueva plantilla". Abre el dialog. Llena nombre = "Prueba", template_name = "test_template", agrega una pregunta con key = "screen_test", text = "¿Te gustó?", type = "radio", options = ["Sí", "No"]. Guarda. La plantilla aparece en la tabla.
> 6. **Editar**: aprieta el lápiz de la plantilla que creaste. Cambia el nombre, guarda. Se actualiza en la tabla.
> 7. **Toggle activa**: aprieta el chip "Activa" → debe pasar a "Inactiva". Filtra con "Solo activas" → desaparece. Quita el filtro → reaparece.
> 8. **Eliminar**: aprieta el bote de basura de la plantilla de prueba (sin respuestas). Confirma. Desaparece.
> 9. **Validación de la legacy**:
>    - El botón eliminar de "satisfaccion_legacy" debe estar deshabilitado (tooltip "La legacy no se puede eliminar").
>    - Al editarla, el campo "Slug" debe estar deshabilitado.
> 10. **Validación de respuestas**: si intentas eliminar una plantilla que tiene respuestas, debe rechazarte con mensaje "No se puede eliminar: hay respuestas asociadas. Desactívala en su lugar."
> 11. **Integración con FlowBuilder**: abre el FlowBuilder, arrastra un nodo Encuesta. El selector ya debe listar todas las plantillas activas (incluyendo las nuevas que creaste). Las desactivadas no aparecen.
> 12. Backend tinker: `\App\Models\SurveyTemplate::where('slug', 'prueba')->first()->questions_schema` debe devolver el array con la pregunta que creaste.

---

## Notas finales Tanda 2

- **El `SurveyForm.vue` del FlowMaker (Tanda 1) ya consume el endpoint `/admin/survey-templates`**. Como esta tanda lo deja igual de funcional (la firma de respuesta no cambió, sigue siendo `dataset`), el form sigue funcionando sin tocar nada.
- **Filtro `only_active`**: el endpoint acepta `?only_active=1` para devolver solo activas. El `SurveyForm.vue` actualmente NO lo manda, así que muestra todas. Si en Tanda 3 o más adelante quieres que el selector del nodo solo muestre activas, agrega `params: { only_active: 1 }` en el `axios.get` del `SurveyForm.vue`.
- **Las "opciones" del JSON questions_schema** sirven principalmente para el dashboard (Tanda 3): permiten agrupar respuestas tipo "5 personas eligieron Sí, 2 No". El handler no las usa al enviar (las pantallas reales del Flow Form viven en Meta), pero las necesitamos para que el dashboard pueda graficar barras o pie charts.
- **Tab "Dashboard" arranca activa**: si quieres invertir el default mientras Tanda 3 no esté, descomenta `tab.value = 'plantillas'` en el `onMounted` de la vista.
- **Próximo paso (Tanda 3)**: reemplazar el placeholder de la tab Dashboard con: tarjetas KPI (total respuestas, % completitud, ranking de la encuesta), selector de plantilla, gráficas chart.js por pregunta (barras / pie según el tipo), tabla de respuestas individuales con filtros (rango de fechas, consultor), botón de exportar a Excel (que reusa el endpoint legacy de Reportes.vue).
