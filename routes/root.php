<?php

use Illuminate\Support\Facades\Route;
use Signup\GuestController;

// /signup: open to everybody. Every action limits how often and says nothing about who has an account.
Route::get('/', fn (GuestController $guest) => $guest->open());
Route::get('/invite/{code}', [GuestController::class, 'invite'])->where('code', '[A-Za-z0-9_-]{1,40}');
Route::get('/confirm/{uuid}/{token}', [GuestController::class, 'confirmLink'])->whereUuid('uuid')->where('token', '[a-f0-9]{64}');
Route::get('/form', [GuestController::class, 'form']);
Route::post('/ask', [GuestController::class, 'ask']);
Route::post('/again', [GuestController::class, 'again']);
Route::post('/confirm', [GuestController::class, 'confirm']);
