<?php

use Illuminate\Support\Facades\Route;
use Signup\WelcomeController;

// /api/client/extensions/signup: everybody who is signed in, and only for themselves.
Route::get('/welcome', [WelcomeController::class, 'show']);
Route::delete('/welcome', [WelcomeController::class, 'done']);
// The words of our own pages, for any language but English. See src/words.ts.
Route::get('/words/{language}', [WelcomeController::class, 'words'])->where('language', '[A-Za-z_-]{2,12}');
