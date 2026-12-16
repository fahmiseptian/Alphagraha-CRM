<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_activities') && ! Schema::hasColumn('crm_activities', 'result')) {
            Schema::table('crm_activities', function (Blueprint $table) {
                $table->text('result')->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crm_activities') && Schema::hasColumn('crm_activities', 'result')) {
            Schema::table('crm_activities', function (Blueprint $table) {
                $table->dropColumn('result');
            });
        }
    }
};
