<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Store browser fingerprints
        Schema::create('browser_fingerprints', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint_hash', 64)->unique();
            $table->json('fingerprint_data')->nullable(); // Store full fingerprint details
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->text('block_reason')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();
            
            $table->index(['fingerprint_hash', 'is_blocked']);
            $table->index('user_id');
            $table->index('ip_address');
        });

        // Track tool usage per fingerprint/user
        Schema::create('tool_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tool_name', 100); // e.g., 'tradingview-analyzer', 'strategy-analyzer'
            $table->string('action', 50); // e.g., 'upload', 'calculate', 'view'
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('fingerprint_hash', 64)->nullable();
            $table->string('ip_address', 45);
            $table->string('user_agent')->nullable();
            $table->json('request_data')->nullable(); // Store request parameters
            $table->boolean('is_subscribed')->default(false);
            $table->timestamp('created_at');
            
            $table->index(['tool_name', 'created_at']);
            $table->index(['fingerprint_hash', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['ip_address', 'created_at']);
        });

        // Daily usage summary for quick lookups
        Schema::create('daily_tool_usage', function (Blueprint $table) {
            $table->id();
            $table->date('usage_date');
            $table->string('tool_name', 100);
            $table->string('identifier_type', 20); // 'fingerprint', 'user', 'ip'
            $table->string('identifier_value', 255);
            $table->unsignedInteger('usage_count')->default(0);
            $table->boolean('is_subscribed')->default(false);
            $table->timestamps();
            
            $table->unique(['usage_date', 'tool_name', 'identifier_type', 'identifier_value'], 'daily_usage_unique');
            $table->index(['usage_date', 'tool_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_tool_usage');
        Schema::dropIfExists('tool_usage_logs');
        Schema::dropIfExists('browser_fingerprints');
    }
};
