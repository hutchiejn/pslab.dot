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
        if (!Schema::hasTable('user_plan_pinescript_access')) {
            Schema::create('user_plan_pinescript_access', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id')->unsigned();
            $table->bigInteger('tradingview_username_id')->unsigned();
            $table->bigInteger('script_id')->unsigned();
            $table->tinyInteger('status')->default(1)->comment('1:Pending 2:Granted 3:Declined 4:Removed');
            $table->timestamps();
            
            // Foreign key constraints
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('tradingview_username_id')->references('id')->on('tradingview_usernames')->onDelete('cascade');
            $table->foreign('script_id')->references('id')->on('scripts')->onDelete('cascade');
            
            // Unique constraint to prevent duplicate access records
            $table->unique(['user_id', 'tradingview_username_id', 'script_id'], 'unique_access');
            
            // Indexes for optimal query performance
            $table->index('user_id', 'idx_user_id');
            $table->index('tradingview_username_id', 'idx_tradingview_username_id');
            $table->index('script_id', 'idx_script_id');
            $table->index('status', 'idx_status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_plan_pinescript_access');
    }
};
