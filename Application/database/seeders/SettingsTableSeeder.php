<?php

namespace Database\Seeders;

use App\Models\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SettingsTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $settings = [
            [
                'key' => 'general',
                'value' => '{"site_name":"Tradeless","site_url":"http:\\/\\/pscriptlab.test","contact_email":"","terms_of_service_link":"\\/","date_format":"10","timezone":"America\\/New_York","two_factor_trust_days":"15"}',
            ],
            [
                'key' => 'media',
                'value' => '{"dark_logo":"images\\/dark-logo.jpg","light_logo":"images\\/light-logo.jpg","favicon":"images\\/favicon.jpg","social_image":"images\\/social-image.jpg"}',
            ],
            [
                'key' => 'colors',
                'value' => '{"primary_color":"#8F37FF","secondary_color":"#641BC0","third_color":"#0F0B1D","background_color":"#FAFBFF","dark_mode_primary_color":"#0F0B1D","dark_mode_secondary_color":"#1E1439","dark_mode_third_color":"#2A1B45","dark_mode_background_color":"#0F0B1D"}',
            ],
            [
                'key' => 'smtp',
                'value' => '{"mailer":"smtp","host":null,"port":null,"username":null,"password":null,"encryption":"tls","from_email":null,"from_name":null,"status":0}',
            ],
            [
                'key' => 'telegram',
                'value' => '{"configured":0,"enabled":0,"bot_token":null,"bot_username":"","webhook_secret":null,"pairing_ttl_minutes":10}',
            ],
            [
                'key' => 'actions',
                'value' => '{"registration_status":1,"gdpr_cookie_status":1,"blog_status":1,"features_page":1,"faqs_status":1,"language_menu_status":1,"email_verification_status":0,"force_ssl_status":0,"contact_page":0,"language_type":0,"marketplace_status":1}',
            ],
            [
                'key' => 'popup',
                'value' => '{"body":"<p style=\\"text-align:center;\\"><span style=\\"color:#3498db;\\"><strong><img><\\/strong><\\/span><\\/p><h2 style=\\"text-align:center;\\"><span style=\\"color:#3498db;\\"><strong>What is Lorem Ipsum?<\\/strong><\\/span><\\/h2><p style=\\"text-align:center;\\">Lorem Ipsum&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\'s standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book. It has survived not only five centuries, but also the leap into electronic typesetting, remaining essentially unchanged. It was popularised in the 1960s with the release of Letraset sheets containing Lorem Ipsum passages, and more recently with desktop publishing software like Aldus PageMaker including versions of Lorem Ipsum.<\\/p>","status":0}',
            ],
            [
                'key' => 'currency',
                'value' => '{"code":"USD","symbol":"$","position":"1"}',
            ],
            [
                'key' => 'subscription',
                'value' => '{"about_to_expire_reminder":"3","expired_reminder":"3","tradingview_expired_delay_days":"0","delete_expired":"7","stripe_grace_period":"7","billing_recovery_reminder_enabled":1,"billing_recovery_reminder_interval_days":"7"}',
            ],
            [
                'key' => 'theme',
                'value' => '{"mode_default":"auto","mode_switcher":1}',
            ],
            [
                'key' => 'watermark',
                'value' => '{"position":"bottom-right","width":"120","height":"30","add_to":"3","status":0,"logo":"images\\/watermark\\/R4Kz6AU3D4I8w5q_1707874022.png"}',
            ],
            [
                'key' => 'image',
                'value' => '{"original":{"webp_convert":"0"},"thumbnail":{"status":1,"width":"320","height":"320","webp_convert":"1"}}',
            ],
            [
                'key' => 'limits',
                'value' => '{"home_page_images":"32","explore_page_images":"32"}',
            ],
            [
                'key' => 'cronjob',
                'value' => '{"key":"","last_execution":""}',
            ],
            [
                'key' => 'maintenance',
                'value' => '{"status":0,"title":"Under Maintenance","body":"<p style=\\"text-align:center;\\">Our site is currently undergoing scheduled maintenance to enhance your browsing experience. We apologize for any inconvenience and appreciate your patience. Please check back soon!<\\/p>"}',
            ],
            [
                'key' => 'tradingview_tester',
                'value' => '{"enabled":0,"custom_url":"","tool_only_mode":0}',
            ],
            [
                'key' => 'affiliate',
                'value' => '{"default_commission_percentage":"20","commission_duration_model":"recurring_forever","referral_cookie_duration_days":"60","minimum_payout_request_amount":"50","allowed_payout_methods":["paypal","gcash","bank_transfer","wise","crypto"]}',
            ],
        ];

        foreach ($settings as $setting) {
            $existing = DB::table('settings')->where('key', $setting['key'])->first();

            if (!$existing) {
                DB::table('settings')->insert($setting);
                continue;
            }

            $mergedValue = $this->mergeMissingKeys($existing->value, $setting['value']);

            if (!is_null($mergedValue) && $mergedValue !== $existing->value) {
                DB::table('settings')
                    ->where('key', $setting['key'])
                    ->update(['value' => $mergedValue]);
            }
        }

        Settings::flushCache();
    }

    protected function mergeMissingKeys(string $currentValue, string $defaultValue): ?string
    {
        $current = json_decode($currentValue, true);
        $defaults = json_decode($defaultValue, true);

        if (!is_array($current) || !is_array($defaults)) {
            return null;
        }

        return json_encode($this->mergeMissingArrayKeys($current, $defaults));
    }

    protected function mergeMissingArrayKeys(array $current, array $defaults): array
    {
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $current)) {
                $current[$key] = $value;
                continue;
            }

            if (is_array($current[$key]) && is_array($value)) {
                $current[$key] = $this->mergeMissingArrayKeys($current[$key], $value);
            }
        }

        return $current;
    }
}
