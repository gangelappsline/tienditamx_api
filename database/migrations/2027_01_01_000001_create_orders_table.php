<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('folio', 30)->unique();
            // Las órdenes pueden capturarse sin cliente cuando no proporciona su teléfono.
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            // Usuario de caja que registró la venta, cuando la petición incluye un token válido.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('payment_method', ['efectivo', 'tarjeta', 'transferencia']);
            $table->decimal('subtotal', 10, 2)->default(0.00);
            $table->decimal('total', 10, 2)->default(0.00);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index('payment_method');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
