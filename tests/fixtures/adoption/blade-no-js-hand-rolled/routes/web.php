<?php

use Illuminate\Support\Facades\Route;

Route::get('/k/{hub}/sign-in/{token}', fn () => view('customer-sign-in'))->name('customer.sign-in.link');
Route::put('/k/{hub}/sign-in/{token}', fn () => redirect('/'))->name('customer.sign-in.confirm');
Route::get('/menu-proposals/{token}', fn () => view('menu-proposal-approval'))->name('menu-proposal.link');
Route::put('/menu-proposals/{token}', fn () => redirect('/'))->name('menu-proposal.approve');
