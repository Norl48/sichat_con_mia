<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Base de conocimiento para el agente IA (RAG).
 *
 * Disenada desde Fase 1 con los campos que Fases 2 y 3 necesitan, para no
 * rehacer la tabla:
 *   - tenant_id : alcance del chunk. 'global' = visible a todas las
 *                 franquicias; cualquier otro valor = privado de esa
 *                 franquicia. (Fase 2: multi-tenant).
 *   - source    : de donde salio. 'manual' = extraido de un .chm;
 *                 'consultor' = resolucion humana promovida. (Fase 3).
 *   - status    : 'aprobado' = buscable; 'pendiente' = en curacion, NO se
 *                 devuelve en busquedas. (Fase 3: aprendizaje curado).
 *   - module    : modulo del ERP (Contabilidad, Inventarios, Ventas...).
 *   - source_file: nombre del .chm de origen, para trazabilidad/reindex.
 *   - embedding : vector como JSON (array de floats). En Fase 1 la similitud
 *                 coseno se calcula en PHP. En Fase 2 (Postgres+pgvector)
 *                 esta columna pasa a tipo vector y la busca la hace la DB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();

            $table->string('tenant_id', 64)->default('global')->index();
            $table->string('source', 20)->default('manual')->index();   // manual | consultor
            $table->string('status', 20)->default('aprobado')->index();  // aprobado | pendiente
            $table->string('module', 80)->nullable()->index();           // Contabilidad, Inventarios...
            $table->string('source_file', 255)->nullable();              // Contab.chm
            $table->string('title', 255)->nullable();                    // titulo de la pagina de ayuda
            $table->string('source_path', 512)->nullable();              // ruta interna dentro del .chm

            $table->longText('content');                                 // texto del chunk (lo que ve el modelo)
            $table->unsignedInteger('tokens')->default(0);

            // Vector de embedding como JSON. ~1536 floats para text-embedding-3-small.
            $table->json('embedding')->nullable();
            $table->string('embedding_model', 64)->nullable();           // p.ej. text-embedding-3-small
            $table->string('content_hash', 64)->nullable()->index();     // sha1 del content, para no reindexar igual

            $table->timestamps();

            // Busqueda de respaldo (lexica) y para filtrar candidatos antes
            // del coseno. FULLTEXT funciona en MySQL/MariaDB con InnoDB.
            $table->fullText(['title', 'content']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_chunks');
    }
};
