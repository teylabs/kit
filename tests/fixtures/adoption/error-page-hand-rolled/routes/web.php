<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->get('/next', fn () => Inertia::render('Next/Index'))->name('next');
