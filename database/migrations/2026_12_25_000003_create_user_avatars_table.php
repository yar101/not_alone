<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_avatars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->boolean('is_active')->default(false);
            $table->string('moderation_status', 20)->default('pending'); // pending, approved, rejected
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'moderation_status']);
            $table->index(['user_id', 'is_active']);
        });

        // Backfill existing approved avatars
        $now = now();
        DB::table('users')
            ->whereNotNull('avatar_path')
            ->select(['id', 'avatar_path'])
            ->orderBy('id')
            ->chunk(200, function ($users) use ($now) {
                $rows = [];
                foreach ($users as $u) {
                    $rows[] = [
                        'user_id' => $u->id,
                        'path' => $u->avatar_path,
                        'is_active' => true,
                        'moderation_status' => 'approved',
                        'sort_order' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                if ($rows) {
                    DB::table('user_avatars')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_avatars');
    }
};
