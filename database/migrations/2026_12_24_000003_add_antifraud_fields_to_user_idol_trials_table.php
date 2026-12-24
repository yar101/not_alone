<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_idol_trials', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->index();
            $table->char('device_token_hash', 64)->nullable()->index();
            $table->index('created_at');
        });

        DB::table('platform_settings')->updateOrInsert(
            ['key' => 'trial_weekly_limit'],
            ['value' => '3']
        );
    }

    public function down(): void
    {
        Schema::table('user_idol_trials', function (Blueprint $table) {
            $table->dropIndex(['ip_address']);
            $table->dropIndex(['device_token_hash']);
            $table->dropIndex(['created_at']);
            $table->dropColumn(['ip_address', 'device_token_hash']);
        });

        DB::table('platform_settings')->where('key', 'trial_weekly_limit')->delete();
    }
};
