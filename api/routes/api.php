<?php

use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\BusinessSettingsController;
use App\Http\Controllers\Api\CatalogueController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ContentPageController;
use App\Http\Controllers\Api\ControlledGenericController;
use App\Http\Controllers\Api\ControlledRegisterController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerDueController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeliverySettingsController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\DrugClassController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\ExpiryController;
use App\Http\Controllers\Api\GenericController;
use App\Http\Controllers\Api\GoodsReceiptController;
use App\Http\Controllers\Api\ImageReviewController;
use App\Http\Controllers\Api\ImageZipController;
use App\Http\Controllers\Api\IntegrationStatusController;
use App\Http\Controllers\Api\MedicineController;
use App\Http\Controllers\Api\MedicineImageController;
use App\Http\Controllers\Api\MedicineImportController;
use App\Http\Controllers\Api\MedicineRequestController;
use App\Http\Controllers\Api\MonographController;
use App\Http\Controllers\Api\OnlineOrderController;
use App\Http\Controllers\Api\PackReviewController;
use App\Http\Controllers\Api\PosController;
use App\Http\Controllers\Api\PrescriptionController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SaleReturnController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\ShopIdentityController;
use App\Http\Controllers\Api\SmsDeliveryReportController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StockAdjustmentController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\StockTransferController;
use App\Http\Controllers\Api\StorefrontController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SupplierDuesController;
use App\Http\Controllers\Api\SupplierReturnController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Directory\DemoController;
use App\Http\Controllers\Directory\DirectoryAdminController;
use App\Http\Controllers\Directory\PublicDirectoryController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Store;
use App\Http\Controllers\Webhooks\ChatWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'actor:staff', 'throttle:staff', 'idle', 'branch', 'locale'])->group(function () {
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/user/language', [AuthController::class, 'setLanguage']);

    Route::apiResource('brands', BrandController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('units', UnitController::class);
    Route::apiResource('suppliers', SupplierController::class);
    Route::get('controlled-register', [ControlledRegisterController::class, 'index']);
    Route::get('customer-dues', [CustomerDueController::class, 'index']);
    Route::get('customers/{customer}/dues', [CustomerDueController::class, 'show']);
    Route::post('customers/{customer}/due-payments', [CustomerDueController::class, 'pay']);
    Route::apiResource('customers', CustomerController::class);
    Route::apiResource('doctors', DoctorController::class);
    Route::apiResource('generics', GenericController::class);
    Route::apiResource('drug-classes', DrugClassController::class);
    Route::get('catalogue/review-status', [MedicineController::class, 'reviewStatus']);
    Route::get('pack-review', [PackReviewController::class, 'status']);
    Route::get('pack-review/export', [PackReviewController::class, 'export']);
    Route::post('pack-review/import', [PackReviewController::class, 'import']);
    Route::get('medicine-imports', [MedicineImportController::class, 'index']);
    Route::post('medicine-imports', [MedicineImportController::class, 'store']);
    Route::get('medicine-imports/{medicineImport}', [MedicineImportController::class, 'show']);
    Route::post('medicine-imports/{medicineImport}/dry-run', [MedicineImportController::class, 'dryRun']);
    Route::post('medicine-imports/{medicineImport}/apply', [MedicineImportController::class, 'apply']);
    Route::get('medicine-imports/{medicineImport}/file/{kind}', [MedicineImportController::class, 'download']);
    Route::get('medicines/controlled-review', [MedicineImportController::class, 'controlledReview']);
    Route::post('medicines/controlled-review', [MedicineImportController::class, 'resolveControlledReview']);
    Route::post('medicines/bulk-online', [MedicineController::class, 'bulkOnline']);
    Route::get('directory/settings', [DirectoryAdminController::class, 'show']);
    Route::put('directory/settings', [DirectoryAdminController::class, 'update']);
    Route::get('controlled-generics/status', [ControlledGenericController::class, 'status']);
    Route::post('controlled-generics/import', [ControlledGenericController::class, 'import']);
    Route::get('controlled-generics', [ControlledGenericController::class, 'index']);
    Route::post('controlled-generics', [ControlledGenericController::class, 'store']);
    Route::delete('controlled-generics/{controlledGeneric}', [ControlledGenericController::class, 'destroy']);
    // Medicine photos (Admin and Manager): one by one, and in bulk by file name or barcode with a preview.
    Route::get('medicines/{medicine}/image', [MedicineImageController::class, 'show']);
    Route::post('medicines/{medicine}/image', [MedicineImageController::class, 'store']);
    Route::put('medicines/{medicine}/image', [MedicineImageController::class, 'update']);
    Route::delete('medicines/{medicine}/image', [MedicineImageController::class, 'destroy']);
    Route::get('medicine-images/missing', [MedicineImageController::class, 'missing']);
    Route::post('medicine-images/bulk/preview', [MedicineImageController::class, 'bulkPreview']);
    Route::get('medicine-images/bulk/{batch}/{key}', [MedicineImageController::class, 'bulkFile']);
    Route::post('medicine-images/bulk/apply', [MedicineImageController::class, 'bulkApply']);
    // Picture review, open-licence fetch, ZIP import (roles are checked inside: Admin / Pharmacist approve, Admin imports, fetches and sets).
    Route::get('medicine-images/review', [ImageReviewController::class, 'index']);
    Route::get('medicine-images/coverage', [ImageReviewController::class, 'coverage']);
    Route::get('medicine-images/settings', [ImageReviewController::class, 'settings']);
    Route::put('medicine-images/settings', [ImageReviewController::class, 'updateSettings']);
    Route::get('medicine-images/placeholders', [ImageReviewController::class, 'placeholders']);
    Route::put('medicine-images/placeholders', [ImageReviewController::class, 'updatePlaceholders']);
    Route::post('medicine-images/fetch', [ImageReviewController::class, 'fetch'])->middleware('throttle:6,1');
    Route::get('medicine-images/batches', [ImageReviewController::class, 'batches']);
    Route::get('medicine-images/batches/{batch}', [ImageReviewController::class, 'batch'])->whereNumber('batch');
    Route::get('medicine-images/batches/{batch}/report.csv', [ImageReviewController::class, 'report'])->whereNumber('batch');
    Route::post('medicine-images/batches/{batch}/undo', [ImageReviewController::class, 'undo'])->whereNumber('batch');
    Route::post('medicine-images/zip/preview', [ImageZipController::class, 'preview']);
    Route::get('medicine-images/zip/{batch}/files/{key}', [ImageZipController::class, 'file'])->whereNumber('batch');
    Route::post('medicine-images/zip/{batch}/apply', [ImageZipController::class, 'apply'])->whereNumber('batch');
    Route::post('medicine-images/bulk-approve', [ImageReviewController::class, 'bulkApprove']);
    Route::get('medicine-images/{image}/file', [ImageReviewController::class, 'file'])->whereNumber('image');
    Route::post('medicine-images/{image}/approve', [ImageReviewController::class, 'approve'])->whereNumber('image');
    Route::post('medicine-images/{image}/reject', [ImageReviewController::class, 'reject'])->whereNumber('image');
    Route::post('medicine-images/{image}/rematch', [ImageReviewController::class, 'rematch'])->whereNumber('image');
    Route::delete('medicine-images/{image}', [ImageReviewController::class, 'destroy'])->whereNumber('image');
    Route::apiResource('medicines', MedicineController::class);
    Route::get('batches', [BatchController::class, 'index']);
    Route::post('batches/pack-check', [BatchController::class, 'packCheck']);
    Route::post('batches', [BatchController::class, 'store']);
    Route::post('batches/{batch}/write-off', [BatchController::class, 'writeOff']);
    Route::get('stock', [StockController::class, 'index']);
    Route::get('expiry/summary', [ExpiryController::class, 'summary']);
    Route::get('expiry', [ExpiryController::class, 'index']);

    Route::get('pos/search', [PosController::class, 'search']);
    Route::get('pos/suggested', [PosController::class, 'suggested']);
    // Generic monographs (drug-reference texts): Admin / Manager / Pharmacist read; Admin / Pharmacist edit, review and import (checked inside).
    Route::get('monographs', [MonographController::class, 'index']);
    Route::post('monographs/bulk-review', [MonographController::class, 'bulkReview']);
    Route::post('monographs/import-openfda', [MonographController::class, 'importOpenFda'])->middleware('throttle:6,1');
    Route::get('monographs/generic/{generic}', [MonographController::class, 'show']);
    Route::put('monographs/generic/{generic}', [MonographController::class, 'update']);
    Route::post('monographs/generic/{generic}/review', [MonographController::class, 'review']);
    Route::get('pos/medicines/{medicine}/monograph', [MonographController::class, 'forPos']);
    Route::get('catalogue/search', [CatalogueController::class, 'search']);
    Route::get('catalogue/similar', [CatalogueController::class, 'similar']);
    Route::post('catalogue/medicines', [CatalogueController::class, 'store']);
    Route::get('pos/medicines/{medicine}/alternatives', [PosController::class, 'alternatives']);
    Route::post('pos/sales', [PosController::class, 'store']);

    Route::get('settings/integrations', IntegrationStatusController::class);
    Route::get('settings/business', [BusinessSettingsController::class, 'show']);
    Route::put('settings/business', [BusinessSettingsController::class, 'update']);
    // Shop identity (Admin only, audited): names, contact, hours, social links, logo and favicon.
    // Content pages (Admin and Manager edit; only an Admin marks a page as reviewed).
    // The editable storefront (Admin and Manager; theme and SEO defaults Admin only, checked inside).
    Route::get('storefront/draft', [StorefrontController::class, 'draft']);
    Route::put('storefront/draft', [StorefrontController::class, 'save']);
    Route::post('storefront/draft/discard', [StorefrontController::class, 'discard']);
    Route::post('storefront/publish', [StorefrontController::class, 'publish']);
    Route::get('storefront/versions', [StorefrontController::class, 'versions']);
    Route::post('storefront/versions/{id}/restore', [StorefrontController::class, 'restore'])->whereNumber('id');
    Route::post('storefront/preview', [StorefrontController::class, 'preview']);
    Route::post('storefront/images', [StorefrontController::class, 'uploadImage']);
    Route::get('storefront/brand-images', [StorefrontController::class, 'brandImages']);
    Route::get('storefront/images/{token}', [StorefrontController::class, 'image']);
    Route::put('storefront/images/{token}', [StorefrontController::class, 'imageAlt']);
    Route::get('storefront/medicines', [StorefrontController::class, 'medicines']);
    Route::get('content-pages', [ContentPageController::class, 'index']);
    Route::get('content-pages/{slug}', [ContentPageController::class, 'show']);
    Route::put('content-pages/{slug}', [ContentPageController::class, 'update']);
    Route::post('content-pages/{slug}/review', [ContentPageController::class, 'review']);
    Route::get('settings/identity', [ShopIdentityController::class, 'show']);
    Route::put('settings/identity', [ShopIdentityController::class, 'update']);
    Route::post('settings/identity/{kind}', [ShopIdentityController::class, 'upload'])->whereIn('kind', ['logo', 'favicon']);
    Route::delete('settings/identity/{kind}', [ShopIdentityController::class, 'destroy'])->whereIn('kind', ['logo', 'favicon']);
    Route::put('settings/stock-defaults', [BusinessSettingsController::class, 'updateStockDefaults']);

    Route::get('shifts/current', [ShiftController::class, 'current']);
    Route::post('shifts/open', [ShiftController::class, 'open']);
    Route::get('shifts', [ShiftController::class, 'index']);
    Route::get('shifts/{shift}', [ShiftController::class, 'show']);
    Route::post('shifts/{shift}/close', [ShiftController::class, 'close']);

    Route::get('sales', [SaleController::class, 'index']);
    Route::get('sales/{sale}', [SaleController::class, 'show']);
    Route::post('sales/{sale}/returns', [SaleReturnController::class, 'store']);
    Route::get('sale-returns', [SaleReturnController::class, 'index']);

    Route::get('online-orders/summary', [OnlineOrderController::class, 'summary']);
    Route::get('online-orders/refunds', [OnlineOrderController::class, 'refunds']);
    Route::get('online-orders', [OnlineOrderController::class, 'index']);
    Route::get('online-orders/{order}', [OnlineOrderController::class, 'show']);
    Route::get('online-orders/{order}/invoice', [OnlineOrderController::class, 'invoice']);
    Route::post('online-orders/{order}/confirm', [OnlineOrderController::class, 'confirm']);
    Route::post('online-orders/{order}/pack', [OnlineOrderController::class, 'pack']);
    Route::post('online-orders/{order}/ship', [OnlineOrderController::class, 'ship']);
    Route::post('online-orders/{order}/deliver', [OnlineOrderController::class, 'deliver']);
    Route::post('online-orders/{order}/cancel', [OnlineOrderController::class, 'cancel']);
    Route::post('online-orders/{order}/refund', [OnlineOrderController::class, 'refund']);

    Route::get('purchase-orders', [PurchaseOrderController::class, 'index']);
    Route::post('purchase-orders', [PurchaseOrderController::class, 'store']);
    Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show']);
    Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update']);
    Route::post('purchase-orders/{purchaseOrder}/send', [PurchaseOrderController::class, 'send']);
    Route::post('purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel']);

    Route::post('goods-receipts/pack-check', [GoodsReceiptController::class, 'packCheck']);
    Route::get('goods-receipts', [GoodsReceiptController::class, 'index']);
    Route::post('goods-receipts', [GoodsReceiptController::class, 'store']);
    Route::get('goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show']);

    Route::get('dashboard', [DashboardController::class, 'show']);

    Route::post('auth/password', [AuthController::class, 'changePassword']);

    Route::get('staff', [StaffController::class, 'index']);
    Route::post('staff', [StaffController::class, 'store']);
    Route::put('staff/{user}', [StaffController::class, 'update']);
    Route::post('staff/{user}/reset-password', [StaffController::class, 'resetPassword']);
    Route::get('roles', [StaffController::class, 'roles']);

    Route::get('branches', [BranchController::class, 'index']);
    Route::post('branches', [BranchController::class, 'store']);
    Route::put('branches/{branch}', [BranchController::class, 'update']);
    Route::post('branches/{branch}/online', [BranchController::class, 'makeOnline']);

    Route::get('stock-adjustments', [StockAdjustmentController::class, 'index']);
    Route::post('stock-adjustments', [StockAdjustmentController::class, 'store']);
    Route::get('audit-logs', [AuditLogController::class, 'index']);

    Route::get('stock-transfers', [StockTransferController::class, 'index']);
    Route::post('stock-transfers', [StockTransferController::class, 'store']);
    Route::post('stock-transfers/{stockTransfer}/approve', [StockTransferController::class, 'approve']);
    Route::post('stock-transfers/{stockTransfer}/reject', [StockTransferController::class, 'reject']);

    Route::get('agents', [AgentController::class, 'agents']);
    Route::post('agents/{agent}/run', [AgentController::class, 'run']);
    Route::get('agent-tasks', [AgentController::class, 'index']);
    Route::get('agent-tasks/{agentTask}', [AgentController::class, 'show']);
    Route::post('agent-tasks/{agentTask}/approve', [AgentController::class, 'approve']);
    Route::post('agent-tasks/{agentTask}/reject', [AgentController::class, 'reject']);

    Route::get('reports', [ReportController::class, 'index']);
    Route::get('reports/{report}', [ReportController::class, 'show']);

    Route::get('expense-categories', [ExpenseController::class, 'categories']);
    Route::post('expense-categories', [ExpenseController::class, 'storeCategory']);
    Route::put('expense-categories/{category}', [ExpenseController::class, 'updateCategory']);
    Route::delete('expense-categories/{category}', [ExpenseController::class, 'destroyCategory']);
    Route::get('expenses', [ExpenseController::class, 'index']);
    Route::post('expenses', [ExpenseController::class, 'store']);
    Route::put('expenses/{expense}', [ExpenseController::class, 'update']);
    Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy']);

    Route::get('supplier-dues', [SupplierDuesController::class, 'index']);
    Route::get('supplier-dues/{supplier}', [SupplierDuesController::class, 'show']);
    Route::post('supplier-payments', [SupplierDuesController::class, 'pay']);

    Route::get('supplier-returns', [SupplierReturnController::class, 'index']);
    Route::post('supplier-returns', [SupplierReturnController::class, 'store']);

    Route::get('prescriptions', [PrescriptionController::class, 'index']);
    Route::get('prescriptions/{prescription}', [PrescriptionController::class, 'show']);
    Route::get('prescriptions/{prescription}/file', [PrescriptionController::class, 'file']);
    Route::prefix('delivery')->group(function () {
        Route::get('status', [DeliverySettingsController::class, 'status']);
        Route::get('partners', [DeliverySettingsController::class, 'partners']);
        Route::post('partners', [DeliverySettingsController::class, 'storePartner']);
        Route::put('partners/{partner}', [DeliverySettingsController::class, 'updatePartner']);
        Route::get('zones', [DeliverySettingsController::class, 'zones']);
        Route::post('zones', [DeliverySettingsController::class, 'storeZone']);
        Route::put('zones/{zone}', [DeliverySettingsController::class, 'updateZone']);
        Route::delete('zones/{zone}', [DeliverySettingsController::class, 'destroyZone']);
        Route::get('zones/{zone}/rates', [DeliverySettingsController::class, 'rates']);
        Route::post('zones/{zone}/rates', [DeliverySettingsController::class, 'setRate']);
        Route::get('rates/export', [DeliverySettingsController::class, 'exportRates']);
        Route::post('rates/import', [DeliverySettingsController::class, 'importRates']);
        Route::get('locations/export', [DeliverySettingsController::class, 'exportLocations']);
        Route::get('locations', [DeliverySettingsController::class, 'locations']);
        Route::post('locations/import-areas', [DeliverySettingsController::class, 'importAreas']);
        Route::put('locations/{location}', [DeliverySettingsController::class, 'updateLocation']);
    });
    Route::get('medicine-requests', [MedicineRequestController::class, 'index']);
    Route::get('medicine-requests/summary', [MedicineRequestController::class, 'summary']);
    Route::put('medicine-requests/{medicineRequest}', [MedicineRequestController::class, 'update']);
    Route::post('medicine-requests/{medicineRequest}/notify', [MedicineRequestController::class, 'notify']);
    Route::post('prescriptions/{prescription}/verify', [PrescriptionController::class, 'verify']);
    Route::post('prescriptions/{prescription}/reject', [PrescriptionController::class, 'reject']);
});

/*
| Public Medicine directory (read-only, information only; never stock, cart, POS or inventory). Off until an Admin switches it on.
*/
// The same status as /health, also under /api (one public address can route /api/* to Laravel and have a health check at /api/health).
Route::get('health', HealthController::class)->middleware('throttle:60,1');

if (config('demo.enabled')) {
    // The Admin "Reset demo" button (demo mode only; the controller checks the Admin role and the *_demo database again).
    Route::post('demo/reset', [DemoController::class, 'reset'])->middleware(['auth:sanctum', 'throttle:6,1']);
}

Route::prefix('public/directory')->middleware('throttle:store')->group(function () {
    Route::get('config', [PublicDirectoryController::class, 'config']);
    Route::get('home', [PublicDirectoryController::class, 'home']);
    Route::get('medicines', [PublicDirectoryController::class, 'index']);
    Route::get('medicines/{id}', [PublicDirectoryController::class, 'medicine'])->whereNumber('id');
    Route::get('generics/{id}', [PublicDirectoryController::class, 'generic'])->whereNumber('id');
    Route::get('suggest', [PublicDirectoryController::class, 'suggest']);
    Route::get('forms', [PublicDirectoryController::class, 'forms']);
    Route::get('lookup/{type}', [PublicDirectoryController::class, 'lookup'])->whereIn('type', ['brands', 'generics']);
    Route::get('sitemap', [PublicDirectoryController::class, 'sitemap']);
    Route::get('sitemap/{n}', [PublicDirectoryController::class, 'sitemapChunk'])->whereNumber('n');
});

/*
| Online store API. Public catalogue; customer endpoints need a customer login (separate guard).
*/
Route::prefix('store')->middleware(['throttle:store', 'branch:online'])->group(function () {
    Route::get('settings', [Store\CatalogueController::class, 'settings']);
    Route::get('pages', [Store\PageController::class, 'index']);
    Route::get('pages/{slug}', [Store\PageController::class, 'show']);
    Route::get('medicine-images/{token}/{width}/{format?}', [Store\MedicineImageController::class, 'show'])->whereNumber('width')->whereIn('format', ['webp', 'avif']);
    Route::get('config', [Store\ConfigController::class, 'show']);
    Route::get('storefront-images/{token}/{width}', [Store\ConfigController::class, 'image'])->whereNumber('width');
    // Order tracking by order number + phone, no login; rate-limited; the invoice link is signed and lasts 15 minutes.
    Route::post('orders/track', [Store\TrackController::class, 'show'])->middleware('throttle:track');
    Route::get('track/invoice/{order}', [Store\TrackController::class, 'invoice'])->whereNumber('order')->name('store.track.invoice')->middleware('signed:relative');
    Route::get('branding/{kind}', [Store\BrandingController::class, 'show'])->whereIn('kind', ['logo', 'favicon']);
    Route::get('home', [Store\CatalogueController::class, 'home']);
    Route::get('categories', [Store\CatalogueController::class, 'categories']);
    Route::get('{type}', [Store\CatalogueController::class, 'lookup'])->whereIn('type', ['brands', 'generics']);
    Route::get('locations', [Store\LocationController::class, 'index']);
    Route::get('products', [Store\CatalogueController::class, 'index']);
    Route::get('products/{id}', [Store\CatalogueController::class, 'show'])->whereNumber('id');

    Route::post('auth/register', [Store\AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('auth/login', [Store\AuthController::class, 'login'])->middleware('throttle:10,1');
    // Password reset by one-time code (SMS through MessageProvider; the fake driver writes to the log).
    Route::post('auth/password/forgot', [Store\AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('auth/password/reset', [Store\AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    // The gateway sends the customer's browser here; the payment is re-checked with the gateway itself.
    Route::match(['get', 'post'], 'payments/{provider}/callback', Store\PaymentCallbackController::class)
        ->name('store.payments.callback');

    Route::middleware(['auth:customer', 'actor:customer', 'locale'])->group(function () {
        Route::post('auth/logout', [Store\AuthController::class, 'logout']);
        Route::post('auth/otp/send', [Store\AuthController::class, 'sendCode'])->middleware('throttle:5,1');
        Route::post('auth/otp/verify', [Store\AuthController::class, 'verifyCode'])->middleware('throttle:10,1');
        Route::get('me/history', [Store\AuthController::class, 'history']);
        Route::get('me/cart', [Store\CartController::class, 'show']);
        Route::put('me/cart', [Store\CartController::class, 'update']);
        Route::post('me/cart/merge', [Store\CartController::class, 'merge']);
        Route::delete('me/cart', [Store\CartController::class, 'destroy']);
        Route::get('me', [Store\AuthController::class, 'me']);
        Route::put('me', [Store\AuthController::class, 'update']);
        Route::put('me/language', [Store\AuthController::class, 'setLanguage']);

        Route::get('reminders', [Store\ReminderController::class, 'index']);
        Route::put('reminders/consent', [Store\ReminderController::class, 'consent']);
        Route::post('reminders', [Store\ReminderController::class, 'store']);
        Route::delete('reminders/{id}', [Store\ReminderController::class, 'destroy']);

        Route::get('addresses', [Store\AddressController::class, 'index']);
        Route::post('addresses', [Store\AddressController::class, 'store']);
        Route::put('addresses/{id}', [Store\AddressController::class, 'update']);
        Route::delete('addresses/{id}', [Store\AddressController::class, 'destroy']);

        Route::post('checkout/quote', [Store\OrderController::class, 'quote']);
        Route::get('orders', [Store\OrderController::class, 'index']);
        Route::post('orders', [Store\OrderController::class, 'store'])->middleware('throttle:checkout');
        Route::get('orders/{orderNo}', [Store\OrderController::class, 'show']);
        Route::get('orders/{orderNo}/invoice', [Store\OrderController::class, 'invoice']);
        Route::post('orders/{orderNo}/pay', [Store\OrderController::class, 'pay']);
        Route::post('orders/{orderNo}/cancel', [Store\OrderController::class, 'cancel']);
        Route::post('orders/{orderNo}/prescriptions', [Store\OrderController::class, 'uploadPrescription']);
        Route::get('prescriptions/{prescription}/file', Store\PrescriptionFileController::class);

        Route::get('requests', [Store\MedicineRequestController::class, 'index']);
        Route::post('requests', [Store\MedicineRequestController::class, 'store'])->middleware('throttle:medicine-request');
        Route::post('requests/{id}/cancel', [Store\MedicineRequestController::class, 'cancel'])->whereNumber('id');
    });
});

/*
| Chat webhooks (WhatsApp Cloud API, Messenger). Public, but every POST must carry a valid signature.
*/
Route::prefix('webhooks')->middleware(['throttle:120,1', 'branch:online'])->group(function () {
    // Payment notifications: off unless switched on in .env (config/store.php "webhooks"); every message is checked and processed once.
    // SMS delivery reports: 404 unless the configured gateway takes them (docs/sms-connector.md).
    Route::match(['get', 'post'], 'sms/delivery', SmsDeliveryReportController::class);
    Route::post('payments/bkash', [Store\PaymentWebhookController::class, 'bkash']);
    Route::post('payments/sslcommerz', [Store\PaymentWebhookController::class, 'sslcommerz']);
    Route::get('{channel}', [ChatWebhookController::class, 'verify'])->whereIn('channel', ['whatsapp', 'messenger']);
    Route::post('{channel}', [ChatWebhookController::class, 'receive'])->whereIn('channel', ['whatsapp', 'messenger']);
});
