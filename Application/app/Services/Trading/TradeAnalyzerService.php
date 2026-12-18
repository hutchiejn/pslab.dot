<?php

namespace App\Services\Trading;

use App\Services\Trading\Contracts\TradeAnalyzerInterface;
use App\Services\Trading\Contracts\FileParserInterface;
use App\Services\Trading\Contracts\MetricsCalculatorInterface;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\AnalysisResult;
use App\Services\Trading\Exceptions\InvalidFileFormatException;
use App\Services\Trading\Exceptions\EmptyDatasetException;

class TradeAnalyzerService implements TradeAnalyzerInterface
{
    public function __construct(
        private FileParserInterface $parser,
        private MetricsCalculatorInterface $calculator
    ) {}
    
    /**
     * Analyze uploaded trading file
     * 
     * @param \Illuminate\Http\UploadedFile $file
     * @param AnalysisConfig $config
     * @return AnalysisResult
     * @throws \App\Services\Trading\Exceptions\InvalidFileFormatException
     * @throws \App\Services\Trading\Exceptions\EmptyDatasetException
     */
    public function analyze($file, AnalysisConfig $config): AnalysisResult
    {
        // Validate file format
        if (!$this->parser->validateFormat($file)) {
            throw new InvalidFileFormatException('File must be .xlsx or .xls format');
        }
        
        // Parse file
        $trades = $this->parser->parse($file);
        
        // Validate we have trades
        if (count($trades) === 0) {
            throw new EmptyDatasetException();
        }
        
        // Calculate metrics
        $metrics = $this->calculator->calculate($trades, $config);
        $profitFactor = $this->extractProfitFactorFromExcel($file);
        $maxDrawdownPercent = $this->extractMaxDrawdownPercentFromExcel($file);
        
        // Return result
        return new AnalysisResult(
            metrics: $metrics,
            config: $config,
            analyzedAt: new \DateTime(),
            profitFactor: $profitFactor,
            maxDrawdownPercent: $maxDrawdownPercent
        );
    }

    private function extractProfitFactorFromExcel(\Illuminate\Http\UploadedFile $file): ?float
    {
        try {
            $filePath = $file->getRealPath() ?: $file->getPathname();

            if (empty($filePath) || !file_exists($filePath)) {
                return null;
            }

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);

            $sheetNames = ['Risk-adjusted performance', 'Risk adjusted performance', 'Risk-Adjusted Performance'];
            $sheet = null;

            foreach ($sheetNames as $sheetName) {
                try {
                    $sheet = $spreadsheet->getSheetByName($sheetName);
                    if ($sheet) {
                        break;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }

            if (!$sheet) {
                return null;
            }

            for ($row = 1; $row <= 20; $row++) {
                $cellA = $sheet->getCell('A' . $row)->getValue();

                if ($cellA && is_string($cellA)) {
                    $normalized = strtolower(trim($cellA));

                    if (strpos($normalized, 'profit') !== false && strpos($normalized, 'factor') !== false) {
                        $value = $sheet->getCell('B' . $row)->getValue();

                        if (is_numeric($value)) {
                            return (float) $value;
                        }
                    }
                }
            }

            return null;
        } catch (\Exception $e) {
            \Log::error('Failed to extract profit factor from Excel (analysis): ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Extract Max Drawdown Percentage from Excel Performance sheet
     * Looks for "Max equity drawdown as % of initial capital (intrabar)" in column A
     * and returns the percentage value from column C
     */
    private function extractMaxDrawdownPercentFromExcel(\Illuminate\Http\UploadedFile $file): ?float
    {
        try {
            $filePath = $file->getRealPath() ?: $file->getPathname();

            if (empty($filePath) || !file_exists($filePath)) {
                return null;
            }

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);

            // Try to get the Performance sheet
            $sheetNames = ['Performance'];
            $sheet = null;

            foreach ($sheetNames as $sheetName) {
                try {
                    $sheet = $spreadsheet->getSheetByName($sheetName);
                    if ($sheet) {
                        break;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }

            if (!$sheet) {
                return null;
            }

            // Search for "Max equity drawdown as % of initial capital (intrabar)" in column A
            // The percentage value is in column C
            for ($row = 1; $row <= 50; $row++) {
                $cellA = $sheet->getCell('A' . $row)->getValue();

                if ($cellA && is_string($cellA)) {
                    $normalized = strtolower(trim($cellA));

                    // Look for the specific max drawdown metric
                    if (strpos($normalized, 'max equity drawdown') !== false && 
                        strpos($normalized, '% of initial capital') !== false &&
                        strpos($normalized, 'intrabar') !== false) {
                        
                        // Get value from column C (percentage column)
                        $value = $sheet->getCell('C' . $row)->getValue();

                        if (is_numeric($value)) {
                            return (float) $value;
                        }
                    }
                }
            }

            return null;
        } catch (\Exception $e) {
            \Log::error('Failed to extract max drawdown percent from Excel: ' . $e->getMessage());
            return null;
        }
    }
}
