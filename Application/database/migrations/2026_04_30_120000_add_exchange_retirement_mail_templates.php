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
                'alias' => 'exchange_retirement_countdown',
                'name' => 'Exchange Retirement Countdown Notice',
                'subject' => '{{exchange_name}} retirement countdown: {{days_remaining}} day(s) left',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>{{exchange_name}} is now in retirement mode.</p><p>New API keys and bots are disabled for this exchange. Existing bots can still execute for <strong>{{days_remaining}}</strong> day(s).</p><p>Retirement deadline: <strong>{{retirement_deadline}}</strong></p><p>Please review your bots and positions:</p><p><a href="{{bots_url}}">{{bots_url}}</a></p><p>Exchange API keys page:</p><p><a href="{{exchange_accounts_url}}">{{exchange_accounts_url}}</a></p><p>Thanks,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","exchange_name":"Exchange display name","retirement_state":"Retirement state key","retirement_deadline":"Configured deadline","days_remaining":"Days remaining until deadline","exchange_accounts_url":"Exchange API keys page URL","bots_url":"Bots list page URL","website_name":"Website name"}',
            ],
            [
                'alias' => 'exchange_retirement_disabled',
                'name' => 'Exchange Retirement Disabled Notice',
                'subject' => '{{exchange_name}} has been retired',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>{{exchange_name}} is now fully retired and trading execution is disabled.</p><p>Please close any remaining positions manually on your exchange account if needed.</p><p>Review your bots:</p><p><a href="{{bots_url}}">{{bots_url}}</a></p><p>Exchange API keys page:</p><p><a href="{{exchange_accounts_url}}">{{exchange_accounts_url}}</a></p><p>Thanks,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","exchange_name":"Exchange display name","retirement_state":"Retirement state key","retirement_deadline":"Configured deadline","days_remaining":"Days remaining until deadline","exchange_accounts_url":"Exchange API keys page URL","bots_url":"Bots list page URL","website_name":"Website name"}',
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
            ->whereIn('alias', ['exchange_retirement_countdown', 'exchange_retirement_disabled'])
            ->delete();
    }
};

