<?php

use Illuminate\Support\Facades\Route;
use Norea\Announce\Http\Controllers\Admin\AnnouncementController;

Route::middleware(['web', 'admin'])->prefix(config('app.admin_url').'/marketing/announcements')
    ->name('admin.marketing.announcements.')->group(function () {
        Route::get('/', [AnnouncementController::class, 'index'])->name('index');
        Route::post('send', [AnnouncementController::class, 'send'])->name('send');
        Route::get('subscribers/{product}', [AnnouncementController::class, 'subscribers'])->name('subscribers');
        Route::post('subscribers', [AnnouncementController::class, 'updateSubscribers'])->name('subscribers.update');
    });
