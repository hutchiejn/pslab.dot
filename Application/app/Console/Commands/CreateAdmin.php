<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:create 
                            {--email= : Admin email address}
                            {--password= : Admin password}
                            {--firstname=Admin : Admin first name}
                            {--lastname=User : Admin last name}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new admin account';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Creating Admin Account...');
        $this->newLine();

        // Get email
        $email = $this->option('email') ?: $this->ask('Enter admin email');
        
        // Validate email
        $validator = Validator::make(['email' => $email], [
            'email' => 'required|email|unique:admins,email'
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));
            return 1;
        }

        // Get password
        $password = $this->option('password') ?: $this->secret('Enter admin password (min 8 characters)');
        
        if (strlen($password) < 8) {
            $this->error('Password must be at least 8 characters long');
            return 1;
        }

        // Get names
        $firstname = $this->option('firstname') ?: $this->ask('Enter admin first name', 'Admin');
        $lastname = $this->option('lastname') ?: $this->ask('Enter admin last name', 'User');

        // Create admin
        try {
            $admin = Admin::create([
                'firstname' => $firstname,
                'lastname' => $lastname,
                'email' => $email,
                'password' => bcrypt($password),
                'avatar' => 'images/avatars/default.png',
            ]);

            $this->newLine();
            $this->info('✓ Admin account created successfully!');
            $this->newLine();
            $this->table(
                ['Field', 'Value'],
                [
                    ['Email', $email],
                    ['Name', $firstname . ' ' . $lastname],
                    ['Admin URL', url(config('app.admin', 'admin'))],
                ]
            );

            return 0;
        } catch (\Exception $e) {
            $this->error('Error: ' . $e->getMessage());
            return 1;
        }
    }
}
