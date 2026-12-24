<?php

use Illuminate\Support\Facades\Route;
use Signup\AdminController;

// /api/admin/extensions/signup: administrators only, the panel sees to it.
Route::get('/', [AdminController::class, 'overview']);
Route::get('/count', [AdminController::class, 'count']);
Route::get('/people', [AdminController::class, 'people']);
Route::post('/people/{person}/yes', [AdminController::class, 'yes'])->whereNumber('person');
Route::post('/people/{person}/no', [AdminController::class, 'no'])->whereNumber('person');
Route::get('/users/{account}', [AdminController::class, 'user'])->whereNumber('account');
Route::get('/invites', [AdminController::class, 'invites']);
Route::post('/invites', [AdminController::class, 'addInvite']);
Route::delete('/invites/{invite}', [AdminController::class, 'removeInvite'])->whereNumber('invite');
Route::get('/options', [AdminController::class, 'options']);
Route::put('/options', [AdminController::class, 'saveOptions']);
