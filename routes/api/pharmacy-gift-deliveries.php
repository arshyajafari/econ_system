<?php

use App\Http\Controllers\Api\PharmacyGiftDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('pharmacy-gift-deliveries')->name('pharmacy-gift-deliveries.')->group(function () {
    Route::get('/export', [PharmacyGiftDeliveryController::class, 'export'])->name('export');
    Route::get('/pharmacies', [PharmacyGiftDeliveryController::class, 'pharmacies'])->name('pharmacies');
    Route::get('/inventory', [PharmacyGiftDeliveryController::class, 'inventory'])->name('inventory');
    Route::get('/pending', [PharmacyGiftDeliveryController::class, 'pending'])->name('pending');
    Route::get('/', [PharmacyGiftDeliveryController::class, 'index'])->name('index');
    Route::post('/', [PharmacyGiftDeliveryController::class, 'store'])->name('store');
    Route::post('/{giftId}/approve', [PharmacyGiftDeliveryController::class, 'approve'])->name('approve');
    Route::post('/{giftId}/reject', [PharmacyGiftDeliveryController::class, 'reject'])->name('reject');
});
