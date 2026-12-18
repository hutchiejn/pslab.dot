<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sl_tp_no_submission_recovery_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->string('recovery_id', 36);
            $table->string('event_type', 32);
            $table->string('run_id', 36);
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('target_id');
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('account_id');
            $table->char('claim_sha256', 64);
            $table->longText('evidence_ciphertext');
            $table->timestamp('recorded_at');
            $table->unique(['recovery_id', 'event_type'], 'sltp_recovery_unique_event');
            $table->index(['bot_id', 'target_id', 'position_id'], 'sltp_recovery_scope_index');
        });
    }

    public function down(): void
    {
        // Do not silently destroy operator audit evidence on application rollback.
        if (Schema::hasTable('sl_tp_no_submission_recovery_audit_events')
            && DB::table('sl_tp_no_submission_recovery_audit_events')->exists()) {
            throw new RuntimeException('Recovery audit contains records; preserve/export evidence before any schema rollback.');
        }
        Schema::dropIfExists('sl_tp_no_submission_recovery_audit_events');
    }
};
