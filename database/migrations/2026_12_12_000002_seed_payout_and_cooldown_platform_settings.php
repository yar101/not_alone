<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $settings = [
            'payout_manual_min_amount' => '100.0',
            'payout_requisites_hold_hours' => '24',
            'payout_first_freeze_hours' => '72',
            'tax_id_cooldown_days' => '365',
        ];

        $now = now();
        foreach ($settings as $key => $value) {
            DB::table('platform_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'updated_at' => $now, 'created_at' => $now]
            );
        }
    }

    public function down(): void
    {
        DB::table('platform_settings')
            ->whereIn('key', [
                'payout_manual_min_amount',
                'payout_requisites_hold_hours',
                'payout_first_freeze_hours',
                'tax_id_cooldown_days',
            ])
            ->delete();
    }
};
