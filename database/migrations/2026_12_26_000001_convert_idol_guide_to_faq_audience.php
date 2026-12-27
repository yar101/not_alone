<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('idol_guide_sections', function (Blueprint $table) {
            $table->string('audience', 20)->default('idol')->after('slug');
            $table->index(['audience', 'is_active', 'sort_order']);
        });

        Schema::table('idol_guide_items', function (Blueprint $table) {
            $table->dropColumn('preview_key');
        });
    }

    public function down(): void
    {
        Schema::table('idol_guide_items', function (Blueprint $table) {
            $table->string('preview_key', 80)->nullable()->after('content');
        });

        Schema::table('idol_guide_sections', function (Blueprint $table) {
            $table->dropIndex(['audience', 'is_active', 'sort_order']);
            $table->dropColumn('audience');
        });
    }
};
