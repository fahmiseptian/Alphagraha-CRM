<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_customer_merge_logs', function (Blueprint $table) {
            $table->id();
            $table->string('target_account_id', 24);
            $table->string('target_account_name');
            $table->json('source_accounts');
            $table->json('moved_counts');
            $table->string('assigned_user_id', 24)->nullable();
            $table->unsignedBigInteger('merged_by');
            $table->timestamp('created_at')->useCurrent();

            $table->index('target_account_id');
            $table->index('merged_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_customer_merge_logs');
    }
};
