<?php

namespace Tests\Feature;

use App\Http\Controllers\User\AffiliateMaterialController;
use App\Models\Admin;
use App\Models\AffiliateMaterial;
use App\Models\User;
use App\Services\AffiliateMaterialService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesMinimalAffiliateSchema;
use Tests\TestCase;

class AffiliateMaterialsTest extends TestCase
{
    use UsesMinimalAffiliateSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalAffiliateSchema();
        (require database_path('migrations/2026_11_23_000001_create_affiliate_materials_table.php'))->up();
        Storage::fake('local');
        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureEmailIsVerified::class,
            \App\Http\Middleware\MaintenanceMode::class,
            \App\Http\Middleware\OAuthDataComplete::class,
            \App\Http\Middleware\TowFactorVerify::class,
            \App\Http\Middleware\AdminTowFactorVerify::class,
            \App\Http\Middleware\DemoMode::class,
        ]);
    }

    private function administrator(): void
    {
        $admin = new Admin(['email' => 'admin@example.test']);
        $admin->id = 1;
        $this->actingAs($admin, 'admin');
    }

    private function attributes(): array
    {
        return ['title' => 'Tradeless introduction', 'category' => 'social', 'is_published' => 1];
    }

    private function material(bool $published = true): AffiliateMaterial
    {
        return app(AffiliateMaterialService::class)->save(new AffiliateMaterial, array_merge($this->attributes(), ['is_published' => $published]), UploadedFile::fake()->image('creative.png', 1200, 628), null);
    }

    public function test_admin_can_upload_a_private_creative_and_thumbnail(): void
    {
        $this->administrator();
        $this->post(route('admin.affiliates.materials.store'), $this->attributes() + [
            'creative' => UploadedFile::fake()->image('creative.png', 1200, 628),
            'thumbnail' => UploadedFile::fake()->image('preview.jpg', 600, 314),
        ])->assertRedirect(route('admin.affiliates.materials.index'))->assertSessionHasNoErrors();
        $material = AffiliateMaterial::sole();
        $this->assertTrue($material->is_published);
        $this->assertSame(1200, $material->width);
        $this->assertSame(628, $material->height);
        Storage::disk('local')->assertExists([$material->file_path, $material->thumbnail_path]);
        $this->assertStringStartsWith('affiliate-materials/', $material->file_path);
    }

    public function test_upload_rejects_unsafe_files_oversized_files_and_invalid_categories(): void
    {
        $this->administrator();
        foreach ([
            ['creative' => UploadedFile::fake()->create('script.html', 1, 'text/html')],
            ['creative' => UploadedFile::fake()->image('script.php')],
            ['creative' => UploadedFile::fake()->image('big.png')->size(20481)],
            ['category' => 'unknown', 'creative' => UploadedFile::fake()->image('ok.png')],
            ['thumbnail' => UploadedFile::fake()->create('script.svg', 1, 'image/svg+xml'), 'creative' => UploadedFile::fake()->image('ok.png')],
        ] as $invalid) {
            $this->post(route('admin.affiliates.materials.store'), array_merge($this->attributes(), $invalid))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('affiliate_materials', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_regular_users_cannot_manage_materials(): void
    {
        $this->actingAs(User::create(['email' => 'affiliate@example.test', 'status' => true]));
        $this->post(route('admin.affiliates.materials.store'), $this->attributes())->assertRedirect(route('admin.login'));
        $this->assertDatabaseCount('affiliate_materials', 0);
    }

    public function test_guest_cannot_preview_or_download_even_with_a_known_id(): void
    {
        $material = $this->material();
        foreach (['preview', 'download'] as $action) {
            $this->get(route('user.settings.affiliate.materials.' . $action, $material))->assertRedirect(route('login'));
        }
    }

    public function test_only_published_materials_can_be_downloaded_or_previewed(): void
    {
        $this->actingAs(User::create(['email' => 'affiliate@example.test', 'status' => true]));
        $material = $this->material(false);
        foreach (['preview', 'download'] as $action) {
            $this->getJson(route('user.settings.affiliate.materials.' . $action, $material))->assertNotFound();
        }
        $material->update(['is_published' => true]);
        $response = $this->get(route('user.settings.affiliate.materials.download', $material));
        $response->assertOk()->assertDownload('tradeless-introduction.png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get(route('user.settings.affiliate.materials.preview', $material))->assertOk()->assertHeader('Content-Type', 'image/png');
        $material->update(['is_published' => false]);
        $this->getJson(route('user.settings.affiliate.materials.download', $material))->assertNotFound();
    }

    public function test_search_and_category_never_include_unpublished_materials(): void
    {
        $visible = $this->material();
        $this->material(false);
        $other = $this->material();
        $other->update(['category' => 'brand', 'title' => 'Brand logo']);
        $view = app(AffiliateMaterialController::class)->index(Request::create('/', 'GET', ['q' => 'introduction', 'category' => 'social']));
        $this->assertSame([$visible->id], $view->getData()['materials']->pluck('id')->all());
    }

    public function test_replacement_and_delete_remove_only_the_material_files(): void
    {
        $this->administrator();
        $material = $this->material();
        $other = $this->material();
        $original = $material->file_path;
        $this->put(route('admin.affiliates.materials.update', $material), $this->attributes() + ['creative' => UploadedFile::fake()->image('replacement.jpg', 500, 500)])->assertSessionHasNoErrors();
        $material->refresh();
        Storage::disk('local')->assertMissing($original);
        Storage::disk('local')->assertExists([$material->file_path, $other->file_path]);
        $this->assertSame(500, $material->width);
        $this->delete(route('admin.affiliates.materials.destroy', $material))->assertRedirect(route('admin.affiliates.materials.index'));
        Storage::disk('local')->assertMissing($material->file_path);
        Storage::disk('local')->assertExists($other->file_path);
        $this->assertDatabaseMissing('affiliate_materials', ['id' => $material->id]);
    }

    public function test_missing_files_fail_closed(): void
    {
        $this->actingAs(User::create(['email' => 'affiliate@example.test', 'status' => true]));
        $material = $this->material();
        Storage::disk('local')->delete($material->file_path);
        $this->getJson(route('user.settings.affiliate.materials.download', $material))->assertNotFound();
    }

    public function test_admin_and_affiliate_templates_render_real_asset_metadata_without_storage_paths(): void
    {
        \Illuminate\Support\Facades\Schema::create('exchanges', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('driver')->nullable();
            $table->boolean('is_visible')->default(false);
        });
        $this->actingAs(User::create(['email' => 'affiliate@example.test', 'status' => true]));
        $material = $this->material();
        $renderContent = fn ($name, $data) => \Illuminate\Support\Facades\Blade::render(
            preg_replace('/@extends\([^\n]+\)/', '', file_get_contents(resource_path('views/' . str_replace('.', '/', $name) . '.blade.php'))) . '@yield("content")',
            $data + ['errors' => new \Illuminate\Support\ViewErrorBag]
        );
        $index = $renderContent('admin.affiliates.materials.index', ['materials' => AffiliateMaterial::paginate()]);
        $this->assertStringContainsString($material->title, $index);
        $this->assertStringContainsString('vironeer-able-to-delete', $index);
        $form = $renderContent('admin.affiliates.materials.form', ['material' => $material]);
        $this->assertStringContainsString('Published to affiliates', $form);
        $this->assertStringContainsString('multipart/form-data', $form);
        $library = $renderContent('user.settings.affiliate-materials', ['materials' => AffiliateMaterial::published()->paginate()]);
        $this->assertStringContainsString('1200 × 628 px', $library);
        $this->assertStringContainsString(route('user.settings.affiliate.materials.download', $material), $library);
        $this->assertStringNotContainsString($material->file_path, $library);
    }
}
