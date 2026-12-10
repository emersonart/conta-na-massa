<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('catalog_recipes', function (Blueprint $table) {
            $table->string('language', 10)->default('pt-BR')->index()->after('license');
            $table->json('translations')->nullable()->after('instructions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalog_recipes', function (Blueprint $table) {
            $table->dropIndex(['language']);
            $table->dropColumn(['language', 'translations']);
        });
    }
};
