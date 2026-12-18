<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ExtensionsTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $extensions = [
            [
                'id' => 1,
                'name' => 'Google Analytics 4',
                'alias' => 'google_analytics',
                'logo' => 'images/extensions/google-analytics.png',
                'credentials' => '{"measurement_id":null}',
                'instructions' => '<ul class="mb-0"> 
<li>Enter google analytics 4 measurement ID, like <strong>G-12345ABC</strong></li> 
</ul>',
                'status' => 0,
                'created_at' => '2022-02-23 19:40:12',
                'updated_at' => '2024-11-02 19:23:30',
            ],
            [
                'id' => 2,
                'name' => 'Tawk.to',
                'alias' => 'tawk_to',
                'logo' => 'images/extensions/tawk-to.png',
                'credentials' => '{"api_key":null}',
                'instructions' => '<ul class="mb-0"> 
<li>https://tawk.to/chat/<strong>API-KEY</strong></li> 
</ul>',
                'status' => 0,
                'created_at' => '2022-02-23 19:40:12',
                'updated_at' => '2024-11-02 19:23:10',
            ],
            [
                'id' => 3,
                'name' => 'Trustip',
                'alias' => 'trustip',
                'logo' => 'images/extensions/trustip.png',
                'credentials' => '{"api_key":null}',
                'instructions' => '<ul class="mb-0"> 
<li class="mb-2">Trustip is us...</li> 
</ul>',
                'status' => 0,
                'created_at' => '2025-10-28 08:26:46',
                'updated_at' => '2025-10-28 08:26:46',
            ],
            [
                'id' => 4,
                'name' => 'Meta Pixel',
                'alias' => 'meta_pixel',
                'logo' => 'images/extensions/meta-pixel.png',
                'credentials' => '{"pixel_id":null}',
                'instructions' => '<ul class="mb-0"> 
<li class="mb-2">Meta P...</li> 
</ul>',
                'status' => 0,
                'created_at' => '2025-10-28 08:26:46',
                'updated_at' => '2025-10-28 08:26:46',
            ],
        ];

        foreach ($extensions as $extension) {
            $exists = DB::table('extensions')->where('alias', $extension['alias'])->exists();
            if (!$exists) {
                DB::table('extensions')->insert($extension);
            }
        }
    }
}
