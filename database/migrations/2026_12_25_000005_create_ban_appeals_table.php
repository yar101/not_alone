<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ban_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('rule_reference')->nullable();
            $table->text('reason_text')->nullable();
            $table->string('status', 20)->default('awaiting_submission'); // awaiting_submission, pending, approved, rejected
            $table->timestamp('expires_at');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('sla_due_at')->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('admin_comment')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('registry_removal_due_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'sla_due_at']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ban_appeals');
    }
};
