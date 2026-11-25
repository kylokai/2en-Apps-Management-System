<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\LeaveController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/leave/bootstrap', [LeaveController::class, 'bootstrap']);
    Route::get('/leave/summary', [LeaveController::class, 'summary']);

    Route::get('/leave/requests', [LeaveController::class, 'index']);
    Route::post('/leave/requests', [LeaveController::class, 'store']);
    Route::get('/leave/requests/{id}', [LeaveController::class, 'show']);
    Route::post('/leave/requests/{id}/decide', [LeaveController::class, 'decide']);
    Route::post('/leave/requests/{id}/approve', [LeaveController::class, 'approve']);
    Route::post('/leave/requests/{id}/reject', [LeaveController::class, 'reject']);
    Route::post('/leave/requests/{id}/clarify', [LeaveController::class, 'clarify']);
    Route::post('/leave/requests/{id}/cancel', [LeaveController::class, 'cancel']);

    Route::get('/notifications', [LeaveController::class, 'notifications']);
    Route::post('/notifications/read', [LeaveController::class, 'markNotificationsRead']);

    Route::get('/holidays', [LeaveController::class, 'holidays']);
    Route::post('/holidays', [LeaveController::class, 'addHoliday']);
    Route::delete('/holidays/{id}', [LeaveController::class, 'deleteHoliday']);
});
