<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CaptchaProvidersTableSeeder extends Seeder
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
                'name' => 'Google reCAPTCHA',
                'alias' => 'google_recaptcha',
                'logo' => 'images/captcha-providers/google-recaptcha.png',
                'settings' => '{"site_key":null,"secret_key":null}',
                'instructions' => null,
                'status' => 0,
                'is_default' => 1,
                'created_at' => '2024-10-13 16:39:19',
                'updated_at' => '2024-11-02 15:05:26',
            ],
            [
                'id' => 2,
                'name' => 'hCaptcha',
                'alias' => 'hcaptcha',
                'logo' => 'images/captcha-providers/hcaptcha.png',
                'settings' => '{"site_key":null,"secret_key":null}',
                'instructions' => null,
                'status' => 0,
                'is_default' => 0,
                'created_at' => '2024-10-13 16:39:25',
                'updated_at' => '2024-11-01 16:46:24',
            ],
            [
                'id' => 3,
                'name' => 'Cloudflare Turnstile',
                'alias' => 'cloudflare_turnstile',
                'logo' => 'images/captcha-providers/cloudflare-turnstile.png',
                'settings' => '{"site_key":null,"secret_key":null}',
                'instructions' => null,
                'status' => 0,
                'is_default' => 0,
                'created_at' => '2024-10-13 16:39:30',
                'updated_at' => '2024-11-01 16:46:37',
            ],
        ];

        foreach ($providers as $provider) {
            $exists = DB::table('captcha_providers')->where('alias', $provider['alias'])->exists();
            if (!$exists) {
                DB::table('captcha_providers')->insert($provider);
            }
        }
    }
}
