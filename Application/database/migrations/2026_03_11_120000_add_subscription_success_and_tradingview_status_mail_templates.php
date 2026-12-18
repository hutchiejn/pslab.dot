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
                'alias' => 'subscription_successful',
                'name' => 'Subscription Successful Notification',
                'subject' => 'Your subscription is now active',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your subscription to the <strong>{{plan}}</strong> plan is now active.</p><p>Your current access is available until <strong>{{expiry_date}}</strong>.</p><p>You can review your subscription details any time here:</p><p><a href="{{subscription_page_url}}">{{subscription_page_url}}</a></p><p>Thank you for subscribing.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","expiry_date":"Subscription expiry date","subscription_page_url":"User subscription page URL","website_name":"Your website name"}',
            ],
            [
                'alias' => 'tradingview_access_status',
                'name' => 'TradingView Access Status Notification',
                'subject' => 'Your TradingView access status has been updated',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your TradingView username <strong>{{tradingview_username}}</strong> is now marked as <strong>{{status_label}}</strong>.</p><p>You can review your current TradingView access here:</p><p><a href="{{access_page_url}}">{{access_page_url}}</a></p><p>Thank you,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","tradingview_username":"TradingView username","status":"Lowercase status value","status_label":"Formatted TradingView access status","access_page_url":"User access page URL","website_name":"Your website name"}',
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
            ->whereIn('alias', ['subscription_successful', 'tradingview_access_status'])
            ->delete();
    }
};
