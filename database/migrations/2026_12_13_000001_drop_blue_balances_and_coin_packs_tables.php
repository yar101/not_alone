<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('coin_pack_purchases');
        Schema::dropIfExists('coin_packs');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wallets DROP CONSTRAINT IF EXISTS check_wallets_balance_non_negative');
            DB::statement('ALTER TABLE wallets DROP CONSTRAINT IF EXISTS check_wallets_balance_lower_bound');
            DB::statement('ALTER TABLE wallets DROP CONSTRAINT IF EXISTS check_wallets_held_balance_non_negative');
            DB::statement('ALTER TABLE wallets DROP CONSTRAINT IF EXISTS check_wallets_pink_balance_lower_bound');
            DB::statement('ALTER TABLE wallets DROP CONSTRAINT IF EXISTS check_wallets_pink_balance_non_negative');
            DB::statement('ALTER TABLE wallets DROP CONSTRAINT IF EXISTS check_wallets_pink_held_balance_non_negative');

            DB::statement('ALTER TABLE wallets ADD CONSTRAINT check_wallets_pink_balance_non_negative CHECK (pink_balance >= 0.00)');
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT check_wallets_pink_held_balance_non_negative CHECK (pink_held_balance >= 0.00)');
        }

        Schema::table('wallets', function (Blueprint $table) {
            $columnsToDrop = [];
            if (Schema::hasColumn('wallets', 'balance')) {
                $columnsToDrop[] = 'balance';
            }
            if (Schema::hasColumn('wallets', 'held_balance')) {
                $columnsToDrop[] = 'held_balance';
            }
            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });

        DB::table('platform_settings')->where('key', 'deposit_fee_percent')->delete();

        $currentDonationMin = DB::table('platform_settings')->where('key', 'donation_min_amount')->value('value');
        if ($currentDonationMin === null || (float) $currentDonationMin < 100.0) {
            DB::table('platform_settings')->updateOrInsert(
                ['key' => 'donation_min_amount'],
                ['value' => '100', 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            if (! Schema::hasColumn('wallets', 'balance')) {
                $table->decimal('balance', 12, 2)->default(0.00)->after('user_id');
            }
            if (! Schema::hasColumn('wallets', 'held_balance')) {
                $table->decimal('held_balance', 12, 2)->default(0.00)->after('balance');
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT check_wallets_balance_non_negative CHECK (balance >= 0.00)');
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT check_wallets_held_balance_non_negative CHECK (held_balance >= 0.00)');
        }
    }
};
