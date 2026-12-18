<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FooterMenuTableSeeder extends Seeder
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
                'id' => 1,
                'name' => 'Company',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 1,
                'created_at' => '2023-02-05 17:20:43',
                'updated_at' => '2023-02-05 17:32:39',
            ],
            [
                'id' => 2,
                'name' => 'About Us',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 1,
                'order' => 1,
                'created_at' => '2023-02-05 17:21:04',
                'updated_at' => '2023-02-05 17:21:26',
            ],
            [
                'id' => 3,
                'name' => 'Careers',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 1,
                'order' => 2,
                'created_at' => '2023-02-05 17:21:21',
                'updated_at' => '2023-02-05 17:32:58',
            ],
            [
                'id' => 4,
                'name' => 'Legal',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 2,
                'created_at' => '2023-02-05 17:21:53',
                'updated_at' => '2023-02-05 17:33:43',
            ],
            [
                'id' => 5,
                'name' => 'Privacy policy',
                'link' => '/privacy-policy',
                'lang' => 'en',
                'parent_id' => 4,
                'order' => 1,
                'created_at' => '2023-02-05 17:22:03',
                'updated_at' => '2023-02-10 20:47:39',
            ],
            [
                'id' => 6,
                'name' => 'Terms of use',
                'link' => '/terms-of-use',
                'lang' => 'en',
                'parent_id' => 4,
                'order' => 2,
                'created_at' => '2023-02-05 17:22:16',
                'updated_at' => '2023-02-10 20:47:48',
            ],
            [
                'id' => 7,
                'name' => 'Copyright Policy',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 4,
                'order' => 4,
                'created_at' => '2023-02-05 17:22:27',
                'updated_at' => '2023-02-05 17:34:26',
            ],
            [
                'id' => 8,
                'name' => 'Contact Us',
                'link' => '/contact-us',
                'lang' => 'en',
                'parent_id' => 1,
                'order' => 3,
                'created_at' => '2023-02-05 17:22:53',
                'updated_at' => '2023-11-10 16:57:29',
            ],
            [
                'id' => 10,
                'name' => 'Press Room',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 1,
                'order' => 4,
                'created_at' => '2023-02-05 17:33:25',
                'updated_at' => '2023-02-05 17:33:33',
            ],
            [
                'id' => 11,
                'name' => 'Cookies Policy',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 4,
                'order' => 3,
                'created_at' => '2023-02-05 17:34:06',
                'updated_at' => '2023-02-05 17:34:11',
            ],
            [
                'id' => 12,
                'name' => 'Support',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 3,
                'created_at' => '2023-02-05 17:34:49',
                'updated_at' => '2023-02-05 17:35:22',
            ],
            [
                'id' => 13,
                'name' => 'Help Center',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 12,
                'order' => 1,
                'created_at' => '2023-02-05 17:35:02',
                'updated_at' => '2023-02-05 17:35:22',
            ],
            [
                'id' => 14,
                'name' => 'Customer Service',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 12,
                'order' => 2,
                'created_at' => '2023-02-05 17:35:12',
                'updated_at' => '2023-02-05 17:35:22',
            ],
            [
                'id' => 15,
                'name' => 'Frequently Asked Questions',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 12,
                'order' => 3,
                'created_at' => '2023-02-05 17:35:28',
                'updated_at' => '2023-02-05 17:35:33',
            ],
            [
                'id' => 16,
                'name' => 'Report a Problem',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => 12,
                'order' => 4,
                'created_at' => '2023-02-05 17:35:49',
                'updated_at' => '2023-02-05 17:35:53',
            ],
            [
                'id' => 17,
                'name' => 'Explore',
                'link' => '/page-example',
                'lang' => 'en',
                'parent_id' => null,
                'order' => 4,
                'created_at' => '2023-02-05 17:36:27',
                'updated_at' => '2023-02-05 17:38:22',
            ],
            [
                'id' => 18,
                'name' => 'Features',
                'link' => '/features',
                'lang' => 'en',
                'parent_id' => 17,
                'order' => 1,
                'created_at' => '2023-02-05 17:37:52',
                'updated_at' => '2023-02-10 20:12:43',
            ],
            [
                'id' => 19,
                'name' => 'Pricing',
                'link' => '/pricing',
                'lang' => 'en',
                'parent_id' => 17,
                'order' => 2,
                'created_at' => '2023-02-05 17:38:04',
                'updated_at' => '2023-02-10 20:12:34',
            ],
            [
                'id' => 20,
                'name' => 'Blog',
                'link' => '/blog',
                'lang' => 'en',
                'parent_id' => 17,
                'order' => 3,
                'created_at' => '2023-02-05 17:38:14',
                'updated_at' => '2023-02-10 20:12:26',
            ],
            [
                'id' => 21,
                'name' => 'FAQs',
                'link' => '/faqs',
                'lang' => 'en',
                'parent_id' => 17,
                'order' => 4,
                'created_at' => '2023-02-19 17:18:46',
                'updated_at' => '2023-02-19 17:18:52',
            ],
        ];

        foreach ($menuItems as $item) {
            $exists = DB::table('footer_menu')->where('id', $item['id'])->exists();
            if (!$exists) {
                DB::table('footer_menu')->insert($item);
            }
        }
    }
}
