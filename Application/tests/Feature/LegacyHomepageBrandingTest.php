<?php

namespace Tests\Feature;

use App\Models\Settings;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalAffiliateSchema;
use Tests\TestCase;

class LegacyHomepageBrandingTest extends TestCase
{
    use UsesMinimalAffiliateSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalAffiliateSchema();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        Settings::flushCache();
    }

    public function test_legacy_homepages_permanently_redirect_guests_to_the_current_homepage(): void
    {
        foreach (['/pages/home', '/pages/home/', '/old-home'] as $path) {
            $this->get($path)->assertStatus(301)->assertRedirect(route('home'));
        }
        $this->get('/pages/home?utm_source=legacy&utm_campaign=launch')
            ->assertStatus(301)->assertRedirect(route('home', ['utm_source' => 'legacy', 'utm_campaign' => 'launch']));
    }

    public function test_legacy_page_and_account_urls_redirect_to_the_current_routes(): void
    {
        Settings::updateSettings('actions', ['blog_status' => true]);

        foreach ([
            '/blogs' => 'blog.index',
            '/pages/privacy-policy' => 'privacy',
            '/privacy-policy' => 'privacy',
            '/pages/about' => 'about',
            '/terms-of-use' => 'terms',
            '/dashboard' => 'user.dashboard.index',
            '/user/packages/1/3' => 'pricing',
            '/user/packages/1/1' => 'pricing',
        ] as $path => $name) {
            $this->get($path . '?utm_source=legacy')->assertStatus(301)
                ->assertRedirect(route($name, ['utm_source' => 'legacy']));
        }

        $this->get(route('user.dashboard.index'))->assertRedirect(route('login'));

        Settings::updateSettings('actions', ['blog_status' => false]);
        $this->get('/blogs')->assertNotFound();
    }

    public function test_legacy_homepage_also_redirects_authenticated_users(): void
    {
        $user = User::create(['email' => 'brand@example.com', 'status' => true, 'password' => bcrypt('test-password')]);
        $user->forceFill(['email_verified_at' => now()])->saveQuietly();
        $this->actingAs($user);
        $this->get('/pages/home')->assertStatus(301)->assertRedirect(route('home'));
        $this->get(route('old-home'))->assertStatus(301)->assertRedirect(route('home'));
    }

    public function test_brand_migration_updates_display_copy_without_changing_urls_or_identifiers(): void
    {
        foreach (['pages', 'blog_articles'] as $table) {
            Schema::create($table, function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->text('short_description')->nullable();
                $table->text('content');
            });
            DB::table($table)->insert([
                'title' => 'CryptoBot: PineScriptLab guide',
                'short_description' => 'PinescriptLab automation',
                'content' => '<p>PineScriptLab handles alerts.</p><a href="https://pinescriptlab.com/docs">CryptoBot</a> support@pinescriptlab.com SOURCE_PINESCRIPTLAB',
            ]);
        }
        DB::table('settings')->where('key', 'general')->update(['value' => json_encode(['site_name' => 'CryptoBot', 'contact_email' => 'support@pinescriptlab.com'])]);
        $migration = require database_path('migrations/2026_11_24_000001_rebrand_legacy_public_content.php');
        $migration->up();
        $migration->up();
        foreach (['pages', 'blog_articles'] as $table) {
            $row = DB::table($table)->first();
            $this->assertSame('Tradeless: Tradeless guide', $row->title);
            $this->assertSame('Tradeless automation', $row->short_description);
            $this->assertSame('<p>Tradeless handles alerts.</p><a href="https://pinescriptlab.com/docs">Tradeless</a> support@pinescriptlab.com SOURCE_PINESCRIPTLAB', $row->content);
        }
        $this->assertSame('Tradeless', data_get(settings('general'), 'site_name'));
        $this->assertSame('support@pinescriptlab.com', data_get(settings('general'), 'contact_email'));
        DB::table('settings')->where('key', 'general')->update(['value' => json_encode(['site_name' => 'Custom Brand'])]);
        $migration->up();
        $this->assertSame('Custom Brand', data_get(settings('general'), 'site_name'));
    }

    public function test_configured_display_name_retires_legacy_app_names_without_changing_environment_identity(): void
    {
        $this->assertSame('Tradeless', config('app.name'));
        $this->assertStringNotContainsString('PinescriptLab — Strategy Analyzer', file_get_contents(base_path('../assets/landing/js/analyzer.js')));
    }
}
