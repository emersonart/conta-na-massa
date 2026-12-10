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
        Schema::create('catalog_recipes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 160)->unique();
            $table->string('source', 60)->default('curated_json')->index();
            $table->string('source_id', 160)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('license', 100)->default('MIT');
            $table->string('content_hash', 64)->index();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 80)->index();
            $table->decimal('yield_quantity', 10, 2)->default(1);
            $table->string('yield_unit', 50)->default('porções');
            $table->integer('prep_time_minutes')->default(30)->index();
            $table->string('difficulty', 30)->default('facil');
            $table->string('estimated_cost_tier', 20)->default('medio');
            $table->json('vibe_tags');
            $table->json('ingredients');
            $table->text('instructions');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalog_recipes');
    }
};
