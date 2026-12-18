<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OauthProvidersTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $providers = [
            [
                'id' => 1,
                'name' => 'Facebook',
                'alias' => 'facebook',
                'logo' => 'images/oauth/facebook.png',
                'credentials' => '{"client_id":null,"client_secret":null}',
                'instructions' => '<ul class="mb-0"><li><strong>Redirect URL :</strong> [URL]/oauth/facebook/callback</li> 
</ul>',
                'status' => 0,
                'created_at' => '2024-10-13 16:39:57',
                'updated_at' => '2024-11-02 11:34:10',
            ],
            [
                'id' => 2,
                'name' => 'Google',
                'alias' => 'google',
                'logo' => 'images/oauth/google.png',
                'credentials' => '{"client_id":null,"client_secret":null}',
                'instructions' => '<ul class="mb-0">  <li><strong>Redirect URL :</strong> [URL]/oauth/google/callback</li>  </ul>',
                'status' => 0,
                'created_at' => '2024-10-13 16:40:02',
                'updated_at' => '2024-11-02 11:34:16',
            ],
            [
                'id' => 3,
                'name' => 'Microsoft',
                'alias' => 'microsoft',
                'logo' => 'images/oauth/microsoft.png',
                'credentials' => '{"client_id":null,"client_secret":null}',
                'instructions' => '<ul class="mb-0">  <li><strong>Redirect URL :</strong> [URL]/oauth/microsoft/callback</li>  </ul>',
                'status' => 0,
                'created_at' => '2024-10-13 16:40:07',
                'updated_at' => '2024-11-02 11:34:22',
            ],
            [
                'id' => 4,
                'name' => 'Vkontakte',
                'alias' => 'vkontakte',
                'logo' => 'images/oauth/vkontakte.png',
                'credentials' => '{"client_id":null,"client_secret":null}',
                'instructions' => '<ul class="mb-0">  <li><strong>Redirect URL :</strong> [URL]/oauth/vkontakte/callback</li>  </ul>',
                'status' => 0,
                'created_at' => '2024-10-13 16:40:11',
                'updated_at' => '2024-11-02 11:34:27',
            ],
        ];

        foreach ($providers as $provider) {
            $exists = DB::table('oauth_providers')->where('alias', $provider['alias'])->exists();
            if (!$exists) {
                DB::table('oauth_providers')->insert($provider);
            }
        }
    }
}
