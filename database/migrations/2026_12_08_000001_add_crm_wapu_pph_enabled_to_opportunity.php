<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('opportunity') && ! Schema::hasColumn('opportunity', 'crm_wapu_pph_enabled')) {
            Schema::table('opportunity', function (Blueprint $table) {
                $table->boolean('crm_wapu_pph_enabled')->default(true)->after('crm_tax_category');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('opportunity') && Schema::hasColumn('opportunity', 'crm_wapu_pph_enabled')) {
            Schema::table('opportunity', function (Blueprint $table) {
                $table->dropColumn('crm_wapu_pph_enabled');
            });
        }
    }
};
