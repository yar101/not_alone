<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kudir_contributions', function (Blueprint $table) {
            $table->id();
            $table->date('paid_at')->index();
            $table->decimal('amount', 12, 2);
            $table->string('type', 40)->default('fixed_ip');
            $table->string('document_number', 100)->nullable();
            $table->string('description', 255);
            $table->foreignId('admin_id')->nullable()->index()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE kudir_contributions ADD CONSTRAINT kudir_contributions_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kudir_contributions');
    }
};
