<?php

use Illuminate\Support\Facades\Route;
use Norea\Announce\Http\Controllers\Shop\NotifyController;

Route::middleware(['web', 'shop'])->prefix('announce')->name('shop.announce.')->group(function () {
    Route::get('card-status', [NotifyController::class, 'cardStatus'])->middleware('throttle:120,1,announce-card-status:')->name('card_status');
    Route::post('notify', [NotifyController::class, 'store'])->middleware('throttle:announce')->name('notify');
    Route::get('confirm/{subscriber}', [NotifyController::class, 'confirm'])->middleware(['signed', 'throttle:30,1'])->name('confirm');
    Route::get('unsubscribe/{subscriber}', [NotifyController::class, 'unsubscribe'])->middleware(['signed', 'throttle:30,1'])->name('unsubscribe');
});
