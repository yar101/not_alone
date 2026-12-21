<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $defaults = [
            'platform_fee_percent' => '8.0',
            'order_customer_service_fee_percent' => '0.0',
            'payout_min_threshold' => '2300.0',
        ];

        foreach ($defaults as $key => $value) {
            DB::table('platform_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $value,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        $now = now();
        $previous = [
            'platform_fee_percent' => '5.0',
            'order_customer_service_fee_percent' => '0.0',
            'payout_min_threshold' => '1000.0',
        ];

        foreach ($previous as $key => $value) {
            DB::table('platform_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $value,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }
};
