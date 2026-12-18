<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('symbol_status_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->string('action', 7);
            $table->string('scope', 8);
            $table->string('exchange_scope', 8);
            $table->unsignedBigInteger('exchange_id')->nullable();
            $table->unsignedInteger('affected_count');
            $table->json('symbol_ids');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('symbol_status_audits');
    }
};
