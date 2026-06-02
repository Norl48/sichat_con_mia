<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_equipment', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('hostname', 150)->unique()->comment('Valor exacto que manda la app C# en el campo "equipo".');
            $table->unsignedBigInteger('group_id')->comment('Todo equipo debe pertenecer a un grupo.');
            $table->boolean('activo')->default(true);
            $table->string('notas', 500)->nullable();
            $table->timestamps();

            $table->foreign('group_id')
                ->references('id')
                ->on('microsip_equipment_groups')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_equipment');
    }
};
