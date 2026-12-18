<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tool_analytics_daily', function (Blueprint $table) {
            $table->date('usage_date');
            $table->string('tool_name', 100);
            $table->string('event_type', 20);
            $table->unsignedBigInteger('event_count')->default(0);
            $table->primary(['usage_date', 'tool_name', 'event_type'], 'tool_analytics_daily_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_analytics_daily');
    }
};
