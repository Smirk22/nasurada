<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GsmController;
use App\Http\Controllers\RfidController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/rfid-scan', [RfidController::class, 'store']);
Route::get('/rfid-scan/latest', [RfidController::class, 'latest']);

// GSM modem (A7670C) device endpoints.
Route::post('/gsm/sms-status', [GsmController::class, 'smsStatus']);
Route::post('/gsm/status', [GsmController::class, 'status']);
Route::post('/gsm/load', [GsmController::class, 'recordLoad']);
Route::get('/gsm/outbox', [GsmController::class, 'outbox']);
