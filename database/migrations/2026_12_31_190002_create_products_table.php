<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 200);
            $table->foreignId('category_id')->constrained('categories');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->string('presentation', 100)->nullable();
            $table->string('unit', 50)->nullable();
            $table->decimal('price',10,2)->default(0.00);
            $table->boolean('is_bulk')->default(false);
            $table->boolean('is_by_piece')->default(false);
            $table->enum('rotation_priority', ['alta', 'media', 'baja'])->default('media');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
