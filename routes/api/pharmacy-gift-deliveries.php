<?php

use App\Http\Controllers\Api\PharmacyGiftDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('pharmacy-gift-deliveries')->name('pharmacy-gift-deliveries.')->group(function () {
    Route::get('/pharmacies', [PharmacyGiftDeliveryController::class, 'pharmacies'])->name('pharmacies');
    Route::get('/', [PharmacyGiftDeliveryController::class, 'index'])->name('index');
    Route::post('/', [PharmacyGiftDeliveryController::class, 'store'])->name('store');
});
