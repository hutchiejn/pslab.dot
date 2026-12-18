<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddNameToAdminNotificationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('admin_notifications')) {
            return;
        }

        if (!Schema::hasColumn('admin_notifications', 'name')) {
            Schema::table('admin_notifications', function (Blueprint $table) {
                $table->string('name')->nullable()->after('id');
            });
        }

        DB::statement("UPDATE `admin_notifications` SET `name` = `title` WHERE `name` IS NULL OR `name` = ''");

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `admin_notifications` MODIFY `name` VARCHAR(255) NOT NULL");
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('admin_notifications') || !Schema::hasColumn('admin_notifications', 'name')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `admin_notifications` MODIFY `name` VARCHAR(255) NULL");
        }
    }
}
