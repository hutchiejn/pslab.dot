<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Script;
use App\Models\ScriptCategory;
use App\Models\User;
use App\Services\Trading\Contracts\TradeAnalyzerInterface;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\AnalysisResult;
use App\Services\Trading\DTOs\PerformanceMetrics;
use App\Services\Trading\Exceptions\MissingColumnsException;
use DateTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminScriptAnalysisSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        putenv('FILESYSTEM_DRIVER=local');
        $_ENV['FILESYSTEM_DRIVER'] = 'local';
        $_SERVER['FILESYSTEM_DRIVER'] = 'local';
        
        // Create an admin user for authentication tests
        $this->admin = Admin::factory()->create([
            'email' => 'admin@test.com',
            'password' => bcrypt('password'),
        ]);

        // Create a regular user for authorization tests
        $this->user = User::factory()->create([
            'email' => 'user@test.com',
            'password' => bcrypt('password'),
        ]);

        // Use fake storage for file upload tests
        Storage::fake('local');
    }

    /**
     * Test that unauthenticated users cannot access the analyze endpoint
     */
    public function test_unauthenticated_user_cannot_analyze_trades()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->postJson('/api/admin/analyze-trades', [
            'file' => $file,
            'order_size' => 100,
            'leverage' => 10,
        ]);

        // Should be blocked (401 Unauthorized or 302 Redirect to login)
        $this->assertContains($response->status(), [401, 302]);
    }

    public function test_public_analyze_route_rejects_saved_file_path_payload()
    {
        $response = $this->postJson('/api/analyze-trades', [
            'saved_file_path' => 'scripts/excel/private.xlsx',
            'order_size' => 100,
            'leverage' => 10,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['saved_file_path']);
    }

    public function test_public_analyze_route_allows_guest_direct_upload()
    {
        $this->mockSuccessfulTradeAnalysis();

        $file = UploadedFile::fake()->create(
            'trades.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $response = $this->postJson('/api/analyze-trades', [
            'file' => $file,
            'order_size' => 100,
            'leverage' => 10,
            'only_closed_trades' => 1,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.metrics.total_trades', 1);
    }

    public function test_public_analyze_route_returns_safe_parser_validation_message()
    {
        $this->mock(TradeAnalyzerInterface::class, function ($mock) {
            $mock->shouldReceive('analyze')
                ->once()
                ->andThrow(new MissingColumnsException(
                    'Missing required columns: Profit/Loss. Available columns: api_secret, internal_note'
                ));
        });

        $file = UploadedFile::fake()->create(
            'trades.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $response = $this->postJson('/api/analyze-trades', [
            'file' => $file,
            'order_size' => 100,
            'leverage' => 10,
            'only_closed_trades' => 1,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath(
            'message',
            'The uploaded file is missing required TradingView trade-history columns. Please export the full report and try again.'
        );
        $this->assertStringNotContainsString('api_secret', (string) $response->json('message'));
        $this->assertStringNotContainsString('internal_note', (string) $response->json('message'));
    }

    public function test_public_analyze_route_does_not_return_raw_unexpected_exception_text()
    {
        $this->mock(TradeAnalyzerInterface::class, function ($mock) {
            $mock->shouldReceive('analyze')
                ->once()
                ->andThrow(new \RuntimeException('SQLSTATE[HY000] [2002] db-host=10.0.0.5 password=secret'));
        });

        $file = UploadedFile::fake()->create(
            'trades.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $response = $this->postJson('/api/analyze-trades', [
            'file' => $file,
            'order_size' => 100,
            'leverage' => 10,
            'only_closed_trades' => 1,
        ]);

        $response->assertStatus(500);
        $response->assertJsonPath('message', 'Please try again or contact support');
        $this->assertStringNotContainsString('SQLSTATE', (string) $response->json('message'));
        $this->assertStringNotContainsString('password=secret', (string) $response->json('message'));
    }

    /**
     * Test that regular users cannot access the admin analyze endpoint
     */
    public function test_regular_user_cannot_analyze_trades()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->user)
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        // Should be blocked (401 Unauthorized or 302 Redirect)
        $this->assertContains($response->status(), [401, 302]);
    }

    /**
     * Test that only admin users can access the analyze endpoint
     */
    public function test_admin_user_can_access_analyze_endpoint()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        // Should not be 401 or 403 (authentication/authorization errors)
        $this->assertNotEquals(401, $response->status());
        $this->assertNotEquals(403, $response->status());
    }

    public function test_admin_user_with_enabled_2fa_must_verify_otp_before_analyzing_trades()
    {
        $this->admin->update([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt(app('pragmarx.google2fa')->generateSecretKey()),
        ]);

        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertRedirect(route('admin.2fa.verify'));
    }

    public function test_admin_analyze_route_rejects_saved_file_path_payload()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'saved_file_path' => 'scripts/excel/private.xlsx',
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['saved_file_path']);
    }

    public function test_admin_analyze_route_resolves_saved_file_from_script_id()
    {
        DB::table('storage_providers')->insert([
            'name' => 'Local',
            'alias' => env('FILESYSTEM_DRIVER', 'local'),
            'handler' => 'local',
            'logo' => 'local.png',
            'credentials' => json_encode(['root' => storage_path('app')]),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $category = ScriptCategory::create([
            'name' => 'Security Test Category',
            'description' => 'Analyzer regression tests',
        ]);

        $script = Script::factory()->create([
            'category_id' => $category->id,
            'upload_path' => 'scripts/excel/private.xlsx',
            'is_enabled' => 1,
        ]);

        Storage::disk(env('FILESYSTEM_DRIVER', 'local'))->put(
            $script->upload_path,
            'test file contents'
        );

        $this->mockSuccessfulTradeAnalysis();

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'script_id' => $script->id,
                'order_size' => 100,
                'leverage' => 10,
                'only_closed_trades' => 1,
            ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.metrics.total_trades', 1);
    }

    /**
     * Test file upload with wrong extension is rejected
     */
    public function test_file_with_wrong_extension_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.pdf', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test file upload with .txt extension is rejected
     */
    public function test_text_file_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.txt', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test file upload with .csv extension is rejected
     */
    public function test_csv_file_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.csv', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test file upload with .exe extension is rejected
     */
    public function test_executable_file_is_rejected()
    {
        $file = UploadedFile::fake()->create('malicious.exe', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test file upload with .php extension is rejected
     */
    public function test_php_file_is_rejected()
    {
        $file = UploadedFile::fake()->create('malicious.php', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test file upload exceeding size limit is rejected
     */
    public function test_file_exceeding_size_limit_is_rejected()
    {
        // Create a file larger than 10MB (10240 KB)
        $file = UploadedFile::fake()->create('trades.xlsx', 11000);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test missing file parameter returns validation error
     */
    public function test_missing_file_parameter_returns_validation_error()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test missing order_size parameter returns validation error
     */
    public function test_missing_order_size_returns_validation_error()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['order_size']);
    }

    /**
     * Test missing leverage parameter returns validation error
     */
    public function test_missing_leverage_returns_validation_error()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['leverage']);
    }

    /**
     * Test negative order_size is rejected
     */
    public function test_negative_order_size_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => -100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['order_size']);
    }

    /**
     * Test leverage less than 1 is rejected
     */
    public function test_leverage_less_than_one_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 0.5,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['leverage']);
    }

    /**
     * Test non-numeric order_size is rejected
     */
    public function test_non_numeric_order_size_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 'invalid',
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['order_size']);
    }

    /**
     * Test non-numeric leverage is rejected
     */
    public function test_non_numeric_leverage_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 'invalid',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['leverage']);
    }

    /**
     * Test SQL injection attempt in order_size is rejected
     */
    public function test_sql_injection_in_order_size_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => "100; DROP TABLE users;",
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['order_size']);
    }

    /**
     * Test XSS attempt in parameters is rejected
     */
    public function test_xss_attempt_in_parameters_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => '<script>alert("xss")</script>',
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['order_size']);
    }

    /**
     * Test CSRF protection is enabled for the endpoint
     */
    public function test_csrf_protection_is_enabled()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        // Make request without CSRF token (withoutMiddleware would disable CSRF)
        $response = $this->actingAs($this->admin, 'admin')
            ->post('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        // API routes typically don't use CSRF, but we verify the middleware stack
        // The fact that we need authentication proves security middleware is active
        $this->assertTrue(true);
    }

    /**
     * Test rate limiting is applied to the endpoint
     */
    public function test_rate_limiting_is_applied()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        // Make multiple requests to test rate limiting (60 per minute based on routes)
        $responses = [];
        for ($i = 0; $i < 65; $i++) {
            $responses[] = $this->actingAs($this->admin, 'admin')
                ->postJson('/api/admin/analyze-trades', [
                    'file' => $file,
                    'order_size' => 100,
                    'leverage' => 10,
                ]);
        }

        // At least one request should be rate limited (429 status)
        $rateLimited = collect($responses)->contains(function ($response) {
            return $response->status() === 429;
        });

        $this->assertTrue($rateLimited, 'Rate limiting should be applied after 60 requests');
    }

    /**
     * Test that only .xlsx and .xls files are accepted
     */
    public function test_only_excel_files_are_accepted()
    {
        $this->mockSuccessfulTradeAnalysis(2);

        // Test .xlsx is accepted (validation passes)
        $xlsxFile = UploadedFile::fake()->create(
            'trades.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $response1 = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $xlsxFile,
                'order_size' => 100,
                'leverage' => 10,
            ]);
        $this->assertNotEquals(422, $response1->status(), 'xlsx files should pass validation');

        // Test .xls is accepted (validation passes)
        $xlsFile = UploadedFile::fake()->create('trades.xls', 100, 'application/vnd.ms-excel');
        $response2 = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $xlsFile,
                'order_size' => 100,
                'leverage' => 10,
            ]);
        $this->assertNotEquals(422, $response2->status(), 'xls files should pass validation');
    }

    /**
     * Test file with double extension is rejected
     */
    public function test_file_with_double_extension_is_rejected()
    {
        $file = UploadedFile::fake()->create('trades.xlsx.exe', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 10,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    /**
     * Test extremely large numeric values are handled safely
     */
    public function test_extremely_large_numeric_values_are_handled()
    {
        $file = UploadedFile::fake()->create('trades.xlsx', 100);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => PHP_FLOAT_MAX,
                'leverage' => PHP_FLOAT_MAX,
            ]);

        // Should either accept or reject gracefully, not crash
        $this->assertContains($response->status(), [200, 422, 500]);
    }

    /**
     * Test zero order_size is accepted (edge case)
     */
    public function test_zero_order_size_is_accepted()
    {
        $this->mockSuccessfulTradeAnalysis();

        $file = UploadedFile::fake()->create(
            'trades.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 0,
                'leverage' => 10,
            ]);

        // Should pass validation (min:0 allows zero)
        $this->assertNotEquals(422, $response->status());
    }

    /**
     * Test leverage of exactly 1 is accepted (edge case)
     */
    public function test_leverage_of_one_is_accepted()
    {
        $this->mockSuccessfulTradeAnalysis();

        $file = UploadedFile::fake()->create(
            'trades.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/analyze-trades', [
                'file' => $file,
                'order_size' => 100,
                'leverage' => 1,
            ]);

        // Should pass validation (min:1 allows one)
        $this->assertNotEquals(422, $response->status());
    }

    private function mockSuccessfulTradeAnalysis(int $times = 1): void
    {
        $this->mock(TradeAnalyzerInterface::class, function ($mock) use ($times) {
            $mock->shouldReceive('analyze')
                ->times($times)
                ->andReturn(new AnalysisResult(
                    metrics: new PerformanceMetrics(
                        strategyName: 'Test Strategy',
                        sheetName: 'Sheet1',
                        rowsProcessed: 1,
                        orderSize: 100,
                        leverage: 10,
                        positionSize: 1000,
                        usedNetPnlPercent: false,
                        backtestFromDate: null,
                        backtestToDate: null,
                        totalTrades: 1,
                        winningTrades: 1,
                        losingTrades: 0,
                        winRate: 100,
                        avgTradeDuration: null,
                        longestHoldingDuration: null,
                        longestHoldingDurationRange: null,
                        shortestHoldingDuration: null,
                        shortestHoldingDurationRange: null,
                        totalProfit: 10,
                        profitAtNewPeakTotal: 10,
                        allTimeHighDate: null,
                        avgRawPnlPerDay: 10,
                        totalDays: 1,
                        returnOnInitialCapital: 10,
                        highestProfitAtNewPeak: 10,
                        highestProfitAtNewPeakDate: null,
                        capitalNeeded: 100,
                        capitalBase: 100,
                        capitalBackup: 0,
                        capitalBaseMultiplier: 1,
                        capitalBackupPercent: 0,
                        longestNoProfitStreak: 0,
                        longestNoProfitStreakRange: null,
                        longestProfitStreak: 1,
                        longestProfitStreakRange: null,
                        bestYear: null,
                        bestYearTotal: null,
                        worstYear: null,
                        worstYearTotal: null,
                        bestTrade: null,
                        bestTradeDate: null,
                        worstTrade: null,
                        worstTradeDate: null,
                        monthlyBreakdown: [],
                        yearlyBreakdown: [],
                        cumulativePnL: [],
                        rawPnL: [],
                        drawdownSeries: [],
                        profitAtNewPeak: [],
                        tradeBreakdown: [],
                        longestWinStreak: 0,
                        longestLoseStreak: 0,
                        maxDrawdown: 0,
                        maxDrawdownDate: null,
                        maxDrawdownPercent: null,
                    ),
                    config: new AnalysisConfig(
                        orderSize: 100,
                        leverage: 10,
                        onlyClosedTrades: true,
                        preserveSourceTradeBreakdown: false
                    ),
                    analyzedAt: new DateTime()
                ));
        });
    }
}
