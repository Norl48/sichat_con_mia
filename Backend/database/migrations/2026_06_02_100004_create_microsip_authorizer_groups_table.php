<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_authorizer_groups', function (Blueprint $table) {
            $table->unsignedBigInteger('authorizer_id');
            $table->unsignedBigInteger('group_id');

            $table->primary(['authorizer_id', 'group_id']);

            $table->foreign('authorizer_id')
                ->references('id')
                ->on('microsip_authorizers')
                ->cascadeOnDelete();

            $table->foreign('group_id')
                ->references('id')
                ->on('microsip_equipment_groups')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_authorizer_groups');
    }
};
