<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'npd_receipt_url')) {
                $table->string('npd_receipt_url', 512)->nullable()->after('payout_released_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'npd_receipt_url')) {
                $table->dropColumn('npd_receipt_url');
            }
        });
    }
};
