<?php

use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DocumentController::class, 'create'])
    ->name('documents.create');

Route::get('/documents', [DocumentController::class, 'index'])
    ->name('documents.index');

Route::post('/documents', [DocumentController::class, 'store'])
    ->name('documents.store');

Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])
    ->name('documents.destroy');