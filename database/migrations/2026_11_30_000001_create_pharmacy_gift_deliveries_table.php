<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pharmacy_gift_deliveries', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('scientific_visitor_inventory_id')
                ->constrained('scientific_visitor_inventories')->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('quantity');
            $table->dateTime('delivered_at');
            $table->text('description')->nullable();
            $table->string('client_operation_id', 64)->unique();
            $table->char('request_hash', 64);
            $table->timestamps();

            $table->index(['employee_id', 'delivered_at']);
            $table->index(['customer_id', 'delivered_at']);
            $table->index(['product_id', 'delivered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_gift_deliveries');
    }
};
