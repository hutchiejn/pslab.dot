<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class UpdateNavbarMenuAddToolsMoveBlog extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Ensure English language exists
        $langExists = DB::table('languages')->where('code', 'en')->exists();
        if (!$langExists) {
            DB::table('languages')->insert([
                'id' => 1,
                'name' => 'English',
                'flag' => 'images/flags/en.png',
                'code' => 'en',
                'direction' => 1,
                'sort_id' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Ensure "More" parent menu exists
        $moreExists = DB::table('navbar_menu')->where('id', 11)->exists();
        if (!$moreExists) {
            DB::table('navbar_menu')->insert([
                'id' => 11,
                'name' => 'More',
                'link' => '/',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Update Blog item to be under More (parent_id = 11) and change order
        $blogExists = DB::table('navbar_menu')->where('id', 9)->exists();
        if ($blogExists) {
            DB::table('navbar_menu')
                ->where('id', 9)
                ->update([
                    'parent_id' => 11,
                    'order' => 3,
                    'updated_at' => now(),
                ]);
        }

        // Add Tools menu item (replacing Blog's position)
        $toolsExists = DB::table('navbar_menu')->where('id', 15)->exists();
        if (!$toolsExists) {
            DB::table('navbar_menu')->insert([
                'id' => 15,
                'name' => 'Tools',
                'link' => '/tools',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Remove Tools menu item
        DB::table('navbar_menu')->where('id', 15)->delete();

        // Restore Blog to top level
        DB::table('navbar_menu')
            ->where('id', 9)
            ->update([
                'parent_id' => null,
                'order' => 5,
                'updated_at' => now(),
            ]);
    }
}
