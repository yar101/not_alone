<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('show_age')->default(false)->after('birth_date');
            $table->boolean('is_profile_public')->default(false)->after('show_age');
        });

        // Существующим айдолам, подписавшим согласие ст. 10.1, оставляем публичный профиль включённым
        DB::table('users')
            ->where('is_idol', true)
            ->whereNotNull('pd_spread_notice')
            ->update(['is_profile_public' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['show_age', 'is_profile_public']);
        });
    }
};
