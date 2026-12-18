<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTimeframeToScriptsTable extends Migration
{
    public function up()
    {
        Schema::table('scripts', function (Blueprint $table) {
            if (!Schema::hasColumn('scripts', 'timeframe')) {
                $table->string('timeframe')->nullable()->after('type');
            }
        });
    }

    public function down()
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropColumn('timeframe');
        });
    }
}
