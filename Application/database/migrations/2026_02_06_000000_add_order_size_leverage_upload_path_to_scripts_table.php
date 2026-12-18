<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddOrderSizeLeverageUploadPathToScriptsTable extends Migration
{
    public function up()
    {
        Schema::table('scripts', function (Blueprint $table) {
            if (!Schema::hasColumn('scripts', 'order_size')) {
                $table->string('order_size')->nullable()->after('timeframe');
            }
            if (!Schema::hasColumn('scripts', 'leverage')) {
                $table->string('leverage')->nullable()->after('order_size');
            }
            if (!Schema::hasColumn('scripts', 'upload_path')) {
                $table->string('upload_path')->nullable()->after('leverage');
            }
        });
    }

    public function down()
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropColumn(['order_size', 'leverage', 'upload_path']);
        });
    }
}
