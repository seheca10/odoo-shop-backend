<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/products', [App\Http\Controllers\API\V1\ProductController::class, 'testConnection']);
Route::get('/odoo-invoice-test', [App\Http\Controllers\API\V1\ProductController::class, 'createTestInvoice']);
Route::get('/odoo-quote-test', [App\Http\Controllers\API\V1\ProductController::class, 'createTestQuotation']);
Route::get('/search-partners', [App\Http\Controllers\API\V1\ProductController::class, 'searchPartner']);

Route::post('/create-test-quotation', [App\Http\Controllers\API\V1\ProductController::class, 'createTestQuotation']);
Route::post('/send-quotation', [App\Http\Controllers\API\V1\ProductController::class, 'sendQuotation']);