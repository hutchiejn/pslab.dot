<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $moreMenus = DB::table('navbar_menu')
            ->whereNull('parent_id')
            ->where('name', 'More')
            ->get(['id', 'lang']);

        foreach ($moreMenus as $moreMenu) {
            $aboutOrder = DB::table('navbar_menu')
                ->where('parent_id', $moreMenu->id)
                ->where('link', '/about')
                ->value('order');

            $insertOrder = is_numeric($aboutOrder) ? ((int) $aboutOrder + 1) : 1;

            $existingFaq = DB::table('navbar_menu')
                ->where('parent_id', $moreMenu->id)
                ->where(function ($query) {
                    $query->where('link', '/faqs')
                        ->orWhere('name', 'FAQ')
                        ->orWhere('name', 'FAQs');
                })
                ->first(['id']);

            DB::table('navbar_menu')
                ->where('parent_id', $moreMenu->id)
                ->where('id', '!=', optional($existingFaq)->id)
                ->where('order', '>=', $insertOrder)
                ->increment('order');

            if ($existingFaq) {
                DB::table('navbar_menu')
                    ->where('id', $existingFaq->id)
                    ->update([
                        'name' => 'FAQ',
                        'link' => '/faqs',
                        'parent_id' => $moreMenu->id,
                        'order' => $insertOrder,
                        'updated_at' => now(),
                    ]);

                continue;
            }

            DB::table('navbar_menu')->insert([
                'name' => 'FAQ',
                'link' => '/faqs',
                'lang' => $moreMenu->lang,
                'parent_id' => $moreMenu->id,
                'order' => $insertOrder,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $faqItems = DB::table('navbar_menu')
            ->where('link', '/faqs')
            ->where('name', 'FAQ')
            ->get(['id', 'parent_id', 'order']);

        foreach ($faqItems as $faqItem) {
            DB::table('navbar_menu')
                ->where('parent_id', $faqItem->parent_id)
                ->where('order', '>', $faqItem->order)
                ->decrement('order');
        }

        DB::table('navbar_menu')
            ->where('link', '/faqs')
            ->where('name', 'FAQ')
            ->delete();
    }
};
