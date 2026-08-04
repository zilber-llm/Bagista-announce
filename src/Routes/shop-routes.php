<?php

use Illuminate\Support\Facades\Route;
use Norea\Announce\Http\Controllers\Shop\NotifyController;

/*
 * Public "notify me" capture.
 *
 * Registered deliberately OUTSIDE the `web` middleware group so it is not
 * subject to CSRF verification: the form lives on storefront pages that may be
 * cached, which would make an embedded CSRF token stale and reject the request.
 * This is a low-risk, write-only email capture, so it is rate-limited instead.
 */
Route::post('announce/notify', [NotifyController::class, 'store'])
    ->middleware('throttle:15,1')
    ->name('announce.notify');
