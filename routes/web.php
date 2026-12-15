<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\RiderController;
use App\Http\Controllers\Admin\DriverController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\TripController;
use App\Http\Controllers\Admin\WorkplaceController;
use App\Http\Controllers\Admin\TripTransactionController;
use App\Http\Controllers\Admin\FareCalculationController;
use App\Http\Controllers\Api\DriverTripController;
use Illuminate\Support\Facades\Artisan;



Route::get('/cron/riders-auto-allocate', function () {

    Artisan::call('riders:auto-allocate');

    return response()->json([
        'status' => true,
        'message' => 'Rider auto allocation cron executed.',
        'output' => Artisan::output(),
    ]);
});


Route::get('/cron/rider-arrival-notification', function () {

    Artisan::call(
        'ridude:send-arrival-notification'
    );

    return response()->json([
        'status' => true,
        'message' =>
            'Rider arrival notification cron executed.',
        'output' =>
            Artisan::output(),
    ]);
});

/*
|--------------------------------------------------------------------------
| Admin Guest Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get(
            '/login',
            [AuthController::class, 'loginForm']
        )->name('login');


        Route::post(
            '/login',
            [AuthController::class, 'login']
        )->name('login.submit');

    });


/*
|--------------------------------------------------------------------------
| Admin Protected Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin')
    ->name('admin.')
    ->middleware('admin')
    ->group(function () {

        Route::get(
            '/dashboard',
            [DashboardController::class, 'index']
        )->name('dashboard');

        Route::get(
            '/riders',
            [RiderController::class, 'index']
        )->name('riders.index');

        Route::get(
            '/riders/{id}/details',
            [RiderController::class, 'details']
        )->name('riders.details');

        Route::get(
            '/drivers',
            [DriverController::class, 'index']
        )->name('drivers.index');

        Route::get(
            '/drivers/{id}/details',
            [DriverController::class, 'details']
        )->name('drivers.details');

        Route::post(
            '/drivers/{id}/status',
            [DriverController::class, 'updateStatus']
        )->name('drivers.status');

        Route::get(
            '/drivers-subscriptions',
            [
                DriverController::class,
                'driverSubscriptions'
            ]
        )->name(
            'drivers-subscriptions'
        );

        Route::get(
            '/drivers-subscriptions/export',
            [DriverController::class, 'exportDriverSubscriptions']
        )->name('drivers-subscriptions.export');

        Route::get(
            '/workplaces',
            [WorkplaceController::class, 'index']
        )->name('workplaces.index');

        Route::post(
            '/workplaces',
            [WorkplaceController::class, 'store']
        )->name('workplaces.store');

        Route::post(
            '/workplaces/{id}/branches',
            [WorkplaceController::class, 'storeBranches']
        )->name('workplaces.branches.store');

        Route::delete(
            '/workplace-branches/{id}',
            [WorkplaceController::class, 'deleteBranch']
        )->name('workplaces.branches.delete');

         Route::get(
            '/payment-methods',
            [PaymentMethodController::class, 'index']
        )->name('payment-methods.index');

        Route::post(
            '/payment-methods',
            [PaymentMethodController::class, 'store']
        )->name('payment-methods.store');

        Route::post(
            '/payment-methods/{id}/toggle',
            [PaymentMethodController::class, 'toggle']
        )->name('payment-methods.toggle');

        Route::post(
            '/payment-methods/{id}/update',
            [PaymentMethodController::class, 'update']
        )->name('payment-methods.update');

        Route::delete(
            '/payment-methods/{id}',
            [PaymentMethodController::class, 'destroy']
        )->name('payment-methods.destroy');

        Route::get(
            '/fare-calculations',
            [FareCalculationController::class, 'index']
        )->name('fare-calculations.index');

        // Route::post(
        //     '/fare-calculations',
        //     [FareCalculationController::class, 'store']
        // )->name('fare-calculations.store');

        Route::post(
            '/fare-calculations/{id}/update',
            [FareCalculationController::class, 'update']
        )->name('fare-calculations.update');

        Route::get(
            '/trips',
            [TripController::class, 'index']
        )->name('trips.index');

        Route::get(
            '/trips/export',
            [TripController::class, 'exportCsv']
        )->name('trips.export');

        Route::get(
            '/trip-transactions',
            [TripTransactionController::class, 'index']
        )->name('trip-transactions.index');

        Route::get(
            '/trip-transactions/export',
            [TripTransactionController::class, 'exportCsv']
        )->name('trip-transactions.export');
    

        Route::post(
            '/logout',
            [AuthController::class, 'logout']
        )->name('logout');

    });


    Route::get("test-firebase-notification",[DriverTripController::class,'sendTestNotification']);