<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\WorkshopCheckoutController;
use App\Http\Controllers\Api\BookDecorationController;
use App\Http\Controllers\Api\BookDesginCategoryController;
use App\Http\Controllers\Api\BookDesginSubCategoryController;
use App\Http\Controllers\Api\BookDesignController;
use App\Http\Controllers\Api\BookTypeController;
use App\Http\Controllers\Api\CountryApiController;
use App\Http\Controllers\Api\DiplomaController;
use App\Http\Controllers\Api\DiplomaMajorController;
use App\Http\Controllers\Api\DiscountCodeController;
use App\Http\Controllers\Api\GovernorateController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\MajorController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderInvoiceApiController;
use App\Http\Controllers\Api\PageOptionController;
use App\Http\Controllers\Api\PhoneNumbersConroller;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\SashAccessoriesController;
use App\Http\Controllers\Api\SashGraduationWearController;
use App\Http\Controllers\Api\SashProductQuestionsController;
use App\Http\Controllers\Api\SpecializedDepartmentController;
use App\Http\Controllers\Api\StatisticController;
use App\Http\Controllers\Api\SvgController;
use App\Http\Controllers\Api\UniversityController;
use App\Http\Controllers\Api\UserImageController;
use App\Http\Controllers\Api\ValidateGraduationCheckoutController;
use App\Http\Controllers\Api\VideoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/* |-------------------------------------------------------------------------- | API Routes |-------------------------------------------------------------------------- | | Here is where you can register API routes for your application. These | routes are loaded by the RouteServiceProvider and all of them will | be assigned to the "api" middleware group. Make something great! | */

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->name('api.')->group(function () {
    Route::get('sashes/storefront', [SashGraduationWearController::class, 'storefront'])->name('sashes.storefront');
    Route::get('sashes/accessories', [SashAccessoriesController::class, 'index'])->name('sashes.accessories.index');
    Route::get('sashes/accessories/{product}/image', [SashAccessoriesController::class, 'image'])
        ->whereNumber('product')->name('sashes.accessories.image');
    Route::get('sashes/accessories/{product}/colors/{color}/images/{image}', [SashAccessoriesController::class, 'colorImage'])
        ->whereNumber(['product', 'color', 'image'])->name('sashes.accessories.color-image');
    Route::get('sashes/accessories/{product}/gallery/{image}', [SashAccessoriesController::class, 'galleryImage'])
        ->whereNumber(['product', 'image'])->name('sashes.accessories.gallery-image');
    Route::get('sashes/accessories/{product}/detailed-questions/{question}/illustration', [SashAccessoriesController::class, 'questionIllustration'])
        ->whereNumber(['product', 'question'])->name('sashes.accessories.question-illustration');

    Route::get('sashes/graduation-wear', [SashGraduationWearController::class, 'index'])->name('sashes.graduation-wear.index');
    Route::get('sashes/graduation-wear/discount', [WorkshopCheckoutController::class, 'discount'])
        ->middleware('throttle:30,1')->name('sashes.graduation-wear.discount');
    Route::post('sashes/graduation-wear/orders', [WorkshopCheckoutController::class, 'store'])
        ->middleware('throttle:10,1')->name('sashes.graduation-wear.orders');
    Route::post('sashes/graduation-wear/validate-checkout', ValidateGraduationCheckoutController::class)
        ->middleware('throttle:30,1')->name('sashes.graduation-wear.validate-checkout');
    Route::get('sashes/graduation-wear/{product}/image', [SashGraduationWearController::class, 'image'])
        ->whereNumber('product')->name('sashes.graduation-wear.image');
    Route::get('sashes/graduation-wear/{product}/{type}/{id}/image', [SashGraduationWearController::class, 'preview'])
        ->whereNumber(['product', 'id'])->whereIn('type', ['colors', 'options', 'questions'])->name('sashes.graduation-wear.preview');

    Route::get('sashes/products/{product}/questions', SashProductQuestionsController::class)
        ->whereNumber('product')->name('sashes.products.questions');

    // *******************book type **********************************
    Route::resource('/book_type', BookTypeController::class)->only(['index', 'show']);

    // *******************book_design **********************************
    Route::resource('/book_design', BookDesignController::class)->only(['index']);
    Route::get('/book_design/all', [BookDesignController::class, 'all'])->name('book_design.all');

    // *******************book_design_categoriese **********************************
    Route::resource('/book_design_categories', BookDesginCategoryController::class)->only(['index', 'show']);

    // *******************book_design_subCategories **********************************
    Route::resource('/book_design_subCategories', BookDesginSubCategoryController::class)->only(['index', 'show']);

    // *******************phone_numbers **********************************
    Route::resource('/phone_numbers', PhoneNumbersConroller::class);

    // *******************svgs ********************************************
    Route::resource('/svgs', SvgController::class)->only(['index', 'show']);
    Route::get('svg-categories', [SvgController::class, 'getCategoriesWithSvgs']);
    // *******************Universities and majors **********************************
    Route::resource('universities', UniversityController::class)->only(['index', 'show']);
    Route::resource('/universities/{university_id}/majors', MajorController::class)->only(['index']);

    // *******************Book Decorations **********************************
    Route::resource('/book_decorations', BookDecorationController::class)->only(['index']);

    // ******************* Page Options *************************************
    Route::get('/page_options', [PageOptionController::class, 'index'])->name('page_options.index');
    Route::get('/pages', [PageOptionController::class, 'index'])->name('pages.index');

    // *******************governorates and addresses **********************************
    Route::get('/governorates', [GovernorateController::class, 'index']);
    Route::get('/governorates/{id}/addresses', [AddressController::class, 'getAddressesByGovernorate']);

    // ******************* Discount Codes **********************************
    Route::get('/discount_codes/check', [DiscountCodeController::class, 'check'])->middleware('throttle:10,1');

    // *******************User Upload Image ******************************************
    Route::post('/user_upload_image', [UserImageController::class, 'store'])->middleware('throttle:20,1');
    Route::post('/custom-designs', [\App\Http\Controllers\Api\CustomDesignUploadController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/custom-designs/{upload}', [\App\Http\Controllers\Api\CustomDesignUploadController::class, 'preview'])
        ->middleware('signed')->name('custom-designs.preview');
    Route::delete('/custom-designs/{upload}', [\App\Http\Controllers\Api\CustomDesignUploadController::class, 'destroy'])->middleware('throttle:20,1');
    Route::resource('orders', OrderController::class)->only(['store'])->middleware('throttle:10,1');

    // ******************* Order Invoice PDF & Image APIs ******************
    Route::match(['get', 'post'], '/orders/{id}/pdf', [OrderInvoiceApiController::class, 'downloadPdf'])->name('orders.invoice.pdf')->where('id', '[0-9]+');
    Route::match(['get', 'post'], '/orders/{id}/image', [OrderInvoiceApiController::class, 'downloadImage'])->name('orders.invoice.image')->where('id', '[0-9]+');
    Route::match(['get', 'post'], '/orders/pdf', [OrderInvoiceApiController::class, 'downloadPdf'])->name('orders.invoice.pdf.query');
    Route::match(['get', 'post'], '/orders/image', [OrderInvoiceApiController::class, 'downloadImage'])->name('orders.invoice.image.query');

    // Diplomas Routes
    Route::resource('diplomas', DiplomaController::class)->only(['index', 'show']);

    // Diploma Majors Routes
    Route::get(
        'diplomas/{diploma_id}/majors',
        [DiplomaMajorController::class, 'index']
    );

    // Videos
    Route::apiResource('videos', VideoController::class)->only(['index', 'show']);

    // Specialized Departments
    Route::apiResource('specialized-departments', SpecializedDepartmentController::class)->only(['index', 'show']);
    // Plans
    Route::apiResource('plans', PlanController::class)->only(['index', 'show']);

    // Countries
    Route::get('countries', [CountryApiController::class, 'index']);

    // Statistics (Our Story)
    Route::get('/statistics', [StatisticController::class, 'index'])->name('statistics.index');

    Route::get('/locations/countries', [LocationController::class, 'getCountries']);
    Route::get('/locations/governorates', [LocationController::class, 'getGovernorates']);
    Route::get('/locations/cities/{governorate_id}', [LocationController::class, 'getCities']);
    Route::get('/locations/areas/{city_id}', [LocationController::class, 'getAreas']);
});

// Direct API Aliases (accessible without /v1 prefix: /api/orders/...)
Route::match(['get', 'post'], '/orders/{id}/pdf', [OrderInvoiceApiController::class, 'downloadPdf'])->where('id', '[0-9]+');
Route::match(['get', 'post'], '/orders/{id}/image', [OrderInvoiceApiController::class, 'downloadImage'])->where('id', '[0-9]+');
Route::match(['get', 'post'], '/orders/pdf', [OrderInvoiceApiController::class, 'downloadPdf']);
Route::match(['get', 'post'], '/orders/image', [OrderInvoiceApiController::class, 'downloadImage']);
Route::get('/page_options', [PageOptionController::class, 'index']);
Route::get('/pages', [PageOptionController::class, 'index']);


// Customer accounts use their own identity and token provider.
Route::prefix('v1/customer')->group(function () {
    Route::post('/login', [\App\Http\Controllers\Api\CustomerController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware(\App\Http\Middleware\EnsureCustomer::class)->group(function () {
        Route::get('/profile', [\App\Http\Controllers\Api\CustomerController::class, 'profile']);
        Route::put('/profile', [\App\Http\Controllers\Api\CustomerController::class, 'updateProfile']);
        Route::put('/password', [\App\Http\Controllers\Api\CustomerController::class, 'password'])->middleware('throttle:5,1');
        Route::post('/logout', [\App\Http\Controllers\Api\CustomerController::class, 'logout']);
        Route::get('/orders', [\App\Http\Controllers\Api\CustomerController::class, 'orders']);
        Route::get('/orders/wear-{id}', [\App\Http\Controllers\Api\CustomerController::class, 'wearOrder'])->whereNumber('id');
        Route::get('/orders/{id}', [\App\Http\Controllers\Api\CustomerController::class, 'show'])->whereNumber('id');
        Route::get('/orders/{id}/edit-options', [\App\Http\Controllers\Api\CustomerOrderEditController::class, 'options'])->whereNumber('id');
        Route::post('/orders/{id}/quote', [\App\Http\Controllers\Api\CustomerOrderEditController::class, 'quote'])->whereNumber('id')->middleware('throttle:30,1');
        Route::patch('/orders/{id}', [\App\Http\Controllers\Api\CustomerOrderEditController::class, 'update'])->whereNumber('id')->middleware('throttle:10,1');
        Route::post('/orders/{id}/images', [\App\Http\Controllers\Api\CustomerOrderEditController::class, 'upload'])->whereNumber('id')->middleware('throttle:20,1');
        Route::get('/orders/{id}/invoice', [\App\Http\Controllers\Api\CustomerController::class, 'invoice'])->whereNumber('id');
    });
});
