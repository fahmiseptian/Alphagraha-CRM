<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_activities', function (Blueprint $table) {
            if (! Schema::hasColumn('crm_activities', 'brand_id')) {
                $table->foreignId('brand_id')->nullable()->after('contact_id')->constrained('crm_brands')->nullOnDelete();
            }
            if (! Schema::hasColumn('crm_activities', 'vendor_id')) {
                $table->foreignId('vendor_id')->nullable()->after('brand_id')->constrained('crm_vendors')->nullOnDelete();
            }
            if (! Schema::hasColumn('crm_activities', 'vendor_pic_id')) {
                $table->foreignId('vendor_pic_id')->nullable()->after('vendor_id')->constrained('crm_vendor_pics')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('crm_activities', function (Blueprint $table) {
            foreach (['vendor_pic_id', 'vendor_id', 'brand_id'] as $column) {
                if (Schema::hasColumn('crm_activities', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
        });
    }
};
