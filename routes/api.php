<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UploadController;

Route::get('/uploads', [UploadController::class, 'list']);
Route::post('/uploads', [UploadController::class, 'store']);
Route::get('/uploads/{upload}', [UploadController::class, 'show']);
