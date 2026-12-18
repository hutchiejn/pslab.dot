<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table): void {
            $table->dateTime('bot_terms_accepted_at')->nullable();
            $table->text('bot_terms_accepted_ip')->nullable();
            $table->char('bot_terms_revision', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bots', fn (Blueprint $table) => $table->dropColumn([
            'bot_terms_accepted_at', 'bot_terms_accepted_ip', 'bot_terms_revision',
        ]));
    }
};
