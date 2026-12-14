<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('idol_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payable_type', 50);
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->json('payload')->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('service_amount', 12, 2)->default(0.00);
            $table->decimal('platform_fee', 12, 2)->default(0.00);
            $table->decimal('customer_service_fee', 12, 2)->default(0.00);
            $table->decimal('idol_fee_covered', 12, 2)->default(0.00);
            $table->string('gateway_driver', 50)->default('stub');
            $table->string('gateway_operation_id', 120)->unique();
            $table->string('safe_deal_id', 120)->nullable();
            $table->string('payment_method', 32)->default('sbp');
            $table->string('status', 32)->default('pending');
            $table->text('payment_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'payment_intents_user_status_idx');
            $table->index('idol_id', 'payment_intents_idol_id_idx');
            $table->index(['payable_type', 'payable_id'], 'payment_intents_payable_idx');
            $table->index(['status', 'created_at'], 'payment_intents_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_intents');
    }
};
