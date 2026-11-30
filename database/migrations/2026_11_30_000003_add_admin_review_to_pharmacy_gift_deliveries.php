<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pharmacy_gift_deliveries', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->after('request_hash')->index();
            $table->foreignId('reviewed_by_user_id')->nullable()->after('status')
                ->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by_user_id');
            $table->text('review_note')->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('pharmacy_gift_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'reviewed_at', 'review_note']);
        });
    }
};
