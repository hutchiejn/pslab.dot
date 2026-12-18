<?php

namespace App\Http\Controllers\Storage;

use App\Http\Controllers\Controller;
use App\Traits\InteractWithFileStorage;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Storage;

class DigitaloceanController extends Controller
{
    use InteractWithFileStorage;

    public $disk;

    public function __construct()
    {
        $this->disk = Storage::disk('digitalocean');
    }

    public static function setCredentials($data)
    {
        setEnv('DGL_SPACES_ACCESS_KEY_ID', $data->credentials->access_key_id);
        setEnv('DGL_SPACES_SECRET_ACCESS_KEY', $data->credentials->secret_access_key);
        setEnv('DGL_SPACES_DEFAULT_REGION', $data->credentials->default_region);
        setEnv('DGL_SPACES_BUCKET', $data->credentials->bucket);
        setEnv('DGL_SPACES_ENDPOINT', $data->credentials->endpoint);
        setEnv('DGL_SPACES_URL', $data->credentials->url);
    }

    public function upload($file, $path)
    {
        try {
            $filename = $this->generateUniqueFileName($file);
            $path = $path . $filename;
            $upload = $this->disk->put($path, fopen($file, 'r+'), 'public');
            if ($upload) {
                return $this->success([
                    "filename" => $filename,
                    "path" => $path,
                ]);
            } else {
                return $this->error(admin_lang('The file upload failed due to an error in the storage provider'));
            }
        } catch (Exception $e) {
            return $this->error(admin_lang('The file upload failed due to an error in the storage provider'));
        }
    }

    public function download($path, $filename)
    {
        try {
            if ($this->disk->has($path)) {
                $downloadLink = $this->disk->temporaryUrl($path, Carbon::now()->addHour(), [
                    'ResponseContentDisposition' => 'attachment; filename="' . $filename . '"',
                ]);
                return redirect($downloadLink);
            } else {
                return $this->error(__('The requested file does not exist'), 'file system');
            }
        } catch (Exception $e) {
            return $this->error(__('The download failed due to an error on the storage provider'), 'file system');
        }
    }

    public function delete($path)
    {
        if ($this->disk->has($path)) {
            $this->disk->delete($path);
        }
        return true;
    }

}
