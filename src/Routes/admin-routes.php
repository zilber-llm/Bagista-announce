<?php

use Illuminate\Support\Facades\Route;
use Norea\Announce\Http\Controllers\Admin\AnnouncementController;

Route::group(['middleware' => ['web', 'admin'], 'prefix' => config('app.admin_url')], function () {
    Route::get('marketing/announcements', [AnnouncementController::class, 'index'])
        ->name('announce.admin.index');

    Route::post('marketing/announcements/send', [AnnouncementController::class, 'send'])
        ->name('announce.admin.send');

    Route::post('marketing/announcements/subscribers', [AnnouncementController::class, 'subscribers'])
        ->name('announce.admin.subscribers');
});
