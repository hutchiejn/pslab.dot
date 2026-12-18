<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_scheduled_tasks')) {
            Schema::create('system_scheduled_tasks', function (Blueprint $table) {
                $table->id();
                $table->char('task_key', 64)->unique();
                $table->string('name');
                $table->text('command')->nullable();
                $table->string('expression', 100);
                $table->string('timezone', 100)->nullable();
                $table->string('last_status', 30)->nullable()->index();
                $table->timestamp('last_started_at')->nullable()->index();
                $table->timestamp('last_finished_at')->nullable();
                $table->timestamp('last_failed_at')->nullable();
                $table->timestamp('last_skipped_at')->nullable();
                $table->unsignedInteger('last_duration_ms')->nullable();
                $table->text('last_error_summary')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('system_operation_runs')) {
            Schema::create('system_operation_runs', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 30)->index();
                $table->string('operation_key', 191)->nullable()->index();
                $table->string('name');
                $table->string('connection', 100)->nullable()->index();
                $table->string('queue', 100)->nullable()->index();
                $table->string('status', 30)->index();
                $table->unsignedSmallInteger('attempt')->default(0);
                $table->timestamp('started_at')->nullable()->index();
                $table->timestamp('finished_at')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->text('error_summary')->nullable();
                $table->timestamps();

                $table->index(['kind', 'status', 'created_at']);
                $table->index(['queue', 'status', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_operation_runs');
        Schema::dropIfExists('system_scheduled_tasks');
    }
};
