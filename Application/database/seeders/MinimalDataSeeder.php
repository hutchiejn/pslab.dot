<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MinimalDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * 
     * Seeds only the essential data needed for the application to run.
     * This fixes the "Attempt to read property 'language_type' on false" error.
     *
     * @return void
     */
    public function run()
    {
        // Seed Settings (CRITICAL - fixes the language_type error)
        $this->call(\Database\Seeders\Generated\SettingsTableSeeder::class);
        
        // Seed Languages
        $this->call(\Database\Seeders\Generated\LanguagesTableSeeder::class);
        
        // Seed Captcha Providers
        $this->call(\Database\Seeders\Generated\CaptchaProvidersTableSeeder::class);
        
        // Seed OAuth Providers
        $this->call(\Database\Seeders\Generated\OauthProvidersTableSeeder::class);
        
        // Seed Storage Providers
        $this->call(\Database\Seeders\Generated\StorageProvidersTableSeeder::class);
        
        // Seed Payment Gateways
        $this->call(\Database\Seeders\Generated\PaymentGatewaysTableSeeder::class);
        
        // Seed Extensions
        $this->call(\Database\Seeders\Generated\ExtensionsTableSeeder::class);
        
        // Seed Mail Templates
        $this->call(\Database\Seeders\Generated\MailTemplatesTableSeeder::class);
        
        $this->command->info('✓ Essential data has been seeded successfully!');
        $this->command->info('✓ The language_type error should now be fixed.');
    }
}
