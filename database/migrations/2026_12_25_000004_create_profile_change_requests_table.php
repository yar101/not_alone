<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('changed_fields');
            $table->text('pending_about')->nullable();
            $table->string('pending_voice_path')->nullable();
            $table->foreignId('pending_avatar_id')->nullable()->constrained('user_avatars')->nullOnDelete();
            $table->string('status', 20)->default('pending'); // pending, has_remarks, approved, rejected
            $table->json('flagged_fields')->nullable();
            $table->json('field_comments')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('admin_comment')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_change_requests');
    }
};
