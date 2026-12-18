<?php

namespace App\Services\Trading;

use App\Models\Script;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ScriptUploadFileResolver
{
    public function createTemporaryUploadFile(
        Script $script,
        ?string &$tempPath,
        string $prefix = 'strategy_perf_'
    ): UploadedFile {
        $uploadPath = ltrim((string) $script->upload_path, '/\\');

        if ($uploadPath === '') {
            throw new \RuntimeException('Trading data file path is missing.');
        }

        $fileContents = $this->resolveFileContents($uploadPath);
        $extension = pathinfo($uploadPath, PATHINFO_EXTENSION) ?: 'xlsx';

        $rawTempPath = tempnam(sys_get_temp_dir(), $prefix);
        if ($rawTempPath === false) {
            throw new \RuntimeException('Unable to create a temporary analysis file.');
        }

        $tempPath = $rawTempPath . '.' . $extension;
        @unlink($rawTempPath);

        file_put_contents($tempPath, $fileContents);

        return new UploadedFile(
            $tempPath,
            basename($uploadPath),
            mime_content_type($tempPath) ?: null,
            null,
            true
        );
    }

    protected function resolveFileContents(string $uploadPath): string
    {
        $storageProvider = storageProvider();
        if ($storageProvider) {
            $disk = Storage::disk($storageProvider->alias);
            if ($disk->exists($uploadPath)) {
                return $disk->get($uploadPath);
            }
        }

        foreach ($this->localPathCandidates($uploadPath) as $candidatePath) {
            if (is_file($candidatePath)) {
                $contents = file_get_contents($candidatePath);
                if ($contents !== false) {
                    return $contents;
                }
            }
        }

        throw new \RuntimeException('Trading data file not found in configured storage or local storage.');
    }

    protected function localPathCandidates(string $uploadPath): array
    {
        return array_values(array_unique([
            storage_path('app/' . $uploadPath),
            storage_path('app/public/' . $uploadPath),
            public_path($uploadPath),
            base_path($uploadPath),
        ]));
    }
}
