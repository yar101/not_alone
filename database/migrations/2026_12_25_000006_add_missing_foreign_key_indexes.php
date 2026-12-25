<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('profile_change_requests')) {
            Schema::table('profile_change_requests', function (Blueprint $table) {
                if (Schema::hasColumn('profile_change_requests', 'pending_avatar_id')) {
                    $table->index('pending_avatar_id');
                }
                if (Schema::hasColumn('profile_change_requests', 'reviewed_by')) {
                    $table->index('reviewed_by');
                }
            });
        }

        if (Schema::hasTable('ban_appeals') && Schema::hasColumn('ban_appeals', 'admin_id')) {
            Schema::table('ban_appeals', function (Blueprint $table) {
                $table->index('admin_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('profile_change_requests')) {
            Schema::table('profile_change_requests', function (Blueprint $table) {
                $table->dropIndex(['pending_avatar_id']);
                $table->dropIndex(['reviewed_by']);
            });
        }

        if (Schema::hasTable('ban_appeals')) {
            Schema::table('ban_appeals', function (Blueprint $table) {
                $table->dropIndex(['admin_id']);
            });
        }
    }
};
