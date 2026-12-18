<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class ReorderNavbarMenuBlogFirst extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Update Blog to be first in More dropdown (order = 1)
        DB::table('navbar_menu')
            ->where('id', 9)
            ->update([
                'order' => 1,
                'updated_at' => now(),
            ]);

        // Update Privacy policy to be second (order = 2)
        DB::table('navbar_menu')
            ->where('id', 13)
            ->update([
                'order' => 2,
                'updated_at' => now(),
            ]);

        // Update Terms of use to be third (order = 3)
        DB::table('navbar_menu')
            ->where('id', 12)
            ->update([
                'order' => 3,
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Restore original order
        DB::table('navbar_menu')
            ->where('id', 9)
            ->update([
                'order' => 3,
                'updated_at' => now(),
            ]);

        DB::table('navbar_menu')
            ->where('id', 13)
            ->update([
                'order' => 1,
                'updated_at' => now(),
            ]);

        DB::table('navbar_menu')
            ->where('id', 12)
            ->update([
                'order' => 2,
                'updated_at' => now(),
            ]);
    }
}
