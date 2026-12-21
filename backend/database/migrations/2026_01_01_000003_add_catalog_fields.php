<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', fn (Blueprint $table) => $table->text('description_en')->nullable());
        Schema::table('activity_logs', fn (Blueprint $table) => $table->boolean('updates_catalog')->default(true)->index());
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['updates_catalog']);
            $table->dropColumn('updates_catalog');
        });
        Schema::table('competitions', fn (Blueprint $table) => $table->dropColumn('description_en'));
    }
};
