<?php

use App\Http\Controllers\Api\MembershipController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\V1\MahasiswaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::apiResource('mahasiswa', MahasiswaController::class);
});

Route::get('/mahasiswa', [MembershipController::class, 'mahasiswaIndex']);
Route::get('/membership-plans', [MembershipController::class, 'plans']);
Route::post('/memberships', [MembershipController::class, 'store']);
Route::get('/memberships/{membership}', [MembershipController::class, 'show']);

Route::post('/webhooks/midtrans', [MidtransWebhookController::class, 'handle']);
