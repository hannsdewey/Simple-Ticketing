<?php

use App\Http\Controllers\Api\ServiceRequestController;
use Illuminate\Support\Facades\Route;

Route::get('/requests', [ServiceRequestController::class, 'index']);
Route::post('/requests', [ServiceRequestController::class, 'store']);
Route::patch('/requests/{serviceRequest}', [ServiceRequestController::class, 'update']);
Route::delete('/requests/{serviceRequest}', [ServiceRequestController::class, 'destroy']);
Route::apiResource('requests', ServiceRequestController::class);
Route::post('requests/{serviceRequest}/comments', [ServiceRequestController::class, 'storeComment']);