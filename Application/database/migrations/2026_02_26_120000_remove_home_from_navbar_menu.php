<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::table('navbar_menu')->whereIn('id', [6, 7])->delete();
    }

    /**
     * Down the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Only insert if they don't exist
        if (!DB::table('navbar_menu')->where('id', 6)->exists()) {
            DB::table('navbar_menu')->insert([
                'id' => 6,
                'name' => 'Home',
                'link' => '/',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 1,
                'created_at' => '2023-02-01 15:40:56',
                'updated_at' => '2023-02-01 15:59:00',
            ]);
        }
        
        if (!DB::table('navbar_menu')->where('id', 7)->exists()) {
            DB::table('navbar_menu')->insert([
                'id' => 7,
                'name' => 'Features',
                'link' => '/features',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 2,
                'created_at' => '2023-02-01 15:58:00',
                'updated_at' => '2023-02-10 20:11:38',
            ]);
        }
    }
};
