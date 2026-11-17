<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\BusinessSettingsController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ControlledRegisterController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\DrugClassController;
use App\Http\Controllers\Api\ExpiryController;
use App\Http\Controllers\Api\GenericController;
use App\Http\Controllers\Api\MedicineController;
use App\Http\Controllers\Api\PosController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SaleReturnController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\UnitController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    Route::apiResource('brands', BrandController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('units', UnitController::class);
    Route::apiResource('suppliers', SupplierController::class);
    Route::get('controlled-register', [ControlledRegisterController::class, 'index']);
    Route::apiResource('customers', CustomerController::class);
    Route::apiResource('doctors', DoctorController::class);
    Route::apiResource('generics', GenericController::class);
    Route::apiResource('drug-classes', DrugClassController::class);
    Route::apiResource('medicines', MedicineController::class);
    Route::get('batches', [BatchController::class, 'index']);
    Route::post('batches', [BatchController::class, 'store']);
    Route::post('batches/{batch}/write-off', [BatchController::class, 'writeOff']);
    Route::get('stock', [StockController::class, 'index']);
    Route::get('expiry/summary', [ExpiryController::class, 'summary']);
    Route::get('expiry', [ExpiryController::class, 'index']);

    Route::get('pos/search', [PosController::class, 'search']);
    Route::get('pos/medicines/{medicine}/alternatives', [PosController::class, 'alternatives']);
    Route::post('pos/sales', [PosController::class, 'store']);

    Route::get('settings/business', [BusinessSettingsController::class, 'show']);
    Route::put('settings/business', [BusinessSettingsController::class, 'update']);

    Route::get('shifts/current', [ShiftController::class, 'current']);
    Route::post('shifts/open', [ShiftController::class, 'open']);
    Route::get('shifts', [ShiftController::class, 'index']);
    Route::get('shifts/{shift}', [ShiftController::class, 'show']);
    Route::post('shifts/{shift}/close', [ShiftController::class, 'close']);

    Route::get('sales', [SaleController::class, 'index']);
    Route::get('sales/{sale}', [SaleController::class, 'show']);
    Route::post('sales/{sale}/returns', [SaleReturnController::class, 'store']);
    Route::get('sale-returns', [SaleReturnController::class, 'index']);
});
