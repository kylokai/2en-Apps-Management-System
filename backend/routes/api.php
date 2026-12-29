<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\ClaimController;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::post('/login', [AuthController::class, 'login']);

Route::prefix('staff')->group(function () {
    Route::get('/', [StaffController::class, 'index']);
    Route::post('/', [StaffController::class, 'store']);
    Route::put('/{id}', [StaffController::class, 'update']);
});

Route::prefix('attendance')->group(function () {
    Route::get('/', [AttendanceController::class, 'index']);
    Route::post('/clock-in', [AttendanceController::class, 'clockIn']);
    Route::post('/clock-out', [AttendanceController::class, 'clockOut']);
});

Route::prefix('leave')->group(function () {
    Route::get('/', [LeaveController::class, 'index']);
    Route::post('/', [LeaveController::class, 'store']);
    Route::post('/{id}/status', [LeaveController::class, 'updateStatus']);
});

Route::prefix('claims')->group(function () {
    Route::get('/', [ClaimController::class, 'index']);
    Route::post('/', [ClaimController::class, 'store']);
    Route::get('/pantry-quota', [ClaimController::class, 'checkPantryQuota']);
    Route::get('/export', [ClaimController::class, 'exportCsv']);
    Route::get('/{id}', [ClaimController::class, 'show']);
    Route::post('/{id}/approve', [ClaimController::class, 'approveManager']);
    Route::post('/{id}/reject', [ClaimController::class, 'reject']);
    Route::post('/{id}/kiv', [ClaimController::class, 'kivHr']);
    Route::post('/scan-receipt', [ClaimController::class, 'scanReceipt']);
    Route::post('/{id}/verify', [ClaimController::class, 'verifyHr']);
    Route::post('/{id}/pay', [ClaimController::class, 'recordPayment']);
    Route::post('/{id}/resubmit', [ClaimController::class, 'resubmit']);
});
