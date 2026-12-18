<?php

namespace Tests\Unit\Services\Trading;

use App\Models\Script;
use App\Services\Trading\ScriptUploadFileResolver;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ScriptUploadFileResolverTest extends TestCase
{
    use RefreshDatabase;
    public function test_it_falls_back_to_local_storage_app_files_when_no_storage_provider_is_configured(): void
    {
        $relativePath = 'scripts/excel/unit-test-resolver.csv';
        $absolutePath = storage_path('app/' . $relativePath);
        $directory = dirname($absolutePath);

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($absolutePath, "date,pnl\n2026-04-01,1.25\n");

        $script = new Script([
            'upload_path' => $relativePath,
        ]);

        $resolver = app(ScriptUploadFileResolver::class);
        $tempPath = null;

        try {
            $uploadedFile = $resolver->createTemporaryUploadFile($script, $tempPath, 'resolver_test_');

            $this->assertNotNull($tempPath);
            $this->assertFileExists($tempPath);
            $this->assertSame('unit-test-resolver.csv', $uploadedFile->getClientOriginalName());
            $this->assertSame("date,pnl\n2026-04-01,1.25\n", file_get_contents($tempPath));
        } finally {
            if ($tempPath && file_exists($tempPath)) {
                @unlink($tempPath);
            }

            if (file_exists($absolutePath)) {
                @unlink($absolutePath);
            }
        }
    }
}
