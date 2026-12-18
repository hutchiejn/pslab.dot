<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * 
     * This seeder populates all tables with initial data.
     * Tables are seeded in order to respect foreign key constraints.
     *
     * @return void
     */
    public function run()
    {
        // Disable foreign key checks temporarily
        \DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        // Core configuration tables (no dependencies)
        $this->call([
            SettingsTableSeeder::class,
            LanguagesTableSeeder::class,
            CountriesTableSeeder::class,
            CaptchaProvidersTableSeeder::class,
            OauthProvidersTableSeeder::class,
            StorageProvidersTableSeeder::class,
            PaymentGatewaysTableSeeder::class,
            ExtensionsTableSeeder::class,
            MailTemplatesTableSeeder::class,
            ExchangesSeeder::class,
        ]);

        // Admin and user tables
        $this->call([
            AdminsTableSeeder::class,
            UsersTableSeeder::class,
        ]);

        // Dependent tables
        $this->call([
            AdminNotificationsTableSeeder::class,
            UserLogsTableSeeder::class,
        ]);

        // Content tables
        $this->call([
            BlogCategoriesTableSeeder::class,
            BlogArticleSeeder::class,
            NavbarMenuTableSeeder::class,
            FooterMenuTableSeeder::class,
            FeaturesTableSeeder::class,
        ]);

        // Script and engine tables
        $this->call([
            EnginesTableSeeder::class,
            ScriptCategoriesTableSeeder::class,
            ScriptsTableSeeder::class,
            UploadedFilesTableSeeder::class,
        ]);

        // Subscription and transaction tables
        $this->call([
            PlansTableSeeder::class,
            SubscriptionsTableSeeder::class,
            TransactionsTableSeeder::class,
            TradingviewUsernamesTableSeeder::class,
        ]);

        // Additional seeders
        $this->call([
            ScriptSeeder::class,
            UserPlanPinescriptAccessSeeder::class,
        ]);

        // Re-enable foreign key checks
        \DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        $this->command->info('✓ All data has been seeded successfully!');
    }
}
