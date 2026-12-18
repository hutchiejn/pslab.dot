<?php

namespace Tests\Unit\Trading;

use App\Services\Trading\ExcelFileParserService;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class ExcelFileParserServiceCsvTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\TestWith([0])]
    #[\PHPUnit\Framework\Attributes\TestWith([27])]
    public function test_it_parses_tradingview_csv_exports(int $leadingColumns): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tradingview-parser-' . uniqid('', true) . '.csv';
        $header = str_repeat('Unused,', $leadingColumns) . 'Date,Type,Net P&L';
        $row = str_repeat('0,', $leadingColumns) . '2026-01-01 00:00:00,Exit,10';
        file_put_contents($path, $header . "\n" . $row . "\n");

        try {
            $file = new UploadedFile(
                $path,
                'sample-trades.csv',
                'text/csv',
                null,
                true
            );

            $parser = new ExcelFileParserService();
            $trades = $parser->parse($file);

            $this->assertCount(1, $trades);
            $this->assertSame('2026-01-01 00:00:00', $trades->all()[0]->date->format('Y-m-d H:i:s'));
            $this->assertSame(10.0, $trades->all()[0]->profitLossPercent);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }
}
