<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_articulos', function (Blueprint $table) {
            $table->id();
            $table->integer('articulo_id')->unique();
            $table->integer('linea_articulo_id')->nullable()->index();
            $table->string('nombre', 200);
            $table->string('unidad_venta', 30)->nullable();
            $table->string('estatus', 1)->default('A')->index();
            $table->text('notas_ventas')->nullable();
            $table->boolean('imprimir_notas_ventas')->default(false);
            $table->boolean('es_precio_variable')->default(false);
            $table->boolean('es_almacenable')->default(true);
            $table->boolean('es_juego')->default(false);
            $table->string('seguimiento', 1)->default('N');
            $table->timestamp('fecha_hora_ult_modif')->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE microsip_articulos ADD FULLTEXT INDEX microsip_articulos_nombre_ft (nombre)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_articulos');
    }
};
