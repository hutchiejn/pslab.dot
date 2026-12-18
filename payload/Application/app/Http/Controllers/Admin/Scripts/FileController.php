<?php

namespace App\Http\Controllers\Admin\Scripts;

use App\Http\Controllers\Controller;
use App\Methods\ImageToWebp;
use App\Methods\Watermark;
use App\Models\ScriptCategory;
use App\Models\StorageProvider;
use App\Models\UploadedFile;
use App\Traits\InteractWithFileStorage;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Vironeer\ChunkUpload\Handler\HandlerFactory;
use Vironeer\ChunkUpload\Receiver\FileReceiver;

class FileController extends Controller
{
    use InteractWithFileStorage;

    public function upload(Request $request, $category_id)
    {
        if (demoMode()) {
            return $this->error('Some features are disabled in the demo version');
        }

        $incomingFile = $request->file('file');
        if (!$incomingFile) {
            return $this->error(admin_lang('Failed to receive the uploaded file'));
        }

        $originalFileName = $incomingFile->getClientOriginalName();

        if (strip_tags($originalFileName) !== $originalFileName) {
            return $this->error(admin_lang('The file name contain blocked patterns'));
        }

        if (preg_match('/\{\{[^}]*\}\}|{!![^}]*!!}|<\?php|\{\}|\{[^}]*\}/', $originalFileName)) {
            return $this->error(admin_lang('The file name contain blocked patterns'));
        }

        $category = ScriptCategory::find($category_id);
        if (!$category) {
            return $this->error(admin_lang('Invalid category'));
        }

        $categoryId = $category->id;

        // Prevent duplicate active uploads only. Expired records should not block re-upload.
        $uploadedFileExists = UploadedFile::where('name', $originalFileName)
            ->where('category_id', $categoryId)
            ->notExpired()
            ->first();
        if ($uploadedFileExists) {
            return $this->error(admin_lang('You cannot attach the same file twice'));
        }

        $convertedPath = null;
        try {
            $storageProvider = storageProvider();
            if (!$storageProvider) {
                return $this->error(admin_lang('Unavailable storage provider'));
            }

            // Check if this is a chunked upload
            $isChunkedUpload = $request->has('dzuuid') || $request->has('chunk') || $request->has('chunks');
            
            if ($isChunkedUpload) {
                // Use chunk upload library for chunked uploads
                $receiver = new FileReceiver('file', $request, HandlerFactory::classFromRequest($request));
                if ($receiver->isUploaded() === false) {
                    return $this->error(admin_lang('Failed to upload (:filename)', ['filename' => $originalFileName]));
                }

                $save = $receiver->receive();
                if (!$save->isFinished()) {
                    return response()->json([
                        'type' => 'chunk',
                        'progress' => $save->handler()->getPercentageDone(),
                    ]);
                }

                $file = $save->getFile();
            } else {
                // Use direct file upload for non-chunked uploads
                $file = $request->file('file');
                if (!$file || !$file->isValid()) {
                    return $this->error(admin_lang('Failed to upload (:filename)', ['filename' => $originalFileName]));
                }
            }
            $fileExtension = $file->getClientOriginalExtension();
            $fileMimeType = ($this->fileMimeType($fileExtension)) ? $this->fileMimeType($fileExtension) : $file->getMimeType();
            $storageMimeType = $fileMimeType;
            $fileSize = $file->getSize();

            if ($fileSize == 0) {
                return $this->error(admin_lang('Empty files cannot be uploaded'));
            }

            $itemSettings = settings('item');

            $maxFileSize = 314572800;
            if ($fileSize > $maxFileSize) {
                return $this->error(admin_lang('File is too big, Max file size :max_file_size', ['max_file_size' => formatBytes($maxFileSize)]));
            }

            if (in_array($fileMimeType, ['image/png', 'image/jpg', 'image/jpeg'])) {
                // if (isAddonActive('watermark') && @settings('watermark')->status) {
                //     $watermark = new Watermark();
                //     $file = $watermark->add($file);
                // }

                if (@$itemSettings->convert_images_webp) {
                    $webp = app(ImageToWebp::class)->convert($file);
                    if (strlen($webp) > $maxFileSize) {
                        throw new Exception(admin_lang('The converted image exceeds the file size limit'));
                    }

                    $convertedPath = tempnam(sys_get_temp_dir(), 'pslab-webp-');
                    if ($convertedPath === false || file_put_contents($convertedPath, $webp) !== strlen($webp)) {
                        throw new Exception(admin_lang('Failed to convert the image to WebP'));
                    }

                    $fileExtension = 'webp';
                    $fileMimeType = 'image/webp';
                    $fileSize = strlen($webp);
                    $name = pathinfo($originalFileName, PATHINFO_FILENAME) . '.webp';
                    $file = new HttpUploadedFile($convertedPath, $name, $fileMimeType, null, true);
                }
            }

            $processor = new $storageProvider->handler;
            $response = $processor->upload($file, 'files/scripts/', $storageMimeType);

            if ($response->type == "error") {
                return $this->error($response->message);
            }

            if ($response->type != "success") {
                return $this->error(admin_lang('Failed to upload (:filename)', ['filename' => $originalFileName]));
            }

            $uploadedFile = UploadedFile::create([
                'name' => $originalFileName,
                'mime_type' => $fileMimeType,
                'extension' => $fileExtension,
                'size' => $fileSize,
                'path' => $response->path,
                'expiry_at' => Carbon::now()->addHours(24),
                'category_id' => $categoryId,
            ]);

            if (!$uploadedFile) {
                return $this->error(admin_lang('Failed to upload (:filename)', ['filename' => $originalFileName]));
            }

            return $this->success([
                'id' => $uploadedFile->id,
                'name' => $uploadedFile->name,
                'size' => $uploadedFile->getSize(),
                'mime_type' => $uploadedFile->mime_type,
                'extension' => $uploadedFile->extension,
                'link' => $uploadedFile->getFileLink(),
                'path' => $response->path,
                'time' => $uploadedFile->created_at->diffforhumans(),
                'delete_link' => route('admin.scripts.files.delete', [$categoryId, $uploadedFile->id]),
            ]);

        } catch (Exception $e) {
            return $this->error($e->getMessage());
        } finally {
            if ($convertedPath && is_file($convertedPath)) {
                unlink($convertedPath);
            }
        }
    }

    public function loadFiles($category_id)
    {
        $uploadedFiles = UploadedFile::where('category_id', $category_id)
            ->notExpired()->select(['id', 'name'])
            ->get();

        $result = [];
        foreach ($uploadedFiles as $uploadedFile) {
            $result[$uploadedFile->id] = $uploadedFile->getShortName();
        }

        return response()->json($result);
    }

    public function deleteFile($category_id, $id)
    {
        $uploadedFile = UploadedFile::where('id', $id)
            ->where('category_id', $category_id)
            ->notExpired()
            ->first();

        if ($uploadedFile) {
            try {
                $uploadedFile->deleteFile();
                $uploadedFile->delete();
            } catch (Exception $e) {
                response()->json(['error' => $e->getMessage()]);
                return back();
            }
        }

        return response()->json([
            'success' => admin_lang('File has been deleted successfully'),
        ]);
    }
}
