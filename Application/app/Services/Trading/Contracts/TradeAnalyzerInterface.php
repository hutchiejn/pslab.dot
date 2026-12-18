<?php

namespace App\Services\Trading\Contracts;

use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\AnalysisResult;

interface TradeAnalyzerInterface
{
    /**
     * Analyze uploaded trading file
     * 
     * @param \Illuminate\Http\UploadedFile $file
     * @param AnalysisConfig $config
     * @return AnalysisResult
     * @throws \App\Services\Trading\Exceptions\AnalysisException
     */
    public function analyze($file, AnalysisConfig $config): AnalysisResult;
}
