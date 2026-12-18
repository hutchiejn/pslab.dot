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
        Schema::create('script_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('script_id')->constrained('scripts')->onDelete('cascade');
            $table->ipAddress('ip_address');
            $table->date('viewed_date');
            $table->timestamps();

            // Unique constraint: one view per IP per script per day
            $table->unique(['script_id', 'ip_address', 'viewed_date'], 'script_ip_date_unique');
            
            // Index for faster queries
            $table->index(['script_id', 'viewed_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('script_views');
    }
};
