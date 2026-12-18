<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddReplyMessageToContactsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('contacts') && !Schema::hasColumn('contacts', 'reply_message')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->text('reply_message')->nullable()->after('message');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('contacts') && Schema::hasColumn('contacts', 'reply_message')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->dropColumn('reply_message');
            });
        }
    }
}
