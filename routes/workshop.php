<?php

use App\Http\Controllers\DiscountCodeController;
use App\Http\Controllers\InventorySashes\WorkshopController as Work;
use App\Http\Controllers\InventorySashes\WorkshopHandoffController as Bags;
use App\Http\Controllers\InventorySashes\WorkshopGroupController as Groups;
use App\Http\Controllers\InventorySashes\WorkshopInventoryController as Inventory;
use App\Http\Controllers\InventorySashes\WorkshopOrderController as Orders;
use App\Http\Controllers\InventorySashes\WorkshopSessionController;
use App\Http\Controllers\InventorySashes\WorkshopStaffController as Staff;
use App\Http\Controllers\PlanWebController;
use App\Http\Middleware\WorkshopAccess;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('inventory-sashes/workshop')->name('workshop.')->group(function () {
    Route::middleware('strict.admin')->prefix('switch-employee')->name('switch.')->group(function () {
        Route::get('/', [WorkshopSessionController::class, 'index'])->name('index');
        Route::post('/', [WorkshopSessionController::class, 'store'])->name('store');
        Route::post('return', [WorkshopSessionController::class, 'destroy'])->name('return');
    });

    $access = WorkshopAccess::class;
    Route::middleware($access)->group(function () {
        Route::get('/', [Work::class, 'index'])->name('index');
        Route::get('bags', [Bags::class, 'index'])->name('bags');
        Route::post('bags/claim', [Bags::class, 'claim'])->name('bags.claim');
        Route::post('bags/help', [Bags::class, 'help'])->name('bags.help');
        Route::post('bags/finish', [Bags::class, 'finish'])->name('bags.finish');
        Route::post('bags/receive', [Bags::class, 'receive'])->middleware('throttle:60,1')->name('bags.receive');
        Route::get('bags/{bag}', [Bags::class, 'label'])->whereNumber('bag')->name('bags.label');
        Route::post('reports', [Work::class, 'report'])->name('report');
        Route::post('help', [Work::class, 'help'])->name('help');
        Route::get('tasks/{line}/media/{type}/{image}', [Orders::class, 'taskMedia'])
            ->whereNumber(['line', 'image'])->whereIn('type', ['product', 'question'])->name('task.media');
        Route::get('files/{line}', [Orders::class, 'attachment'])->name('file');
        Route::get('statement', [Staff::class, 'statement'])->name('statement');
    });
    Route::middleware($access.':admin')->group(function () {
        Route::get('product-stock/new', [Inventory::class, 'create'])->name('inventory.new');
        Route::post('product-stock', [Inventory::class, 'store'])->name('inventory.store');
        Route::post('orders/{order}/cancel-waybill', [Orders::class, 'cancelWaybill'])->name('waybill.cancel');
        Route::get('discount-codes', [Groups::class, 'index'])->name('discount-codes.index');
        Route::resource('discount-codes', DiscountCodeController::class)->except(['index', 'show']);
        Route::resource('plans', PlanWebController::class)->except('show');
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
        Route::get('season', [Inventory::class, 'season'])->name('season');
        Route::post('season', [Inventory::class, 'sew'])->name('season.store');
        Route::get('product-stock', [Inventory::class, 'index'])->name('inventory');
        Route::get('product-stock/{variant}', [Inventory::class, 'units'])->where('variant', '[a-f0-9]{64}')->name('inventory.units');
        Route::get('production', [Work::class, 'production'])->name('production');
        Route::get('production/create', [Work::class, 'createBatch'])->name('production.new');
        Route::post('batches', [Work::class, 'start'])->name('batch');
        Route::put('orders/{order}/assignments', [Orders::class, 'assign'])->whereNumber('order')->name('order.assign');
        Route::post('assign', [Work::class, 'assign'])->name('assign');
        Route::post('assign-split', [Work::class, 'assignSplit'])->name('assign-split');
        Route::post('assign-next', [Work::class, 'assignNext'])->name('assign-next');
    });
    Route::post('help/{ticket}', [Work::class, 'answer'])->middleware($access.':follow')->name('answer');
    Route::middleware($access.':sales')->group(function () {
        Route::get('orders/{order}/edit', [Orders::class, 'edit'])->whereNumber('order')->name('order.edit');
        Route::put('orders/{order}', [Orders::class, 'update'])->whereNumber('order')->name('order.update');
    });
    Route::get('orders/create', [Orders::class, 'createForm'])->middleware($access.':sales')->name('order.new');
    Route::get('orders/discount', [Orders::class, 'discount'])->middleware($access.':sales')->name('order.discount');
    Route::middleware($access.':sales,follow,collect,dispatch,supervise')->group(function () {
        Route::get('orders', [Orders::class, 'index'])->name('orders');
        Route::get('orders/export', [Orders::class, 'export'])->name('orders.export');
        Route::get('lines/{line}/media/{type}/{image}', [Orders::class, 'media'])->whereNumber(['line', 'image'])->name('order.media');
        Route::get('orders/{order}', [Orders::class, 'show'])->whereNumber('order')->name('order');
    });
    Route::get('shipments/{shipment}', [Orders::class, 'shipment'])->whereNumber('shipment')
        ->middleware($access.':follow,dispatch')->name('shipment');
    Route::post('orders/set', [Orders::class, 'createSet'])->middleware($access.':sales')->name('order.set');
    Route::post('orders', [Orders::class, 'create'])->middleware($access.':sales')->name('order.create');
    Route::patch('orders/{order}/status', [Orders::class, 'updateStatus'])->whereNumber('order')
        ->middleware($access.':sales,follow,collect')->name('order.status');
    Route::post('orders/{order}/collect', [Orders::class, 'collect'])->middleware($access.':collect')->name('collect');
    Route::post('orders/{order}/pick/{unit}', [Orders::class, 'pick'])->middleware($access.':collect')->name('pick');
    Route::post('orders/{order}/waybill', [Orders::class, 'waybill'])->middleware($access.':dispatch')->name('waybill');
    Route::post('orders/{order}/dispatch', [Orders::class, 'dispatch'])->middleware($access.':dispatch')->name('dispatch');
    Route::middleware($access.':supervise,follow')->group(function () {
        Route::get('locations', [Orders::class, 'locations'])->name('locations');
        Route::post('locations', [Orders::class, 'location'])->name('location');
        Route::put('locations/{location}', [Orders::class, 'reserve'])->name('reserve');
    });
});
