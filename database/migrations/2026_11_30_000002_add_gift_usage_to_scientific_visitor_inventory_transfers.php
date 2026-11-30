<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('scientific_visitor_inventory_transfers', function (Blueprint $table) {
            $table->unsignedInteger('gift_used_quantity')->default(0)->after('used_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('scientific_visitor_inventory_transfers', function (Blueprint $table) {
            $table->dropColumn('gift_used_quantity');
        });
    }
};
