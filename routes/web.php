<?php

use App\Http\Controllers\AllOrdersController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BookDecorationController;
use App\Http\Controllers\BookDesignCategoryController;
use App\Http\Controllers\BookDesignController;
use App\Http\Controllers\BookDesignSubCategoryController;
use App\Http\Controllers\BookTypeColorController;
use App\Http\Controllers\BookTypeController;
use App\Http\Controllers\BookTypeSubMediaController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryDispatchController;
use App\Http\Controllers\DesignerAccountingController;
use App\Http\Controllers\DiplomaController;
use App\Http\Controllers\DiscountCodeController;
use App\Http\Controllers\GovernorateController;
use App\Http\Controllers\InventorySashes\DashboardController as InventorySashesDashboardController;
use App\Http\Controllers\InventorySashes\BundleController;
use App\Http\Controllers\InventorySashes\CategoryController;
use App\Http\Controllers\InventorySashes\ProductController;
use App\Http\Controllers\InventorySashes\StageController;
use App\Http\Controllers\InventorySashes\StockController;
use App\Http\Controllers\NotebookBindingController;
use App\Http\Controllers\OrderWebController;
use App\Http\Controllers\PageOptionController;
use App\Http\Controllers\PhoneNumberController;
use App\Http\Controllers\PlanWebController;
use App\Http\Controllers\PrintQueueController;
use App\Http\Controllers\SpecializedDepartmentWebController;
use App\Http\Controllers\StatisticController;
use App\Http\Controllers\SvgController;
use App\Http\Controllers\SvgNameController;
use App\Http\Controllers\UniversityController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VideoWebController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\SetInventorySashesLocale;
use Illuminate\Support\Facades\Route;

/* |-------------------------------------------------------------------------- | Web Routes |-------------------------------------------------------------------------- */

// Login routes
Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('auth.login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('auth.store');
// Logout route
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('auth.logout');

// Routes متاحة لأي يوزر مسجّل (Admin أو Designer)
require __DIR__.'/workshop.php';

Route::middleware(['auth', \App\Http\Middleware\EnsureNotebookUser::class])->group(function () {
    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
    Route::put('/dashboard/orders/{id}/dismiss-notes', [DashboardController::class, 'dismissNotes'])->name('dashboard.dismissNotes');

    // Orders (Admin + Designers)
    Route::get('/orders/{order}/customer-design/{purpose}', [\App\Http\Controllers\Api\CustomDesignUploadController::class, 'orderFile'])
        ->whereIn('purpose', ['decoration', 'gift'])->name('orders.customerDesign');
    Route::get('/orders', [OrderWebController::class, 'index'])->name('orders.index');
    Route::patch('/orders/{id}/customer-editing', [\App\Http\Controllers\OrderCustomerEditingController::class, 'update'])->whereNumber('id')->name('orders.customerEditing');
    Route::get('/orders/fetch', [OrderWebController::class, 'fetchOrders'])->name('orders.fetch');
    Route::post('/orders/update-status', [OrderWebController::class, 'updateStatus'])->name('orders.updateStatus');
    Route::post('/orders/bulk-update-status', [OrderWebController::class, 'bulkUpdateStatus'])->name('orders.bulkUpdateStatus');
    // Soft deletion is restricted to admins and supervisors in the controller.
    Route::delete('/orders/{id}', [OrderWebController::class, 'destroy'])->name('orders.destroy');
    Route::post('/orders/bulk-delete', [OrderWebController::class, 'bulkDelete'])->name('orders.bulkDelete');
    Route::post('orders/add-note', [OrderWebController::class, 'addNote'])->name('orders.addNote');
    Route::get('/orders/{order}/notes', [OrderWebController::class, 'getNotes'])->name('orders.getNotes');
    Route::patch('/orders/{order}/notes/fields/{field}', [OrderWebController::class, 'updateOrderNote'])->name('orders.updateOrderNote');
    Route::patch('/orders/{order}/notes/{note}', [OrderWebController::class, 'updateOrderComment'])->whereNumber('note')->name('orders.updateOrderComment');
    Route::put('/orders/{order}/update-notebook-followup', [OrderWebController::class, 'updateNotebookFollowup'])->name('orders.updateNotebookFollowup');
    Route::get('/orders/trashed', [OrderWebController::class, 'trashedOrders'])->name('orders.trashed')->middleware('admin');
    Route::get('/orders/trashed/fetch', [OrderWebController::class, 'fetchTrashedOrders'])->name('orders.trashed.fetch')->middleware('admin');
    Route::get('/orders/{id}', [OrderWebController::class, 'show'])->name('orders.show')->where('id', '[0-9]+');
    Route::get('/orders/{id}/invoice', [OrderWebController::class, 'invoice'])->name('orders.invoice')->where('id', '[0-9]+');
    Route::delete('/orders/{order}/delete-image', [OrderWebController::class, 'deleteImage'])->name('orders.deleteImage');
    Route::get('/orders/{order}/back-images/download', [OrderWebController::class, 'downloadAllBackImages'])->name('orders.backImages.download');
    Route::get('/orders/{order}/decoration-svg', [OrderWebController::class, 'decorationSvg'])->name('orders.decorationSvg');
    Route::get('/orders-export/excel', [OrderWebController::class, 'exportExcel'])->name('orders.exportExcel');
    Route::get('/admin/orders/{order}/additional-images/download', [OrderWebController::class, 'downloadAllAdditionalImages'])
        ->name('orders.additionalImages.download');
    Route::post('/orders/update-designer', [OrderWebController::class, 'updateDesigner'])
        ->name('orders.updateDesigner');
    Route::put('/admin/orders/{order}/binding', [OrderWebController::class, 'updateBinding'])
        ->name('orders.updateBinding');
    Route::put('/admin/orders/{order}/delivery-followup', [
        OrderWebController::class,
        'updateDeliveryFollowup',
    ])->name('orders.updateDeliveryFollowup');
Route::get('/admin/cities/{governorate_id}', [OrderWebController::class, 'adminGetCities'])->middleware('auth');
Route::get('/admin/areas/{city_id}', [OrderWebController::class, 'adminGetAreas'])->middleware('auth');
    Route::put('/orders/{order}/design-followup', [OrderWebController::class, 'updateDesignFollowup'])
        ->name('orders.updateDesignFollowup');

    // New editable order routes
    Route::put('/orders/{order}/core-data', [OrderWebController::class, 'updateOrderCoreData'])->name('orders.updateCoreData');
    Route::post('/orders/{order}/core-data/discount-preview', [OrderWebController::class, 'previewOrderDiscountChange'])->name('orders.previewDiscountChange');
    Route::put('/orders/{order}/graduate-info', [OrderWebController::class, 'updateGraduateInfo'])->name('orders.updateGraduateInfo');
    Route::put('/orders/{order}/internal-book', [OrderWebController::class, 'updateInternalBook'])->name('orders.updateInternalBook');
    Route::patch('/orders/{order}/decoration-note', [OrderWebController::class, 'updateOrderNote'])->name('orders.updateDecorationNote');
    Route::put('/orders/{order}/binding-tab', [OrderWebController::class, 'updateBindingTab'])->name('orders.updateBindingTab');
    Route::put('/orders/{order}/design-image', [OrderWebController::class, 'updateDesignImage'])->name('orders.updateDesignImage');
    Route::put('/orders/{order}/custom-design-image', [OrderWebController::class, 'updateCustomDesignImage'])->name('orders.updateCustomDesignImage');
    Route::put('/orders/{order}/delivery-info', [OrderWebController::class, 'updateDeliveryInfo'])->name('orders.updateDeliveryInfo');

    Route::put('/orders/{order}/dismiss-notes', [OrderWebController::class, 'dismissNotes'])->name('orders.dismissNotes');

    // Print Queues, All Orders, Delivery Dispatch
    Route::get('/print-queues', [PrintQueueController::class, 'index'])->name('print-queues.index');
    Route::get('/all-orders', [AllOrdersController::class, 'index'])->name('all-orders.index');
    Route::get('/delivery-dispatch', [DeliveryDispatchController::class, 'index'])->name('delivery-dispatch.index');
    Route::get('/delivery-dispatch/{order}/shipment-preview', [DeliveryDispatchController::class, 'previewShipment'])
        ->whereNumber('order')->name('delivery-dispatch.previewShipment');
    Route::post('/delivery-dispatch/clear-cache', [DeliveryDispatchController::class, 'clearCache'])->name('delivery-dispatch.clearCache');

    // Notebook Binding (Printer workspace)
    Route::get('/notebook-binding', [NotebookBindingController::class, 'index'])
        ->name('notebook-binding.index');
    Route::post('/notebook-binding/mark-downloaded', [NotebookBindingController::class, 'markFileDownloaded'])
        ->name('notebook-binding.mark-downloaded');
    Route::post('/notebook-binding/bulk-mark-downloaded', [NotebookBindingController::class, 'bulkMarkDownloaded'])
        ->name('notebook-binding.bulk-mark-downloaded');

    Route::post('/notebook-binding/mark-printed', [NotebookBindingController::class, 'markPrinted'])
        ->name('notebook-binding.mark-printed');
    Route::post('/notebook-binding/bulk-mark-printed', [NotebookBindingController::class, 'bulkMarkPrinted'])
        ->name('notebook-binding.bulk-mark-printed');

});

// Admin-only routes (إعدادات النظام)
Route::middleware(['auth', \App\Http\Middleware\EnsureNotebookUser::class, 'admin'])->group(function () {

    Route::resource('users', UserController::class)->middleware('strict.admin');

    // Order trash management (Admin strictly)
    Route::post('/orders/{id}/restore', [OrderWebController::class, 'restore'])->name('orders.restore');
    Route::delete('/orders/{id}/force-delete', [OrderWebController::class, 'forceDestroy'])->name('orders.forceDestroy');
    Route::post('/orders/bulk-restore', [OrderWebController::class, 'bulkRestore'])->name('orders.bulkRestore');
    Route::post('/orders/bulk-force-delete', [OrderWebController::class, 'bulkForceDelete'])->name('orders.bulkForceDelete');
    Route::post('/orders/print-awbs', [OrderWebController::class, 'printAWBs'])->name('orders.printAWBs');
    // Penalty System (Admin / Supervisor strictly via Controller gates, placed in admin for extra measure or explicitly handled)
    Route::post('/admin/settings/update-penalty-threshold', [DashboardController::class, 'updatePenaltyThreshold'])->name('admin.settings.update-penalty-threshold');
    Route::post('/admin/designers/{user}/penalty', [DashboardController::class, 'applyDesignerPenalty'])->name('admin.designers.penalty');

    // book design
    Route::post('book-designs/update-order', [BookDesignController::class, 'updateOrder'])->name('book-designs.update-order');
    Route::resource('book-designs', BookDesignController::class);

    // Categories
    Route::resource('categories', BookDesignCategoryController::class);

    // Subcategories
    Route::resource('subcategories', BookDesignSubCategoryController::class);

    // book type
    Route::get('book-types/{bookType}/question', [BookTypeController::class, 'editQuestion'])->name('book-types.question.edit');
    Route::put('book-types/{bookType}/question', [BookTypeController::class, 'updateQuestion'])->name('book-types.question.update');
    Route::resource('book-types', BookTypeController::class);

    // book type sub media
    Route::post('book-type-sub-media', [BookTypeSubMediaController::class, 'store'])->name('book-type-sub-media.store');
    Route::delete('book-type-sub-media/{subMedia}', [BookTypeSubMediaController::class, 'destroy'])->name('book-type-sub-media.destroy');

    // book type colors
    Route::post('book-type-colors', [BookTypeColorController::class, 'store'])->name('book-type-colors.store');
    Route::put('book-type-colors/{bookTypeColor}', [BookTypeColorController::class, 'update'])->name('book-type-colors.update');
    Route::delete('book-type-colors/{bookTypeColor}', [BookTypeColorController::class, 'destroy'])->name('book-type-colors.destroy');

    // Book Decorations
    Route::put('book-decorations/order', [BookDecorationController::class, 'updateOrder'])->name('book-decorations.update-order');
    Route::resource('book-decorations', BookDecorationController::class);

    // Page Options (عدد الأوراق)
    Route::resource('page-options', PageOptionController::class);
    Route::post('page-options/{pageOption}/toggle-active', [PageOptionController::class, 'toggleActive'])->name('page-options.toggleActive');

    // Governorates and Addresses
    Route::resource('governorates', GovernorateController::class);
    Route::post('governorates/{governorate}/add-address', [GovernorateController::class, 'addAddress'])->name('governorates.addAddress');
    Route::delete('addresses/{address}', [GovernorateController::class, 'deleteAddress'])->name('addresses.delete');
    Route::get('/governorates/{id}/addresses', [GovernorateController::class, 'getAddresses'])->name('governorates.addresses');
    Route::post('/governorates/{governorate}/toggle-active', [GovernorateController::class, 'toggleActive'])->name('governorates.toggleActive');
    // Discount Code
    Route::get('discount-codes/{discountCode}/group', [DiscountCodeController::class, 'reviewGroup'])->name('discount-codes.group');
    Route::post('discount-codes/{discountCode}/close-group', [DiscountCodeController::class, 'closeGroup'])->name('discount-codes.close-group');
    Route::resource('discount-codes', DiscountCodeController::class);

    // Svg
    Route::put('svgs/order', [SvgController::class, 'updateOrder'])->name('svgs.update-order');
    Route::resource('svgs', SvgController::class);

    // Svg Names
    Route::resource('svg-names', SvgNameController::class)->only([
        'index',
        'create',
        'store',
        'edit',
        'update',
        'destroy',
    ]);
    Route::post('svg-names/bulk-import', [SvgNameController::class, 'bulkImport'])->name('svg-names.bulk-import');

    // Svg Categories
    Route::get('/svg-categories', [SvgController::class, 'categoryIndex'])->name('svg-categories.index');
    Route::get('/svg-categories/create', [SvgController::class, 'createCategory'])->name('svg-categories.create');
    Route::post('/svg-categories', [SvgController::class, 'storeCategory'])->name('svg-categories.store');

    Route::get('/svg-categories/{svgCategory}/edit', [SvgController::class, 'editCategory'])->name('svg-categories.edit');
    Route::put('/svg-categories/{svgCategory}', [SvgController::class, 'updateCategory'])->name('svg-categories.update');

    Route::delete('/svg-categories/{svgCategory}', [SvgController::class, 'destroyCategory'])->name('svg-categories.destroy');

    // univeristies majors
    Route::resource('universities', UniversityController::class);
    Route::get('/universities/{university}/majors', [UniversityController::class, 'fetchMajors']);
    Route::post('/universities/{university}/add-major', [UniversityController::class, 'storeMajor']);
    Route::delete('/universities/{university}/delete-major/{major}', [UniversityController::class, 'deleteMajor'])->name('majors.delete');

    // phone numbers
    Route::resource('phone-numbers', PhoneNumberController::class)->only(['index', 'destroy']);
    Route::resource('phone_numbers', PhoneNumberController::class);
    // diploma and majors
    Route::resource('diplomas', DiplomaController::class);
    Route::post('diplomas/{diplomaId}/majors', [DiplomaController::class, 'storeMajor'])->name('diplomas.storeMajor');
    Route::delete('diplomas/{diplomaId}/majors/{majorId}', [DiplomaController::class, 'deleteMajor'])->name('diplomas.deleteMajor');
    Route::get('diplomas/{diplomaId}/majors', [DiplomaController::class, 'fetchMajors'])->name('diplomas.fetchMajors');

    // Plans
    Route::resource('plans', PlanWebController::class);

    // Specialized Departments
    Route::resource('specialized-departments', SpecializedDepartmentWebController::class);

    // Videos
    Route::resource('videos', VideoWebController::class);

    // Designer Accounting
    Route::get('/designer-accounting', [DesignerAccountingController::class, 'index'])->name('designer-accounting.index');
    Route::get('/designer-accounting/{user}', [DesignerAccountingController::class, 'show'])->name('designer-accounting.show');
    Route::post('/designer-accounting/{user}/settle', [DesignerAccountingController::class, 'settle'])
        ->name('designer-accounting.settle');

    Route::post('/designer-accounting/{user}/custom-settle', [DesignerAccountingController::class, 'customSettle'])
        ->name('designer-accounting.customSettle');

    // Countries
    Route::resource('countries', CountryController::class);

    // Statistics (Our Story)
    Route::resource('statistics', StatisticController::class);
      Route::post('/locations/sync', function () {
        try {
            \Illuminate\Support\Facades\Artisan::call('logestechs:sync');
            \Illuminate\Support\Facades\Artisan::call('logestechs:sync-api');

            return back()->with('success', 'تم مزامنة المناطق مع شركة التوصيل بنجاح!');
        } catch (\Exception $e) {
            return back()->with('error', 'حدث خطأ أثناء المزامنة: '.$e->getMessage());
        }
    })->name('locations.sync');
});

// Admin-only workspace selection & Inventory/Sashes workspace
Route::middleware(['auth', 'strict.admin'])->group(function () {
    Route::get('/select-workspace', [WorkspaceController::class, 'index'])->name('workspace.select');

    Route::prefix('inventory-sashes')->name('inventory-sashes.')->middleware(SetInventorySashesLocale::class)->group(function () {
        Route::get('/', [InventorySashesDashboardController::class, 'index'])->name('dashboard');
        Route::put('storefront', [InventorySashesDashboardController::class, 'updateStorefront'])->name('storefront.update');
        Route::resource('stages', StageController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::resource('stock', StockController::class)->parameters(['stock' => 'item'])->except('show');
        Route::resource('categories', CategoryController::class)->except('show');
        Route::resource('bundles', BundleController::class);
        Route::get('bundles/{bundle}/image', [BundleController::class, 'image'])->name('bundles.image');
        Route::resource('products', ProductController::class);
        Route::prefix('products/{product}')->name('products.')->controller(ProductController::class)->group(function () {
            Route::get('main-image', 'mainImage')->name('mainImage');
            Route::get('colors/{color}/image', 'colorImage')->whereNumber('color')->name('colorImage');
            Route::get('colors/{color}/images/{image}', 'colorImage')->whereNumber(['color', 'image'])->name('colorGalleryImage');
            Route::get('options/{value}/image', 'optionImage')->whereNumber('value')->name('optionImage');
            Route::get('detailed-questions/{question}/illustration', 'questionIllustration')->whereNumber('question')->name('questionIllustration');
            Route::put('main-image', 'updateMainImage')->name('updateMainImage');
            Route::post('media', 'media')->name('media');
            Route::get('media/{media}', 'file')->whereNumber('media')->name('file');
            Route::delete('media/{media}', 'removeFile')->whereNumber('media')->name('removeFile');
            Route::patch('reviews/{review}', 'updateReview')->whereNumber('review')->name('updateReview');
            Route::delete('reviews/{review}', 'removeReview')->whereNumber('review')->name('removeReview');
            Route::post('reviews', 'review')->name('reviews');
            Route::post('stages', 'stage')->name('stages');
            Route::patch('status', 'updateStatus')->name('status');
            Route::put('stages', 'updateStages')->name('updateStages');
            Route::delete('stages/{step}', 'removeStage')->whereNumber('step')->name('removeStage');
            Route::put('stages/{step}/materials', 'material')->whereNumber('step')->name('material');
            Route::delete('stages/{step}/materials/{item}', 'removeMaterial')->whereNumber('step')->whereNumber('item')->name('removeMaterial');
        });
    });
});
