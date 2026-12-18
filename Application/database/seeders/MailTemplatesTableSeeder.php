<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MailTemplatesTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $templates = [
            [
                'id' => 1,
                'lang' => 'en',
                'alias' => 'password_reset',
                'name' => 'Reset Password',
                'subject' => 'Reset Password Notification',
                'body' => '<h2><strong>Hello!</strong></h2><p>You are receiving this email because we received a password reset request for your account, please click on the link below to reset your password.</p><p><a href="{{link}}">{{link}}</a></p><p>This password reset link will expire in <strong>{{expiry_time}}</strong> minutes. If you did not request a password reset, no further action is required.</p><p>Regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{
"link":"Password reset link",
"expiry_time":"Link expiry time",
"website_name":"Your website name"
}',
                'status' => 1,
            ],
            [
                'id' => 3,
                'lang' => 'en',
                'alias' => 'email_verification',
                'name' => 'Email Verification',
                'subject' => 'Verify Email Address',
                'body' => '<h2>Hello!</h2><p>Please click on the link below to verify your email address.</p><p><a href="{{link}}">{{link}}</a></p><p>If you did not create an account, no further action is required.</p><p>&nbsp;</p><p>Regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"link":"Email verification link","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'id' => 4,
                'lang' => 'en',
                'alias' => 'subscription_about_expired',
                'name' => 'Subscription About To Expired Notification',
                'subject' => 'Your subscription is about to expire',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>We hope you\'re enjoying using our service. Just a friendly reminder that your subscription on <strong>{{plan}}</strong> plan is about to expire on <strong>{{expiry_date}}</strong>.</p><p>To continue receiving the benefits of our service, please renew your subscription before the expiration date. Simply follow the link below to access your account and renew:</p><p><a href="{{link}}">{{link}}</a></p><p>Our team is always here to assist you with any questions or concerns.</p><p>Thank you for being a valued customer.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","expiry_date":"Subscription expiry date","link":"User Subscription page","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'id' => 5,
                'lang' => 'en',
                'alias' => 'subscription_expired',
                'name' => 'Subscription Expired Notification',
                'subject' => 'Your subscription has been expired',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>I hope this email finds you well. We wanted to let you know that your subscription on <strong>{{plan}}</strong> plan has expired on <strong>{{expiry_date}}</strong>.</p><p>We understand that life can get busy, but we would love the opportunity to continue serving you. If you renew your subscription now, you\'ll be able to take advantage of all the benefits and services we have to offer.</p><p>Renewing your subscription is easy, simply log into your account and select the plan that works best for you, or by clicking on the link below. If you have any questions or concerns, please don\'t hesitate to reach out to our customer support team.</p><p><a href="{{link}}">{{link}}</a></p><p>Please note that if you do not renew your subscription soon, it will be deleted permanently. We would hate to see you go, but if you do decide to let your subscription expire, please know that it has been a pleasure serving you.</p><p>Thank you for choosing us, and we hope to have the opportunity to serve you again soon.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","expiry_date":"Subscription expiry date","link":"User Subscription page","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'id' => 6,
                'lang' => 'en',
                'alias' => 'subscription_deleted',
                'name' => 'Subscription Deleted Notification',
                'subject' => 'Your subscription has been deleted',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>We regret to inform you that your subscription on <strong>{{plan}}</strong> plan has been deleted due to its expiration.</p><p>We understand that you might still be interested in using our services, and we would be more than happy to welcome you back as a subscriber. If you have any questions or concerns, please don\'t hesitate to reach out to us.</p><p>Thank you for choosing us as your service provider, and we hope to have the opportunity to serve you again in the future.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'lang' => 'en',
                'alias' => 'subscription_billing_recovery',
                'name' => 'Subscription Billing Recovery Reminder',
                'subject' => 'Action needed to restore your subscription',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>We could not renew your <strong>{{plan}}</strong> subscription because Stripe marked the billing status as <strong>{{billing_status}}</strong>.</p><p>Billing recovery deadline: <strong>{{grace_end_date}}</strong><br>Subscription expiry date: <strong>{{expiry_date}}</strong></p><p>Please review your billing details and update your payment method here:</p><p><a href="{{billing_url}}">{{billing_url}}</a></p><p>After your payment method is updated, Stripe may retry the automatic charge and restore your subscription.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","billing_status":"Current billing recovery status label","grace_end_date":"Billing recovery or grace period end date","expiry_date":"Subscription expiry date","billing_url":"Billing Center URL","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'lang' => 'en',
                'alias' => 'subscription_successful',
                'name' => 'Subscription Successful Notification',
                'subject' => 'Your subscription is now active',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your subscription to the <strong>{{plan}}</strong> plan is now active.</p><p>Your current access is available until <strong>{{expiry_date}}</strong>.</p><p>You can review your subscription details any time here:</p><p><a href="{{subscription_page_url}}">{{subscription_page_url}}</a></p><p>Thank you for subscribing.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","expiry_date":"Subscription expiry date","subscription_page_url":"User subscription page URL","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'lang' => 'en',
                'alias' => 'tradingview_access_status',
                'name' => 'TradingView Access Status Notification',
                'subject' => 'Your TradingView access status has been updated',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your TradingView username <strong>{{tradingview_username}}</strong> is now marked as <strong>{{status_label}}</strong>.</p><p>You can review your current TradingView access here:</p><p><a href="{{access_page_url}}">{{access_page_url}}</a></p><p>Thank you,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","tradingview_username":"TradingView username","status":"Lowercase status value","status_label":"Formatted TradingView access status","access_page_url":"User access page URL","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'lang' => 'en',
                'alias' => 'bot_plan_limits_scheduled',
                'name' => 'Bot Plan Limits Scheduled Notification',
                'subject' => 'Your bot plan perks will change at the next billing cycle',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your <strong>{{plan}}</strong> plan bot perks were updated.</p><p><strong>Grace period active:</strong> your current bot perks stay available until <strong>{{enforce_after}}</strong>. After that date, the updated limits below will apply automatically.</p><ul><li>Active bot limit: <strong>{{active_bot_limit}}</strong></li><li>Initial margin limit per bot: <strong>{{initial_margin_limit}}</strong></li><li>Allowed exchanges: <strong>{{allowed_exchanges}}</strong></li></ul><p>At enforcement time, we will only auto-pause active bots without open positions if your account is over the updated limits.</p><p><a href="{{bots_page_url}}">Review my bots</a></p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","enforce_after":"Billing-cycle enforcement date","active_bot_limit":"Updated active bot limit","initial_margin_limit":"Updated initial margin limit per bot","allowed_exchanges":"Updated allowed exchanges","bots_page_url":"User bots page URL","website_name":"Your website name"}',
                'status' => 1,
            ],
            [
                'lang' => 'en',
                'alias' => 'bot_plan_enforcement_applied',
                'name' => 'Bot Plan Limits Enforced Notification',
                'subject' => 'Your updated bot plan limits are now active',
                'body' => '<h2>Hi, <strong>{{username}}</strong></h2><p>Your updated bot limits are now enforced for the <strong>{{plan}}</strong> plan.</p><ul><li>Active bot limit: <strong>{{active_bot_limit}}</strong></li><li>Initial margin limit per bot: <strong>{{initial_margin_limit}}</strong></li><li>Allowed exchanges: <strong>{{allowed_exchanges}}</strong></li></ul><p><strong>Paused bots:</strong><br>{{paused_bots}}</p><p>{{open_position_notice}}</p><p><a href="{{bots_page_url}}">Open my bots</a></p><p>If you need more capacity, you can upgrade your plan at any time.</p><p>Best regards,<br><strong>{{website_name}}</strong></p>',
                'shortcodes' => '{"username":"User name","plan":"Subscription plan name","active_bot_limit":"Active bot limit now enforced","initial_margin_limit":"Initial margin limit per bot now enforced","allowed_exchanges":"Allowed exchanges now enforced","paused_bots":"Bots auto-paused during enforcement","open_position_notice":"Open-position enforcement note","bots_page_url":"User bots page URL","website_name":"Your website name"}',
                'status' => 1,
            ],
        ];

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
    }
}
