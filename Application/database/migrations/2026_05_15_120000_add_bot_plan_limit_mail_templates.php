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

        $languages = DB::table('languages')->pluck('code');

        $templates = [
            [
                'alias' => 'bot_plan_limits_scheduled',
                'name' => 'Bot Plan Limits Scheduled Notification',
                'subject' => 'Your bot plan perks will change at the next billing cycle',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your <strong>{{plan}}</strong> plan bot perks were updated.</p><p><strong>Grace period active:</strong> your current bot perks stay available until <strong>{{enforce_after}}</strong>. After that date, the updated limits below will apply automatically.</p><ul><li>Active bot limit: <strong>{{active_bot_limit}}</strong></li><li>Initial margin limit per bot: <strong>{{initial_margin_limit}}</strong></li><li>Allowed exchanges: <strong>{{allowed_exchanges}}</strong></li></ul><p>At enforcement time, we will only auto-pause active bots without open positions if your account is over the updated limits.</p><p><a href="{{bots_page_url}}">Review my bots</a></p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","enforce_after":"Billing-cycle enforcement date","active_bot_limit":"Updated active bot limit","initial_margin_limit":"Updated initial margin limit per bot","allowed_exchanges":"Updated allowed exchanges","bots_page_url":"User bots page URL","website_name":"Your website name"}',
            ],
            [
                'alias' => 'bot_plan_enforcement_applied',
                'name' => 'Bot Plan Limits Enforced Notification',
                'subject' => 'Your updated bot plan limits are now active',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your updated bot limits are now enforced for the <strong>{{plan}}</strong> plan.</p><ul><li>Active bot limit: <strong>{{active_bot_limit}}</strong></li><li>Initial margin limit per bot: <strong>{{initial_margin_limit}}</strong></li><li>Allowed exchanges: <strong>{{allowed_exchanges}}</strong></li></ul><p><strong>Paused bots:</strong><br>{{paused_bots}}</p><p>{{open_position_notice}}</p><p><a href="{{bots_page_url}}">Open my bots</a></p><p>If you need more capacity, you can upgrade your plan at any time.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","active_bot_limit":"Active bot limit now enforced","initial_margin_limit":"Initial margin limit per bot now enforced","allowed_exchanges":"Allowed exchanges now enforced","paused_bots":"Bots auto-paused during enforcement","open_position_notice":"Open-position enforcement note","bots_page_url":"User bots page URL","website_name":"Your website name"}',
            ],
        ];

        foreach ($languages as $language) {
            foreach ($templates as $template) {
                $exists = DB::table('mail_templates')
                    ->where('lang', $language)
                    ->where('alias', $template['alias'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('mail_templates')->insert([
                    'lang' => $language,
                    'alias' => $template['alias'],
                    'name' => $template['name'],
                    'subject' => $template['subject'],
                    'body' => $template['body'],
                    'shortcodes' => $template['shortcodes'],
                    'status' => 1,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (!DB::getSchemaBuilder()->hasTable('mail_templates')) {
            return;
        }

        DB::table('mail_templates')
            ->whereIn('alias', ['bot_plan_limits_scheduled', 'bot_plan_enforcement_applied'])
            ->delete();
    }
};
