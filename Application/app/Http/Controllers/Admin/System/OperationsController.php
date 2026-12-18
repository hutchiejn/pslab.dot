<?php

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Services\System\SystemOperationsMonitorService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;

class OperationsController extends Controller
{
    public function index(SystemOperationsMonitorService $monitor, ConsoleKernel $consoleKernel)
    {
        if (method_exists($consoleKernel, 'resolveConsoleSchedule')) {
            $consoleKernel->resolveConsoleSchedule();
        }

        return view('admin.system.operations', array_merge(
            $monitor->dashboard(),
            ['refreshedAt' => now()]
        ));
    }

    public function run(
        string $taskKey,
        SystemOperationsMonitorService $monitor,
        ConsoleKernel $consoleKernel
    ) {
        if (method_exists($consoleKernel, 'resolveConsoleSchedule')) {
            $consoleKernel->resolveConsoleSchedule();
        }

        $result = $monitor->rerunScheduledTask($taskKey, $consoleKernel);

        if ($result['success']) {
            toastr()->success(admin_lang($result['message']));
        } else {
            toastr()->error(admin_lang($result['message']));
        }

        return redirect()->route('admin.system.operations.index');
    }
}
