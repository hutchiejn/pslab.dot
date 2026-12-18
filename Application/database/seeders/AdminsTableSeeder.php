<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminsTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Password: password (for demo account)
        $defaultPassword = Hash::make('password');
        
        $admins = [
            [
                'firstname' => 'Admin',
                'lastname' => 'Demo',
                'email' => 'admin@demo.com',
                'avatar' => 'images/avatars/default.png',
                'password' => $defaultPassword,
                'google2fa_status' => 0,
                'google2fa_secret' => null,
                'remember_token' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'firstname' => 'Super',
                'lastname' => 'Admin',
                'email' => 'admin@gmail.com',
                'avatar' => 'images/avatars/default.png',
                'password' => '$2y$10$Ch9t3TMEvb9IwRWEETcaPepyAx4tyRiR0uelVKUTCYl5Kj1GP2pYi',
                'google2fa_status' => 0,
                'google2fa_secret' => null,
                'remember_token' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($admins as $admin) {
            $exists = DB::table('admins')->where('email', $admin['email'])->exists();
            if (!$exists) {
                DB::table('admins')->insert($admin);
            }
        }
    }
}
