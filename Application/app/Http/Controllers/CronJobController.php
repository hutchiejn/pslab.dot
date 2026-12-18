<?php

namespace App\Http\Controllers;

use App\Models\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Validator;

class CronJobController extends Controller
{
    public function run(Request $request)
    {
        ini_set('max_execution_time', 0);

        $cronJobSettings = settings('cronjob');
        $configuredKey = trim((string) ($cronJobSettings->key ?? ''));

        // Fail closed. An empty key disables the public cron endpoint instead of
        // turning it into an unauthenticated schedule:run trigger.
        if ($configuredKey === '') {
            return response()->json([
                'status' => 'error',
                'message' => lang('Cron Job key is not configured'),
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'key' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()->first(),
            ], 403);
        }

        $providedKey = (string) $request->input('key');
        if (!hash_equals($configuredKey, $providedKey)) {
            return response()->json([
                'status' => 'error',
                'message' => lang('Invalid Cron Job Key'),
            ], 403);
        }

        Artisan::call('schedule:run');

        Settings::updateSettings('cronjob', ['last_execution' => Carbon::now()]);

        return response()->json([
            'status' => 'success',
            'message' => lang('Cron Job executed successfully'),
        ], 200);
    }
}
