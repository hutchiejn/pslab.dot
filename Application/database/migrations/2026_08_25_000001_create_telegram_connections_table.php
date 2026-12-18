<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_user_id')->nullable()->unique();
            $table->bigInteger('telegram_chat_id')->nullable()->unique();
            $table->string('telegram_username', 64)->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('notifications_enabled')->default(true);
            $table->json('preferences')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamp('disconnected_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->string('disabled_reason', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_connections');
    }
};