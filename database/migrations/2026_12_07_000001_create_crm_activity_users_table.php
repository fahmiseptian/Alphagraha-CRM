<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_activity_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('crm_activities')->cascadeOnDelete();
            $table->string('user_id', 24)->index();
            $table->timestamps();
            $table->unique(['activity_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_activity_users');
    }
};
