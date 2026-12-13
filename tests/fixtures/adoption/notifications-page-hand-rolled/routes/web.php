<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::get('/notifications', fn () => Inertia::render('Notifications/Index', ['notifications' => request()->user()->notifications()->paginate()]));
});
