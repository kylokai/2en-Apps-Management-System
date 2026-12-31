<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\ClaimController;
use App\Http\Controllers\LeaveController as LeaveModuleController;
use App\Http\Controllers\Api\PayslipController;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::post('/login', [AuthController::class, 'login']);
Route::middleware('auth:sanctum')->get('/user', [AuthController::class, 'user']);

Route::prefix('staff')->group(function () {
    Route::get('/', [StaffController::class, 'index']);
    Route::post('/', [StaffController::class, 'store']);
    Route::put('/{id}', [StaffController::class, 'update']);
});

Route::prefix('attendances')->group(function () {
    Route::get('/', [AttendanceController::class, 'index']);
    Route::post('/preview', [AttendanceController::class, 'previewFiles']);
    Route::post('/import', [AttendanceController::class, 'importExcel']);
    Route::post('/logs/{id}/revise', [AttendanceController::class, 'reviseLog']);
    Route::delete('/{id}', [AttendanceController::class, 'destroy']);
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

Route::prefix('payslips')->group(function () {
    Route::get('/', [PayslipController::class, 'index']);
    Route::post('/', [PayslipController::class, 'store']);
    Route::get('/{id}/download', [PayslipController::class, 'download'])->whereNumber('id');
    Route::delete('/{id}', [PayslipController::class, 'destroy'])->whereNumber('id');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('leave')->group(function () {
        Route::get('/bootstrap', [LeaveModuleController::class, 'bootstrap']);
        Route::get('/summary', [LeaveModuleController::class, 'summary']);
        Route::get('/requests', [LeaveModuleController::class, 'index']);
        Route::post('/requests', [LeaveModuleController::class, 'store']);
        Route::post('/requests/{id}/decide', [LeaveModuleController::class, 'decide']);
        Route::post('/requests/{id}/approve', [LeaveModuleController::class, 'approve']);
        Route::post('/requests/{id}/reject', [LeaveModuleController::class, 'reject']);
        Route::post('/requests/{id}/clarify', [LeaveModuleController::class, 'clarify']);
        Route::post('/requests/{id}/cancel', [LeaveModuleController::class, 'cancel']);
    });

    Route::prefix('notifications')->group(function () {
        Route::get('/', [LeaveModuleController::class, 'notifications']);
        Route::post('/read', [LeaveModuleController::class, 'markNotificationsRead']);
    });

    Route::prefix('holidays')->group(function () {
        Route::get('/', [LeaveModuleController::class, 'holidays']);
        Route::post('/', [LeaveModuleController::class, 'addHoliday']);
        Route::delete('/{id}', [LeaveModuleController::class, 'deleteHoliday']);
    });
});