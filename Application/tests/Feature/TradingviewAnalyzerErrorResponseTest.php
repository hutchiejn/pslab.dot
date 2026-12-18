<?php

namespace Tests\Feature;

use App\Services\Trading\ExcelFileParserService;
use App\Services\Trading\Exceptions\MissingColumnsException;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TradingviewAnalyzerErrorResponseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware();
    }

    public function test_upload_returns_allowlisted_validation_message_for_known_parser_errors(): void
    {
        $this->mock(ExcelFileParserService::class, function ($mock) {
            $mock->shouldReceive('parse')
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

        $response = $this->postJson('/tools/tradingview-strategy-tester/upload', [
            'excel_file' => $file,
            'order_size' => 100,
            'leverage' => 10,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath(
            'message',
            'The uploaded file is missing required TradingView trade-history columns. Please export the full report and try again.'
        );
        $this->assertStringNotContainsString('api_secret', (string) $response->json('message'));
        $this->assertStringNotContainsString('internal_note', (string) $response->json('message'));
    }

    public function test_upload_does_not_return_raw_unexpected_exception_text(): void
    {
        $this->mock(ExcelFileParserService::class, function ($mock) {
            $mock->shouldReceive('parse')
                ->once()
                ->andThrow(new \RuntimeException('Spreadsheet parser failed at C:\secrets\db.env password=secret'));
        });

        $file = UploadedFile::fake()->create(
            'trades.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $response = $this->postJson('/tools/tradingview-strategy-tester/upload', [
            'excel_file' => $file,
            'order_size' => 100,
            'leverage' => 10,
        ]);

        $response->assertStatus(500);
        $response->assertJsonPath(
            'message',
            'Failed to analyze the uploaded file. Please verify the export and try again.'
        );
        $this->assertStringNotContainsString('C:\secrets\db.env', (string) $response->json('message'));
        $this->assertStringNotContainsString('password=secret', (string) $response->json('message'));
    }
}
