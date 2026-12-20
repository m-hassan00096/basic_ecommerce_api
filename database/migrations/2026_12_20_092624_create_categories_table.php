<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->noActionOnDelete();
            $table->string('name', 150);
            $table->string('slug', 200)->unique();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // All roots share one scope. A unique nullable parent_id would allow duplicate roots.
            $table->unsignedBigInteger('sibling_group')->virtualAs('COALESCE(parent_id, 0)');
            $table->string('name_key', 150)->virtualAs('LOWER(name)');
            $table->unique(['sibling_group', 'name_key'], 'categories_sibling_name_unique');
            $table->index(['parent_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
