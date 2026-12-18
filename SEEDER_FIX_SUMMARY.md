# Mail Templates Seeder Fix

## Problem
The `MailTemplatesTableSeeder` was using `insert()` which would fail with duplicate key errors if the records already existed in the database.

## Solution
Updated the seeder to handle existing records gracefully by:
1. Checking if record exists by alias and lang (unique combination)
2. If exists, update it (excluding ID field)
3. If doesn't exist:
   - Check if the specified ID is already taken
   - If ID is taken, insert without ID (auto-increment)
   - If ID is available, insert with specified ID
4. This ensures no duplicate key errors on either alias+lang or ID

## Changes Made

### File: `Application/database/seeders/MailTemplatesTableSeeder.php`

**Before:**
```php
foreach ($templates as $template) {
    $exists = DB::table('mail_templates')
        ->where('alias', $template['alias'])
        ->where('lang', $template['lang'])
        ->exists();
    if (!$exists) {
        DB::table('mail_templates')->insert($template);
    }
}
```

**After:**
```php
foreach ($templates as $template) {
    // Check if record exists by alias and lang
    $existing = DB::table('mail_templates')
        ->where('alias', $template['alias'])
        ->where('lang', $template['lang'])
        ->first();
    
    if ($existing) {
        // Update existing record (don't update ID)
        $updateData = $template;
        unset($updateData['id']); // Never update ID
        
        DB::table('mail_templates')
            ->where('alias', $template['alias'])
            ->where('lang', $template['lang'])
            ->update($updateData);
    } else {
        // Insert new record
        // Check if the specified ID is already taken
        $id = $template['id'] ?? null;
        if ($id) {
            $idExists = DB::table('mail_templates')->where('id', $id)->exists();
            if ($idExists) {
                // ID is taken, insert without specifying ID (let auto-increment handle it)
                $insertData = $template;
                unset($insertData['id']);
                DB::table('mail_templates')->insert($insertData);
            } else {
                // ID is available, use it
                DB::table('mail_templates')->insert($template);
            }
        } else {
            // No ID specified, let auto-increment handle it
            DB::table('mail_templates')->insert($template);
        }
    }
}
```

## How to Use

### First Time Setup (Fresh Database)
```bash
# Run migrations first
php artisan migrate

# Then run seeders
php artisan db:seed
```

### Updating Existing Database
```bash
# Just run the seeder - it will update existing records
php artisan db:seed --class=MailTemplatesTableSeeder
```

### Fresh Start (Development Only)
```bash
# This will drop all tables and recreate them
php artisan migrate:fresh --seed
```
⚠️ **Warning:** This deletes all data!

## Benefits

1. **No Duplicate Key Errors:** Seeder can be run multiple times safely, even if IDs conflict
2. **Updates Existing Records:** If template content changes, it updates existing records
3. **Smart ID Handling:** 
   - Uses specified IDs when available
   - Falls back to auto-increment if ID is taken
   - Never updates existing IDs
4. **Idempotent:** Running the seeder multiple times produces the same result
5. **Handles Edge Cases:** Works even if database has records with different IDs than expected

## Testing

After the fix, you can safely run:
```bash
php artisan db:seed --class=MailTemplatesTableSeeder
```

Multiple times without errors.

## Note

The migration file `2026_03_11_120000_add_subscription_success_and_tradingview_status_mail_templates.php` already had proper duplicate checking, so no changes were needed there.
