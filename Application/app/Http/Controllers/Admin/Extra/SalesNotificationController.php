<?php

namespace App\Http\Controllers\Admin\Extra;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SalesNotificationCustomerRequest;
use App\Http\Requests\Admin\SalesNotificationSettingsRequest;
use App\Models\SalesNotificationCustomer;
use App\Services\SalesNotificationCustomerService;

class SalesNotificationController extends Controller
{
    public function __construct(
        private readonly SalesNotificationCustomerService $salesNotificationCustomerService
    ) {
    }

    public function index()
    {
        $customers = $this->salesNotificationCustomerService->customers();

        return view('admin.extra.sales-notifications.index', [
            'customers' => $customers,
            'countryNames' => $this->salesNotificationCustomerService->countryNamesForCustomers($customers),
        ]);
    }

    public function popupSettings()
    {
        return view('admin.extra.sales-notifications.popup-settings', [
            'popupSettings' => $this->salesNotificationCustomerService->settings(),
        ]);
    }

    public function create()
    {
        return view('admin.extra.sales-notifications.create', [
            'customer' => new SalesNotificationCustomer(),
            'countries' => $this->salesNotificationCustomerService->countries(),
            'plans' => $this->salesNotificationCustomerService->plans(),
        ]);
    }

    public function store(SalesNotificationCustomerRequest $request)
    {
        $customer = SalesNotificationCustomer::create(
            $this->salesNotificationCustomerService->customerPayload($request->validated())
        );

        if ($customer) {
            toastr()->success(admin_lang('Created successfully'));

            return redirect()->route('admin.settings.sales-notifications.index');
        }

        toastr()->error(admin_lang('Created Error'));

        return back()->withInput();
    }

    public function edit(SalesNotificationCustomer $salesNotificationCustomer)
    {
        return view('admin.extra.sales-notifications.edit', [
            'customer' => $salesNotificationCustomer,
            'countries' => $this->salesNotificationCustomerService->countries(),
            'plans' => $this->salesNotificationCustomerService->plans(),
        ]);
    }

    public function update(
        SalesNotificationCustomerRequest $request,
        SalesNotificationCustomer $salesNotificationCustomer
    ) {
        $updated = $salesNotificationCustomer->update(
            $this->salesNotificationCustomerService->customerPayload($request->validated())
        );

        if ($updated) {
            toastr()->success(admin_lang('Updated successfully'));

            return back();
        }

        toastr()->error(admin_lang('Updated Error'));

        return back()->withInput();
    }

    public function destroy(SalesNotificationCustomer $salesNotificationCustomer)
    {
        $salesNotificationCustomer->delete();

        toastr()->success(admin_lang('Deleted successfully'));

        return back();
    }

    public function updateSettings(SalesNotificationSettingsRequest $request)
    {
        $updated = $this->salesNotificationCustomerService->updateSettings(
            $request->validated(),
            $request->file('sound'),
            $request->boolean('remove_sound')
        );

        if ($updated) {
            toastr()->success(admin_lang('Updated successfully'));

            return back();
        }

        toastr()->error(admin_lang('Updated Error'));

        return back()->withInput();
    }
}
