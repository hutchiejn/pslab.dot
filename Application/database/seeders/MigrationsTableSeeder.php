<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MigrationsTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        DB::table('migrations')->insert([
            [
                'id' => 5,
                'migration' => '2021_10_03_223916_create_admins_table',
                'batch' => 1,
            ],
            [
                'id' => 6,
                'migration' => '2021_10_03_224118_create_admin_password_resets',
                'batch' => 1,
            ],
            [
                'id' => 12,
                'migration' => '2021_10_07_221832_create_settings_table',
                'batch' => 4,
            ],
            [
                'id' => 27,
                'migration' => '2021_10_14_230536_create_languages_table',
                'batch' => 8,
            ],
            [
                'id' => 54,
                'migration' => '2021_10_04_213420_create_pages_table',
                'batch' => 14,
            ],
            [
                'id' => 55,
                'migration' => '2021_10_06_201713_create_blog_categories_table',
                'batch' => 14,
            ],
            [
                'id' => 56,
                'migration' => '2021_10_06_201752_create_blog_articles_table',
                'batch' => 14,
            ],
            [
                'id' => 62,
                'migration' => '2021_11_03_225531_create_countries_table',
                'batch' => 19,
            ],
            [
                'id' => 73,
                'migration' => '2021_12_01_100425_create_admin_notifications_table',
                'batch' => 24,
            ],
            [
                'id' => 87,
                'migration' => '2022_01_06_180145_create_blog_comments_table',
                'batch' => 32,
            ],
            [
                'id' => 93,
                'migration' => '2022_02_23_213634_create_extensions_table',
                'batch' => 37,
            ],
            [
                'id' => 97,
                'migration' => '2022_01_06_225055_create_features_table',
                'batch' => 41,
            ],
            [
                'id' => 98,
                'migration' => '2021_10_24_215104_create_seo_configurations_table',
                'batch' => 42,
            ],
            [
                'id' => 101,
                'migration' => '2022_04_03_220038_create_mail_templates_table',
                'batch' => 43,
            ],
            [
                'id' => 104,
                'migration' => '2014_10_12_000000_create_users_table',
                'batch' => 44,
            ],
            [
                'id' => 105,
                'migration' => '2014_10_12_100000_create_password_resets_table',
                'batch' => 44,
            ],
            [
                'id' => 106,
                'migration' => '2019_12_14_000001_create_personal_access_tokens_table',
                'batch' => 44,
            ],
            [
                'id' => 107,
                'migration' => '2021_11_01_162229_create_user_logs_table',
                'batch' => 44,
            ],
            [
                'id' => 109,
                'migration' => '2021_12_14_233352_create_navbar_menu_table',
                'batch' => 46,
            ],
            [
                'id' => 114,
                'migration' => '2023_02_04_164717_create_editor_files_table',
                'batch' => 49,
            ],
            [
                'id' => 116,
                'migration' => '2021_12_15_215308_create_footer_menu_table',
                'batch' => 50,
            ],
            [
                'id' => 123,
                'migration' => '2022_03_07_231527_create_taxes_table',
                'batch' => 55,
            ],
            [
                'id' => 124,
                'migration' => '2022_01_08_213840_create_payment_gateways_table',
                'batch' => 56,
            ],
            [
                'id' => 129,
                'migration' => '2022_06_05_002924_create_coupons_table',
                'batch' => 60,
            ],
            [
                'id' => 130,
                'migration' => '2023_02_07_162343_create_transactions_table',
                'batch' => 61,
            ],
            [
                'id' => 134,
                'migration' => '2023_02_07_151751_create_subscriptions_table',
                'batch' => 62,
            ],
            [
                'id' => 137,
                'migration' => '2021_10_28_191044_create_storage_providers_table',
                'batch' => 64,
            ],
            [
                'id' => 139,
                'migration' => '2023_02_15_155209_create_faqs_table',
                'batch' => 65,
            ],
            [
                'id' => 141,
                'migration' => '2023_02_06_210846_create_plans_table',
                'batch' => 66,
            ],
            [
                'id' => 146,
                'migration' => '2023_02_19_164123_create_advertisements_table',
                'batch' => 68,
            ],
            [
                'id' => 151,
                'migration' => '2023_02_17_213506_create_generated_images_table',
                'batch' => 70,
            ],
            [
                'id' => 152,
                'migration' => '2024_11_01_172458_create_captcha_providers_table',
                'batch' => 71,
            ],
            [
                'id' => 153,
                'migration' => '2024_11_01_181001_create_oauth_providers_table',
                'batch' => 72,
            ],
            [
                'id' => 154,
                'migration' => '2024_11_03_111927_create_engines_table',
                'batch' => 73,
            ],
            [
                'id' => 155,
                'migration' => '2026_01_12_125348_create_scripts_table',
                'batch' => 74,
            ],
            [
                'id' => 156,
                'migration' => '2023_12_13_172603_create_script_categories_table',
                'batch' => 75,
            ],
            [
                'id' => 157,
                'migration' => '2026_01_13_051636_create_script_categories_table',
                'batch' => 76,
            ],
            [
                'id' => 158,
                'migration' => '2026_01_13_051710_create_uploaded_files_table',
                'batch' => 77,
            ],
            [
                'id' => 159,
                'migration' => '2026_01_13_064847_add_category_id_to_scripts_table',
                'batch' => 78,
            ],
            [
                'id' => 160,
                'migration' => '2026_01_15_030250_add_preview_image_column_to_scripts_table',
                'batch' => 79,
            ],
            [
                'id' => 161,
                'migration' => '2026_01_18_070731_change_engines_to_scripts_from_plans_table',
                'batch' => 80,
            ],
            [
                'id' => 163,
                'migration' => '2026_01_18_072226_remove_images_max_images_expiration_watermark_login_require_to_plans_table',
                'batch' => 81,
            ],
            [
                'id' => 165,
                'migration' => '2026_01_18_075035_update_payment_gateways_handler_to_payment_gateways_table',
                'batch' => 82,
            ],
            [
                'id' => 166,
                'migration' => '2026_01_18_104448_create_tradingview_usernames_table',
                'batch' => 83,
            ],
        ]);
    }
}
