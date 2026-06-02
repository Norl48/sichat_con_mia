# Parche post-M5 — 2 correcciones antes del smoke test

Dos correcciones puntuales basadas en tu análisis. Ambas son cambios de pocas líneas, sin migración. Aplícalas antes del smoke test del Prompt M5.3.

---

## Parche 1 — Validación numérica tolerante para NPS

> En Sichat, edita `Backend/app/Services/Flow/Handlers/SurveyNodeHandler.php`, método `validateAnswer`. Hoy si el cliente escribe `"08"` en una pregunta NPS con opciones `["0","1",...,"10"]`, NO matchea porque la comparación es de strings.
>
> Localiza este bloque dentro del método `validateAnswer`:
>
> ```php
> // Texto libre cuando >10 opciones (rating NPS): validar que esté en la lista
> if ($input->kind === UserInput::KIND_TEXT && $input->text !== null) {
>     $trimmed = trim($input->text);
>     // Match case-insensitive contra las opciones
>     foreach ($options as $opt) {
>         if (mb_strtolower((string) $opt) === mb_strtolower($trimmed)) {
>             return $opt;
>         }
>     }
>     // Para rating con escala numérica (NPS), también aceptar el número directo
>     if ($type === 'rating' && is_numeric($trimmed) && in_array($trimmed, $options, false)) {
>         return $trimmed;
>     }
>     return null;
> }
> ```
>
> Reemplázalo por:
>
> ```php
> // Texto libre cuando >10 opciones (rating NPS): validar que esté en la lista
> if ($input->kind === UserInput::KIND_TEXT && $input->text !== null) {
>     $trimmed = trim($input->text);
>
>     // Match case-insensitive contra las opciones (strings)
>     foreach ($options as $opt) {
>         if (mb_strtolower((string) $opt) === mb_strtolower($trimmed)) {
>             return $opt;
>         }
>     }
>
>     // Para rating numérico (NPS típicamente): comparar como enteros para
>     // tolerar "08", " 8 ", "8.0". Devolvemos la opcion original (string)
>     // para que el dashboard la agrupe correctamente.
>     if ($type === 'rating' && is_numeric($trimmed)) {
>         $asInt = (int) $trimmed;
>         foreach ($options as $opt) {
>             if (is_numeric($opt) && (int) $opt === $asInt) {
>                 return $opt;
>             }
>         }
>     }
>
>     return null;
> }
> ```
>
> **Cambio**: el segundo `foreach` compara `(int)$trimmed` con `(int)$opt`. Tolera `"08"`, `"8"`, `"8.0"`, `" 8 "`. Devuelve siempre el `$opt` original (string "8") para mantener consistencia con cómo el dashboard agrupa respuestas.

---

## Parche 2 — Validar opciones requeridas en `SurveyTemplateDialog.vue`

> En Sichat (Frontend), edita `Frontend/src/components/Admin/Encuestas/SurveyTemplateDialog.vue`. Hoy se puede guardar una pregunta tipo `radio` o `check` con la lista de opciones vacía, lo que causa que en la encuesta conversacional esa pregunta se mande como texto libre (sin validar). Es mejor prevenirlo en el form.
>
> Localiza la función `guardar()`. Busca este bloque (cerca del inicio de la función, después del validate del v-form):
>
> ```js
> async function guardar() {
>     const { valid } = await formRef.value.validate()
>     if (!valid) return
>     if (form.value.questions_schema.length === 0) {
>         showErrorDialogTemprary('Agrega al menos una pregunta.')
>         return
>     }
>     ...
> ```
>
> Reemplázalo por (agrega el chequeo de opciones requeridas):
>
> ```js
> async function guardar() {
>     const { valid } = await formRef.value.validate()
>     if (!valid) return
>     if (form.value.questions_schema.length === 0) {
>         showErrorDialogTemprary('Agrega al menos una pregunta.')
>         return
>     }
>
>     // Validar que radio/check tengan al menos 1 opción
>     const sinOpciones = form.value.questions_schema
>         .map((q, idx) => ({ q, idx }))
>         .filter(({ q }) => (q.type === 'radio' || q.type === 'check')
>             && (!Array.isArray(q.options) || q.options.length === 0))
>     if (sinOpciones.length > 0) {
>         const lista = sinOpciones.map(({ idx }) => `pregunta ${idx + 1}`).join(', ')
>         showErrorDialogTemprary(`Las preguntas tipo selección requieren al menos una opción: ${lista}.`)
>         return
>     }
>
>     ...
> ```
>
> El resto de la función queda igual (`saving.value = true`, etc.).
>
> **Cambio**: bloquea el guardado si alguna pregunta `radio` o `check` está sin opciones, y le dice al usuario cuáles. No bloquea `rating` (porque NPS auto-rellena 0-10 con el switch), ni `text`/`number` (que no necesitan opciones).

---

## Smoke test rápido del parche

Antes de pasar al smoke test M5.3 completo:

### Parche 1 (NPS tolerante)

1. En `/encuestas`, edita la plantilla legacy.
2. Asegúrate de tener una pregunta tipo `rating` con switch NPS activado (opciones 0-10).
3. Dispara el flow al WhatsApp de prueba.
4. Cuando llegue la pregunta NPS, **escribe "08"** (con cero al inicio).
5. Debe aceptarla y avanzar al siguiente paso (en versión sin parche, hubiera fallado y pedido reintento).
6. Verifica también con `"8 "` (con espacio al final) y `"8.0"`. Las tres variantes deben pasar.

### Parche 2 (validación en el form)

1. En `/encuestas` → Plantillas → Nueva plantilla.
2. Llena nombre y template_name.
3. Agrega una pregunta tipo `radio` SIN llenar opciones.
4. Aprieta "Crear plantilla".
5. Debe aparecer el error: "Las preguntas tipo selección requieren al menos una opción: pregunta 1."
6. Llena al menos una opción y vuelve a intentar. Ahora sí debe guardar.

---

## Lo que NO cambié de tu análisis

- **Punto 2 (abandono silencioso)**: queda como deuda explícita. Para arreglarlo "bien" se necesita crear el registro `pending` al enviar la primera pregunta, marcar como `abandoned` si pasa X tiempo sin completarse. Es trabajo de 2-3 horas más. **Recomiendo dejarlo para después del lunes** — para tu evento no aporta, y agregar más superficie ahora es riesgoso.

- **Punto 4 (flow limpio para pruebas)**: simplemente créalo manualmente en el Flow Maker (`Start → Encuesta → End`) y elige la plantilla legacy en el nodo encuesta. No requiere parche.
