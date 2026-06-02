<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microsip_equipment', function (Blueprint $table) {
            $table->boolean('assigned')->default(false)->after('activo')
                ->comment('true = una app C# ya seleccionó este equipo y lo usa.');
        });
    }

    public function down(): void
    {
        Schema::table('microsip_equipment', function (Blueprint $table) {
            $table->dropColumn('assigned');
        });
    }
};
