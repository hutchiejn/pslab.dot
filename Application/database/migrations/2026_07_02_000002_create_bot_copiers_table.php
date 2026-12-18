<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_copiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_id')->constrained('bot_shares')->cascadeOnDelete();
            $table->foreignId('parent_bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('child_bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('copier_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->decimal('initial_margin', 20, 8)->default(0);
            $table->decimal('total_copied_pnl', 20, 8)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_copiers');
    }
};
