<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!DB::getSchemaBuilder()->hasTable('mail_templates') || !DB::getSchemaBuilder()->hasTable('languages')) {
            return;
        }

        foreach (DB::table('languages')->pluck('code') as $language) {
            DB::table('mail_templates')->updateOrInsert(
                ['lang' => $language, 'alias' => 'bot_sharing_removal_scheduled'],
                [
                    'name' => 'Bot Sharing Removal Scheduled Notification',
                    'subject' => 'Bot sharing will change at your next billing cycle',
                    'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Bot sharing was removed from the <strong>{{plan}}</strong> plan.</p><p><strong>Your current access is protected:</strong> you can continue creating and using bot share links until <strong>{{enforce_after}}</strong>. The change applies when your current billing period ends; it does not apply immediately.</p><p>After that date, the updated plan perks will apply:</p><ul><li>Bot sharing: <strong>Not included</strong></li><li>Active bot limit: <strong>{{active_bot_limit}}</strong></li><li>Initial margin limit per bot: <strong>{{initial_margin_limit}}</strong></li><li>Allowed exchanges: <strong>{{allowed_exchanges}}</strong></li></ul><p>Your historical bot, share-link, and copier records will remain available.</p><p><a href="{{bots_page_url}}">Review my bots</a></p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                    'shortcodes' => '{"username":"User name","plan":"Subscription plan name","enforce_after":"Bot sharing removal date","active_bot_limit":"Updated active bot limit","initial_margin_limit":"Updated initial margin limit per bot","allowed_exchanges":"Updated allowed exchanges","bots_page_url":"User bots page URL","website_name":"Your website name"}',
                    'status' => 1,
                ]
            );
        }
    }

    public function down(): void
    {
        if (DB::getSchemaBuilder()->hasTable('mail_templates')) {
            DB::table('mail_templates')->where('alias', 'bot_sharing_removal_scheduled')->delete();
        }
    }
};
