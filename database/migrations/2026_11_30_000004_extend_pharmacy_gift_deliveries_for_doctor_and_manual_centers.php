<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pharmacy_gift_deliveries', function (Blueprint $table) {
            $table->foreignId('doctor_id')->nullable()->after('customer_id')->constrained('doctors')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('center_type', 20)->default('pharmacy')->after('doctor_id');
            $table->string('center_source', 20)->default('system')->after('center_type');
            $table->string('manual_center_name', 255)->nullable()->after('center_source');
            $table->string('recipient_name', 160)->nullable()->after('manual_center_name');
            $table->string('recipient_role', 40)->nullable()->after('recipient_name');
            $table->date('delivered_on')->nullable()->after('delivered_at');
            $table->index(['center_type', 'delivered_on']);
        });

        DB::table('pharmacy_gift_deliveries')
            ->whereNotNull('delivered_at')
            ->update(['delivered_on' => DB::raw('DATE(delivered_at)')]);

        Schema::table('pharmacy_gift_deliveries', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('pharmacy_gift_deliveries')->whereNull('customer_id')->exists()) {
            throw new RuntimeException('Cannot roll back gift center fields while doctor/manual gift records exist.');
        }

        Schema::table('pharmacy_gift_deliveries', function (Blueprint $table) {
            $table->dropIndex(['center_type', 'delivered_on']);
            $table->dropForeign(['doctor_id']);
            $table->dropColumn([
                'doctor_id', 'center_type', 'center_source', 'manual_center_name',
                'recipient_name', 'recipient_role', 'delivered_on',
            ]);
            $table->foreignId('customer_id')->nullable(false)->change();
        });
    }
};
