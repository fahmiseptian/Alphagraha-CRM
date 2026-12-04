<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('crm_user_profiles', function (Blueprint $table) {
            $table->string('whatsapp_number', 32)->nullable();
            $table->boolean('notification_sync_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('crm_user_profiles', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_number', 'notification_sync_enabled']);
        });
    }
};
