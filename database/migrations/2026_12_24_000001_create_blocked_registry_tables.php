<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_registry_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nickname', 100)->nullable();
            $table->char('email_hash', 64)->index();
            $table->char('phone_hash', 64)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('device_fingerprint', 128)->nullable();
            $table->string('rule_reference', 255);
            $table->timestamp('blocked_at');
            $table->timestamp('expires_at')->index();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('user_id');
            $table->index('created_by_admin_id');
        });

        Schema::create('blocked_registry_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->unsignedBigInteger('entry_id')->nullable()->index();
            $table->string('action', 50);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('admin_id');
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_registry_access_logs');
        Schema::dropIfExists('blocked_registry_entries');
    }
};
