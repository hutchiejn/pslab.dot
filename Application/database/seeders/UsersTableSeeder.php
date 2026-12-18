<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsersTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Password: password (for all demo accounts)
        $defaultPassword = Hash::make('password');
        
        $users = [
            [
                'firstname' => 'Admin',
                'lastname' => 'Demo',
                'email' => 'admin@demo.com',
                'address' => '{"address_1":"123 Admin Street","address_2":"Suite 100","city":"New York","state":"NY","zip":"10001","country":"United States"}',
                'avatar' => 'images/avatars/default.png',
                'password' => $defaultPassword,
                'facebook_id' => null,
                'google_id' => null,
                'microsoft_id' => null,
                'vkontakte_id' => null,
                'email_verified_at' => now(),
                'google2fa_status' => 0,
                'google2fa_secret' => null,
                'status' => 1,
                'remember_token' => null,
                'is_viewed' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'firstname' => 'User',
                'lastname' => 'Demo',
                'email' => 'user@demo.com',
                'address' => '{"address_1":"456 User Avenue","address_2":"Apt 5B","city":"Los Angeles","state":"CA","zip":"90001","country":"United States"}',
                'avatar' => 'images/avatars/default.png',
                'password' => $defaultPassword,
                'facebook_id' => null,
                'google_id' => null,
                'microsoft_id' => null,
                'vkontakte_id' => null,
                'email_verified_at' => now(),
                'google2fa_status' => 0,
                'google2fa_secret' => null,
                'status' => 1,
                'remember_token' => null,
                'is_viewed' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'firstname' => 'John',
                'lastname' => 'Trader',
                'email' => 'john.trader@demo.com',
                'address' => '{"address_1":"789 Trading Blvd","address_2":"Floor 3","city":"Chicago","state":"IL","zip":"60601","country":"United States"}',
                'avatar' => 'images/avatars/default.png',
                'password' => $defaultPassword,
                'facebook_id' => null,
                'google_id' => null,
                'microsoft_id' => null,
                'vkontakte_id' => null,
                'email_verified_at' => now(),
                'google2fa_status' => 0,
                'google2fa_secret' => null,
                'status' => 1,
                'remember_token' => null,
                'is_viewed' => 1,
                'created_at' => now()->subDays(30),
                'updated_at' => now()->subDays(5),
            ],
            [
                'firstname' => 'Sarah',
                'lastname' => 'Investor',
                'email' => 'sarah.investor@demo.com',
                'address' => '{"address_1":"321 Market Street","address_2":"","city":"San Francisco","state":"CA","zip":"94102","country":"United States"}',
                'avatar' => 'images/avatars/default.png',
                'password' => $defaultPassword,
                'facebook_id' => null,
                'google_id' => null,
                'microsoft_id' => null,
                'vkontakte_id' => null,
                'email_verified_at' => now(),
                'google2fa_status' => 0,
                'google2fa_secret' => null,
                'status' => 1,
                'remember_token' => null,
                'is_viewed' => 1,
                'created_at' => now()->subDays(60),
                'updated_at' => now()->subDays(10),
            ],
            [
                'firstname' => 'Mike',
                'lastname' => 'Crypto',
                'email' => 'mike.crypto@demo.com',
                'address' => '{"address_1":"555 Blockchain Way","address_2":"Unit 12","city":"Miami","state":"FL","zip":"33101","country":"United States"}',
                'avatar' => 'images/avatars/default.png',
                'password' => $defaultPassword,
                'facebook_id' => null,
                'google_id' => null,
                'microsoft_id' => null,
                'vkontakte_id' => null,
                'email_verified_at' => now(),
                'google2fa_status' => 0,
                'google2fa_secret' => null,
                'status' => 1,
                'remember_token' => null,
                'is_viewed' => 1,
                'created_at' => now()->subDays(45),
                'updated_at' => now()->subDays(2),
            ],
        ];

        foreach ($users as $user) {
            $exists = DB::table('users')->where('email', $user['email'])->exists();
            if (!$exists) {
                DB::table('users')->insert($user);
            }
        }
    }
}
