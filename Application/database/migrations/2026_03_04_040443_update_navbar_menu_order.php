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
        // Update main menu order: Scripts, Pricing, Tools, More
        DB::table('navbar_menu')->where('id', 14)->update(['order' => 1]); // Scripts
        DB::table('navbar_menu')->where('id', 8)->update(['order' => 2]);  // Pricing
        DB::table('navbar_menu')->where('id', 15)->update(['order' => 3]); // Tools
        DB::table('navbar_menu')->where('id', 11)->update(['order' => 4]); // More

        // Update "More" dropdown items order
        DB::table('navbar_menu')->where('id', 9)->update(['order' => 1]);  // Blog
        DB::table('navbar_menu')->where('id', 16)->update(['order' => 2]); // About Us
        DB::table('navbar_menu')->where('id', 13)->update(['order' => 3]); // Privacy Policy
        DB::table('navbar_menu')->where('id', 12)->update(['order' => 4]); // Terms of Service
        DB::table('navbar_menu')->where('id', 17)->update(['order' => 5]); // Refund Policy
        DB::table('navbar_menu')->where('id', 18)->update(['order' => 6]); // Disclaimer
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Restore original order
        DB::table('navbar_menu')->where('id', 14)->update(['order' => 1]); // Scripts
        DB::table('navbar_menu')->where('id', 8)->update(['order' => 2]);  // Pricing
        DB::table('navbar_menu')->where('id', 15)->update(['order' => 3]); // Tools
        DB::table('navbar_menu')->where('id', 11)->update(['order' => 4]); // More

        DB::table('navbar_menu')->where('id', 9)->update(['order' => 1]);  // Blog
        DB::table('navbar_menu')->where('id', 13)->update(['order' => 2]); // Privacy Policy
        DB::table('navbar_menu')->where('id', 12)->update(['order' => 3]); // Terms of Service
        DB::table('navbar_menu')->where('id', 16)->update(['order' => 4]); // About Us
        DB::table('navbar_menu')->where('id', 17)->update(['order' => 5]); // Refund Policy
        DB::table('navbar_menu')->where('id', 18)->update(['order' => 6]); // Disclaimer
    }
};
