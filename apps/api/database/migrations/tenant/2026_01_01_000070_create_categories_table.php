<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::create('categories', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            // Depth in the tree: 1 = category, 2 = subcategory, 3 = item.
            $table->smallInteger('level')->default(1)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['parent_id', 'name']);
        });

        // NULL parents are distinct for the composite unique index, so root names need their own partial index.
        DB::statement('CREATE UNIQUE INDEX categories_root_name_unique ON categories (name) WHERE parent_id IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
