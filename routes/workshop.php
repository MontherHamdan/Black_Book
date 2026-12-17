<?php

use App\Http\Controllers\InventorySashes\WorkshopController as Work;
use App\Http\Controllers\InventorySashes\WorkshopGroupController as Groups;
use App\Http\Controllers\InventorySashes\WorkshopOrderController as Orders;
use App\Http\Controllers\InventorySashes\WorkshopStaffController as Staff;
use App\Http\Middleware\WorkshopAccess;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('inventory-sashes/workshop')->name('workshop.')->group(function () {
    $access = WorkshopAccess::class;
    Route::middleware($access)->group(function () {
        Route::get('/', [Work::class, 'index'])->name('index');
        Route::post('reports', [Work::class, 'report'])->name('report');
        Route::post('help', [Work::class, 'help'])->name('help');
        Route::get('files/{line}', [Orders::class, 'attachment'])->name('file');
        Route::get('statement', [Staff::class, 'statement'])->name('statement');
    });
    Route::middleware($access.':admin')->group(function () {
        Route::post('orders/{order}/cancel-waybill', [Orders::class, 'cancelWaybill'])->name('waybill.cancel');
        Route::get('groups', [Groups::class, 'index'])->name('groups');
        Route::get('groups/{code}', [Groups::class, 'show'])->name('group');
        Route::post('groups/{code}/approve', [Groups::class, 'approve'])->name('group.approve');
        Route::get('staff', [Staff::class, 'index'])->name('staff');
        Route::post('staff', [Staff::class, 'create'])->name('staff.create');
        Route::put('staff/{user}', [Staff::class, 'save'])->name('staff.save');
        Route::post('staff/{user}/rates', [Staff::class, 'rate'])->name('rate');
        Route::delete('staff/{user}/rates/{rate}', [Staff::class, 'removeRate'])->name('rate.remove');
        Route::post('reports/{report}/{decision}', [Work::class, 'review'])->whereIn('decision', ['approve', 'reject'])->name('review');
        Route::post('stages/{stage}', [Work::class, 'stage'])->name('stage');
        Route::post('condition', [Work::class, 'condition'])->name('condition');
    });
    Route::middleware($access.':supervise')->group(function () {
        Route::get('production', [Work::class, 'production'])->name('production');
        Route::post('batches', [Work::class, 'start'])->name('batch');
        Route::post('assign', [Work::class, 'assign'])->name('assign');
        Route::post('assign-next', [Work::class, 'assignNext'])->name('assign-next');
    });
    Route::post('help/{ticket}', [Work::class, 'answer'])->middleware($access.':follow')->name('answer');
    Route::middleware($access.':sales,follow,collect,dispatch,supervise')->group(function () {
        Route::get('orders', [Orders::class, 'index'])->name('orders');
        Route::get('orders/{order}', [Orders::class, 'show'])->name('order');
    });
    Route::post('orders', [Orders::class, 'create'])->middleware($access.':sales')->name('order.create');
    Route::post('orders/{order}/pick/{unit}', [Orders::class, 'pick'])->middleware($access.':collect')->name('pick');
    Route::post('orders/{order}/waybill', [Orders::class, 'waybill'])->middleware($access.':dispatch')->name('waybill');
    Route::post('orders/{order}/dispatch', [Orders::class, 'dispatch'])->middleware($access.':dispatch')->name('dispatch');
    Route::middleware($access.':supervise,follow')->group(function () {
        Route::get('locations', [Orders::class, 'locations'])->name('locations');
        Route::post('locations', [Orders::class, 'location'])->name('location');
        Route::put('locations/{location}', [Orders::class, 'reserve'])->name('reserve');
    });
});
