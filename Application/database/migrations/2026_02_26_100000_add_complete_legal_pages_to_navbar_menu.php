<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AddCompleteLegalPagesToNavbarMenu extends Migration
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

        // Update existing Terms of use with correct URL
        $termsExists = DB::table('navbar_menu')->where('id', 12)->exists();
        if ($termsExists) {
            DB::table('navbar_menu')
                ->where('id', 12)
                ->update([
                    'name' => 'Terms of Service',
                    'link' => '/terms',
                    'order' => 3,
                    'updated_at' => now(),
                ]);
        }

        // Update existing Privacy policy with correct URL
        $privacyExists = DB::table('navbar_menu')->where('id', 13)->exists();
        if ($privacyExists) {
            DB::table('navbar_menu')
                ->where('id', 13)
                ->update([
                    'name' => 'Privacy Policy',
                    'link' => '/privacy',
                    'order' => 2,
                    'updated_at' => now(),
                ]);
        }

        // Add About Us menu item
        $aboutExists = DB::table('navbar_menu')->where('id', 16)->exists();
        if (!$aboutExists) {
            DB::table('navbar_menu')->insert([
                'id' => 16,
                'name' => 'About Us',
                'link' => '/about',
                'lang' => 'en',
                'parent_id' => 11, // Under "More" dropdown
                'order' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Add Refund Policy menu item
        $refundExists = DB::table('navbar_menu')->where('id', 17)->exists();
        if (!$refundExists) {
            DB::table('navbar_menu')->insert([
                'id' => 17,
                'name' => 'Refund Policy',
                'link' => '/refund',
                'lang' => 'en',
                'parent_id' => 11, // Under "More" dropdown
                'order' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Add Disclaimer menu item
        $disclaimerExists = DB::table('navbar_menu')->where('id', 18)->exists();
        if (!$disclaimerExists) {
            DB::table('navbar_menu')->insert([
                'id' => 18,
                'name' => 'Disclaimer',
                'link' => '/disclaimer',
                'lang' => 'en',
                'parent_id' => 11, // Under "More" dropdown
                'order' => 6,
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
        // Remove added menu items
        DB::table('navbar_menu')->whereIn('id', [16, 17, 18])->delete();

        // Restore original Terms of use
        DB::table('navbar_menu')
            ->where('id', 12)
            ->update([
                'name' => 'Terms of use',
                'link' => '/terms-of-use',
                'order' => 3,
                'updated_at' => now(),
            ]);

        // Restore original Privacy policy
        DB::table('navbar_menu')
            ->where('id', 13)
            ->update([
                'name' => 'Privacy policy',
                'link' => '/privacy-policy',
                'order' => 2,
                'updated_at' => now(),
            ]);
    }
}
