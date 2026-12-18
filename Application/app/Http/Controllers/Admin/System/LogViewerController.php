<?php

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Services\System\LogViewerService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class LogViewerController extends Controller
{
    public function index(Request $request, LogViewerService $logs)
    {
        $validated = $request->validate([
            'file' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:200'],
            'level' => ['nullable', 'in:' . implode(',', LogViewerService::LEVELS)],
            'environment' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
            'cursor' => ['nullable', 'integer', 'min:0'],
        ]);

        $files = $logs->files();
        $selectedFile = $validated['file'] ?? ($files[0]['name'] ?? null);
        $result = [
            'entries' => [],
            'next_cursor' => null,
            'bytes_scanned' => 0,
            'scan_limit_reached' => false,
        ];
        $readError = null;

        if ($selectedFile !== null) {
            try {
                $result = $logs->read(
                    $selectedFile,
                    $validated,
                    (int) ($validated['cursor'] ?? 0),
                    (int) ($validated['per_page'] ?? 50)
                );
            } catch (InvalidArgumentException $exception) {
                abort(404);
            } catch (RuntimeException $exception) {
                $readError = $exception->getMessage();
            }
        }

        return response()
            ->view('admin.system.logs', [
                'files' => $files,
                'selectedFile' => $selectedFile,
                'entries' => $result['entries'],
                'nextCursor' => $result['next_cursor'],
                'bytesScanned' => $result['bytes_scanned'],
                'scanLimitReached' => $result['scan_limit_reached'],
                'levels' => LogViewerService::LEVELS,
                'readError' => $readError,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function download(Request $request, LogViewerService $logs)
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'max:255'],
        ]);

        try {
            $path = $logs->path($validated['file']);
        } catch (InvalidArgumentException $exception) {
            abort(404);
        }

        return response()->download($path, basename($path), [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function clear(Request $request, LogViewerService $logs)
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'max:255'],
        ]);

        try {
            $logs->clear($validated['file']);
        } catch (InvalidArgumentException $exception) {
            abort(404);
        } catch (RuntimeException $exception) {
            toastr()->error($exception->getMessage());

            return back();
        }

        toastr()->success(admin_lang('Log file cleared successfully'));

        return redirect()->route('admin.system.logs.index', ['file' => $validated['file']]);
    }
}
