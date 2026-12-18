<?php

namespace App\Console\Commands;

use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\FooterMenu;
use App\Models\GeneratedImage;
use App\Models\NavbarMenu;
use App\Models\Page;
use App\Services\Blog\LearningSeo;
use App\Services\TradingBots\MarketplaceAvailabilityService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapIndex;
use Spatie\Sitemap\Tags\Url;

class SitemapGenerate extends Command
{
    protected $signature = 'app:sitemap-generate';

    protected $description = 'Generate website sitemap.xml';

    public function handle()
    {
        $limit = 40000;
        $marketplaceEnabled = app(MarketplaceAvailabilityService::class)->isEnabledByAdmin();
        $sitemapIndex = SitemapIndex::create();
        $chunk = 1;

        $sitemap = Sitemap::create();
        $sitemap->add(route('learn.index'));
        $managedPaths = BlogArticle::query()->whereNotNull('silo_path')->pluck('silo_path')
            ->merge(DB::table('blog_guide_paths')->pluck('path'))->flip();
        foreach (array_keys(config('guide-clusters')) as $clusterKey) {
            $sitemap->add(route($clusterKey.'.index'));
            foreach (config($clusterKey) as $slug => $guide) {
                if (!isset($managedPaths['/'.$clusterKey.'/'.$slug])) {
                    $sitemap->add(route($clusterKey.'.show', $slug));
                }
                foreach (array_keys($guide['articles'] ?? []) as $articleSlug) {
                    if (!isset($managedPaths['/'.$clusterKey.'/'.$slug.'/'.$articleSlug])) {
                        $sitemap->add(route($clusterKey.'.article', [$slug, $articleSlug]));
                    }
                }
            }
        }

        $writeSitemapFile = function ($sitemap, $chunk, $sitemapIndex) {
            $filename = "sitemap_{$chunk}.xml";
            $sitemap->writeToFile($this->store_path($filename));
            $sitemapIndex->add("/$filename");
        };

        $navbarLinks = NavbarMenu::all();
        foreach ($navbarLinks as $navbarLink) {
            if (!$this->isIndexableUrl($navbarLink->link, $marketplaceEnabled)) {
                continue;
            }

            $sitemap->add(
                Url::create($navbarLink->link)
                    ->setLastModificationDate(Carbon::yesterday())
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                    ->setPriority(0.1)
            );

            if (count($sitemap->getTags()) >= $limit) {
                $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
                $chunk++;
                $sitemap = Sitemap::create();
            }
        }

        // Add Tools Pages with higher priority for SEO
        $toolsPages = [
            ['url' => route('affiliates'), 'priority' => 0.7, 'frequency' => Url::CHANGE_FREQUENCY_MONTHLY],
            ['url' => route('tools'), 'priority' => 0.8, 'frequency' => Url::CHANGE_FREQUENCY_WEEKLY],
            ['url' => route('tools.strategy-analyzer'), 'priority' => 0.9, 'frequency' => Url::CHANGE_FREQUENCY_WEEKLY],
            ['url' => route('tools.tradingview-strategy-tester'), 'priority' => 0.9, 'frequency' => Url::CHANGE_FREQUENCY_WEEKLY],
        ];

        foreach (array_keys(config('crypto-tools')) as $slug) {
            $toolsPages[] = ['url' => route('tools.crypto', $slug), 'priority' => 0.8, 'frequency' => Url::CHANGE_FREQUENCY_WEEKLY];
        }
        foreach ($toolsPages as $toolPage) {
            $sitemap->add(
                Url::create($toolPage['url'])
                    ->setLastModificationDate(Carbon::now())
                    ->setChangeFrequency($toolPage['frequency'])
                    ->setPriority($toolPage['priority'])
            );

            if (count($sitemap->getTags()) >= $limit) {
                $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
                $chunk++;
                $sitemap = Sitemap::create();
            }
        }

        $generatedImages = GeneratedImage::public()->get();
        foreach ($generatedImages as $generatedImage) {
            $sitemap->add(
                Url::create(route('images.show', hashId($generatedImage->id)))
                    ->setLastModificationDate(Carbon::yesterday())
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                    ->setPriority(0.1)
                    ->addImage($generatedImage->getMainImageLink())
            );

            if (count($sitemap->getTags()) >= $limit) {
                $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
                $chunk++;
                $sitemap = Sitemap::create();
            }
        }

        $blogCategories = BlogCategory::all();
        foreach ($blogCategories as $blogCategory) {
            $sitemap->add(
                Url::create(route('blog.category', $blogCategory->slug))
                    ->setLastModificationDate(Carbon::yesterday())
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                    ->setPriority(0.1)
            );

            if (count($sitemap->getTags()) >= $limit) {
                $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
                $chunk++;
                $sitemap = Sitemap::create();
            }
        }

        $blogArticles = BlogArticle::published()->select(['id', 'slug', 'silo_path', 'image', 'updated_at'])->lazyById(500);
        foreach ($blogArticles as $blogArticle) {
            $tag = Url::create($blogArticle->publicUrl())
                ->setLastModificationDate($blogArticle->updated_at ?? Carbon::yesterday())
                ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                ->setPriority(0.1);
            if ($cover = $blogArticle->editorialCoverUrl()) {
                $tag->addImage($cover);
            }
            $sitemap->add($tag);

            if (count($sitemap->getTags()) >= $limit) {
                $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
                $chunk++;
                $sitemap = Sitemap::create();
            }
        }

        $pages = Page::all();
        foreach ($pages as $page) {
            $url = route('page', $page->slug);
            if (!$this->isIndexableUrl($url, $marketplaceEnabled)) {
                continue;
            }

            $sitemap->add(
                Url::create($url)
                    ->setLastModificationDate(Carbon::yesterday())
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                    ->setPriority(0.1)
            );

            if (count($sitemap->getTags()) >= $limit) {
                $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
                $chunk++;
                $sitemap = Sitemap::create();
            }
        }

        $footerLinks = FooterMenu::all();
        foreach ($footerLinks as $footerLink) {
            if (!$this->isIndexableUrl($footerLink->link, $marketplaceEnabled)) {
                continue;
            }

            $sitemap->add(
                Url::create($footerLink->link)
                    ->setLastModificationDate(Carbon::yesterday())
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                    ->setPriority(0.1)
            );

            if (count($sitemap->getTags()) >= $limit) {
                $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
                $chunk++;
                $sitemap = Sitemap::create();
            }
        }

        if (count($sitemap->getTags()) > 0) {
            $writeSitemapFile($sitemap, $chunk, $sitemapIndex);
        }

        $sitemapIndex->writeToFile($this->store_path('sitemap.xml'));

        $this->info('Sitemap generated successfully');
    }

    private function isIndexableUrl(string $url, bool $marketplaceEnabled): bool
    {
        if (LearningSeo::isManagedDiscoveryPath($url, array_keys(config('guide-clusters', [])))) {
            return false;
        }
        $path = '/' . trim((string) parse_url($url, PHP_URL_PATH), '/');
        if (Str::is([
            '/pages/home', '/old-home', '/blogs', '/pages/about', '/pages/privacy-policy',
            '/privacy-policy', '/terms-of-use', '/page-example', '/dashboard',
            '/scripts', '/scripts/*', '/user', '/user/*', '/bots/public', '/bots/public/*',
        ], $path)) {
            return false;
        }

        if ($path === '/contact-us' && !settings('actions')->contact_page) {
            return false;
        }

        if ($path === '/marketplace' || str_starts_with($path, '/marketplace/')) {
            return $marketplaceEnabled && parse_url($url, PHP_URL_QUERY) === null;
        }

        return true;
    }

    private function store_path($path)
    {
        return base_path() . '/../' . $path;
    }
}
