# Database Seeders

This directory contains Laravel database seeders for populating the application with initial data.

## Directory Structure

- `Generated/` - Auto-generated seeders from SQL dump (DO NOT EDIT MANUALLY)
- `InitialDataSeeder.php` - Master seeder that calls all generated seeders in correct order
- `DatabaseSeeder.php` - Laravel's default seeder entry point

## Usage

### Seed All Initial Data

To populate your database with all initial data from the SQL dump:

```bash
php artisan db:seed --class=InitialDataSeeder
```

### Seed Specific Tables

To seed only specific tables, you can call individual seeders:

```bash
# Seed only settings
php artisan db:seed --class=Database\\Seeders\\Generated\\SettingsTableSeeder

# Seed only admins
php artisan db:seed --class=Database\\Seeders\\Generated\\AdminsTableSeeder
```

### Fresh Migration with Seeding

To reset the database and seed all data:

```bash
php artisan migrate:fresh --seed
```

Note: Make sure to update `DatabaseSeeder.php` to call `InitialDataSeeder` if you want this to run automatically.

## Available Seeders

### Core Configuration
- `SettingsTableSeeder` - Application settings
- `LanguagesTableSeeder` - Available languages
- `CaptchaProvidersTableSeeder` - CAPTCHA providers configuration
- `OauthProvidersTableSeeder` - OAuth providers (Google, Facebook, etc.)
- `StorageProvidersTableSeeder` - Storage providers (S3, local, etc.)
- `PaymentGatewaysTableSeeder` - Payment gateway configurations
- `ExtensionsTableSeeder` - Third-party extensions
- `MailTemplatesTableSeeder` - Email templates

### Users & Authentication
- `AdminsTableSeeder` - Admin users
- `UsersTableSeeder` - Regular users
- `AdminNotificationsTableSeeder` - Admin notifications
- `UserLogsTableSeeder` - User activity logs

### Content Management
- `BlogCategoriesTableSeeder` - Blog categories
- `NavbarMenuTableSeeder` - Navigation menu items
- `FooterMenuTableSeeder` - Footer menu items
- `FeaturesTableSeeder` - Feature listings

### Scripts & Engines
- `EnginesTableSeeder` - AI engines configuration
- `ScriptCategoriesTableSeeder` - Script categories
- `ScriptsTableSeeder` - Pine scripts
- `UploadedFilesTableSeeder` - Uploaded files

### Subscriptions & Payments
- `PlansTableSeeder` - Subscription plans
- `SubscriptionsTableSeeder` - User subscriptions
- `TransactionsTableSeeder` - Payment transactions
- `TradingviewUsernamesTableSeeder` - TradingView usernames

## Regenerating Seeders

If you need to regenerate seeders from the SQL dump:

```bash
php extract_sql_to_seeders.php
```

This will:
1. Parse `pscriptlab.sql`
2. Extract INSERT statements for each table
3. Generate seeder files in `Generated/` directory
4. Display instructions for updating `DatabaseSeeder.php`

## Important Notes

1. **Foreign Key Constraints**: The `InitialDataSeeder` temporarily disables foreign key checks to avoid constraint violations during seeding.

2. **Order Matters**: Tables are seeded in a specific order to respect dependencies. Don't change the order in `InitialDataSeeder` without understanding the relationships.

3. **Generated Files**: Files in the `Generated/` directory are auto-generated. Any manual changes will be lost when regenerating.

4. **Duplicate Data**: Running seeders multiple times may cause duplicate key errors. Use `migrate:fresh` to reset the database first.

5. **Production Use**: Be careful when running seeders in production. They will insert data that may conflict with existing records.

## Troubleshooting

### Error: "Duplicate entry"
The seeder is trying to insert data that already exists. Reset the database:
```bash
php artisan migrate:fresh
php artisan db:seed --class=InitialDataSeeder
```

### Error: "Foreign key constraint fails"
The seeding order may be incorrect. Check `InitialDataSeeder.php` and ensure parent tables are seeded before child tables.

### Error: "Class not found"
Make sure to run:
```bash
composer dump-autoload
```

## Default Credentials

After seeding, you can login with:

**Admin Account:**
- Email: admin@gmail.com
- Password: (check the SQL dump or create-admin.php script)

**Note**: Change default passwords immediately in production!
