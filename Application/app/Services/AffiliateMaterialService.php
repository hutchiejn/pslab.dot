<?php

namespace App\Services;

use App\Models\AffiliateMaterial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AffiliateMaterialService
{
    public function save(AffiliateMaterial $material, array $data, ?UploadedFile $file, ?UploadedFile $thumbnail): AffiliateMaterial
    {
        $disk = Storage::disk('local');
        $oldPaths = [];
        $newPaths = [];
        $material->fill(collect($data)->only(['title', 'description', 'category', 'is_published'])->all());

        try {
            if ($file) {
                $path = $file->store('affiliate-materials/files', 'local');
                throw_unless($path, new \RuntimeException('The creative could not be stored. Please try again.'));
                $newPaths[] = $path;
                $oldPaths[] = $material->file_path;
                $dimensions = @getimagesize($file->getRealPath());
                $material->fill([
                    'file_path' => $path,
                    'format' => strtolower($file->extension()),
                    'size' => $file->getSize(),
                    'width' => $dimensions ? $dimensions[0] : null,
                    'height' => $dimensions ? $dimensions[1] : null,
                ]);
            }
            if ($thumbnail) {
                $path = $thumbnail->store('affiliate-materials/thumbnails', 'local');
                throw_unless($path, new \RuntimeException('The thumbnail could not be stored. Please try again.'));
                $newPaths[] = $path;
                $oldPaths[] = $material->thumbnail_path;
                $material->thumbnail_path = $path;
            }
            DB::transaction(fn () => $material->save());
        } catch (\Throwable $exception) {
            $disk->delete($newPaths);
            throw $exception;
        }

        $disk->delete(array_values(array_filter($oldPaths)));

        return $material;
    }

    public function delete(AffiliateMaterial $material): void
    {
        $paths = array_values(array_filter([$material->file_path, $material->thumbnail_path]));
        $material->delete();
        Storage::disk('local')->delete($paths);
    }

    public function fileResponse(AffiliateMaterial $material, bool $preview = false)
    {
        $path = $preview && $material->thumbnail_path ? $material->thumbnail_path : $material->file_path;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404, 'This material is temporarily unavailable.');
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $preview
            ? $disk->response($path, null, $headers)
            : $disk->download($path, \Illuminate\Support\Str::slug($material->title) . '.' . $material->format, $headers);
    }
}
