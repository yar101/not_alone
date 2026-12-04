<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $defaults = [
            'deposit_fee_percent' => '0.0',
            'withdrawal_fee_percent' => '0.0',
            'platform_fee_percent' => '5.0',
            'order_customer_service_fee_percent' => '0.0',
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
            'deposit_fee_percent' => '0.0',
            'withdrawal_fee_percent' => '0.0',
            'platform_fee_percent' => '12.0',
            'order_customer_service_fee_percent' => '5.0',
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
