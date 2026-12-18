<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SalesNotificationCustomer;
use App\Models\SalesNotificationSetting;
use App\Services\SalesNotificationCustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesNotificationController extends Controller
{
    public function __construct(
        private readonly SalesNotificationCustomerService $salesNotificationCustomerService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $payloadSettings = $this->salesNotificationCustomerService->transformSettings(
            $this->salesNotificationCustomerService->settings()
        );

        if (!$payloadSettings['is_enabled']) {
            return response()->json([
                'enabled' => false,
                'mode' => $payloadSettings['mode'],
                'settings' => $payloadSettings,
                'notifications' => [],
            ]);
        }

        if ($payloadSettings['mode'] !== SalesNotificationSetting::MODE_MANUAL) {
            return response()->json([
                'enabled' => false,
                'mode' => $payloadSettings['mode'],
                'settings' => $payloadSettings,
                'notifications' => [],
                'message' => 'Real mode is not implemented.',
            ]);
        }

        $customers = $this->salesNotificationCustomerService->customers();
        $countryNames = $this->salesNotificationCustomerService->countryNamesForCustomers($customers);

        return response()->json([
            'enabled' => true,
            'mode' => $payloadSettings['mode'],
            'settings' => $payloadSettings,
            'notifications' => $this->salesNotificationCustomerService->popupNotifications(
                $customers,
                $countryNames,
                $payloadSettings['name_format'],
                $request,
                $request->user()
            ),
        ]);
    }

    public function markDisplayed(
        Request $request,
        SalesNotificationCustomer $salesNotificationCustomer
    ): JsonResponse {
        $this->salesNotificationCustomerService->markNotificationAsDisplayed(
            $salesNotificationCustomer,
            $request
        );

        return response()->json([
            'success' => true,
        ]);
    }
}
