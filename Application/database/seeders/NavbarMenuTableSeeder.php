<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NavbarMenuTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $menuItems = [
            [
                'id' => 14,
                'name' => 'Scripts',
                'link' => '/scripts',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 8,
                'name' => 'Pricing',
                'link' => '/pricing',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 2,
                'created_at' => '2023-02-01 16:07:47',
                'updated_at' => '2023-02-10 20:11:58',
            ],
            [
                'id' => 9,
                'name' => 'Blog',
                'link' => '/blog',
                'lang' => 'en',
                'parent_id' => 11,
                'order' => 1,
                'created_at' => '2023-02-05 16:55:35',
                'updated_at' => now(),
            ],
            [
                'id' => 15,
                'name' => 'Tools',
                'link' => '/tools',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 11,
                'name' => 'More',
                'link' => '/',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 4,
                'created_at' => '2023-02-05 16:57:50',
                'updated_at' => '2023-02-10 20:50:33',
            ],
            [
                'id' => 16,
                'name' => 'About Us',
                'link' => '/about',
                'lang' => 'en',
                'parent_id' => 11,
                'order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 13,
                'name' => 'Privacy Policy',
                'link' => '/privacy',
                'lang' => 'en',
                'parent_id' => 11,
                'order' => 3,
                'created_at' => '2023-02-05 16:58:21',
                'updated_at' => now(),
            ],
            [
                'id' => 12,
                'name' => 'Terms of Service',
                'link' => '/terms',
                'lang' => 'en',
                'parent_id' => 11,
                'order' => 4,
                'created_at' => '2023-02-05 16:58:00',
                'updated_at' => now(),
            ],
            [
                'id' => 17,
                'name' => 'Refund Policy',
                'link' => '/refund',
                'lang' => 'en',
                'parent_id' => 11,
                'order' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 18,
                'name' => 'Disclaimer',
                'link' => '/disclaimer',
                'lang' => 'en',
                'parent_id' => 11,
                'order' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($menuItems as $item) {
            $exists = DB::table('navbar_menu')->where('id', $item['id'])->exists();
            if (!$exists) {
                DB::table('navbar_menu')->insert($item);
            }
        }
    }
}
