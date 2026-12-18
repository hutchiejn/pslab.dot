<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
 */

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
|--------------------------------------------------------------------------
| Public API Routes (No Authentication Required)
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'throttle:60,1'])->group(function () {
    Route::post('analyze-trades', 'Admin\AdminScriptAnalysisController@analyze')->name('api.analyze-trades');
    Route::get('sales-notifications', 'Api\SalesNotificationController@index')->name('api.sales-notifications');
    Route::post(
        'sales-notifications/{salesNotificationCustomer}/displayed',
        'Api\SalesNotificationController@markDisplayed'
    )->name('api.sales-notifications.displayed');
});

/*
|--------------------------------------------------------------------------
| Authenticated User API Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'auth:web', 'throttle:60,1', 'frontend.scripts.disabled'])->group(function () {
    Route::get('access-status', 'Api\AccessStatusController@index')->name('api.access-status');
});

/*
|--------------------------------------------------------------------------
| Admin API Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'admin', 'admin.2fa', 'throttle:60,1'])->prefix('admin')->namespace('Admin')->group(function () {
    Route::post('analyze-trades', 'AdminScriptAnalysisController@analyze')->name('admin.api.analyze-trades');
});
