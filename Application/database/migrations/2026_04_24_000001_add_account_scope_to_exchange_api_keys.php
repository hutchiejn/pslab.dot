<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exchange_api_keys', function (Blueprint $table) {
            $table->string('account_scope_hash', 64)->nullable()->after('secret')->index();
            $table->string('account_scope_source', 40)->nullable()->after('account_scope_hash');
            $table->string('account_scope_label')->nullable()->after('account_scope_source');
        });
    }

    public function down(): void
    {
        Schema::table('exchange_api_keys', function (Blueprint $table) {
            $table->dropColumn([
                'account_scope_hash',
                'account_scope_source',
                'account_scope_label',
            ]);
        });
    }
};
