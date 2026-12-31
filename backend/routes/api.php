<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\ClaimController;
use App\Http\Controllers\LeaveController as LeaveModuleController;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'database' => DB::connection()->getDatabaseName(),
        'total_employees' => DB::table('employees')->count(),
    ]);
});

Route::post('/login', [AuthController::class, 'login']);
Route::middleware('auth:sanctum')->get('/user', [AuthController::class, 'user']);

Route::prefix('staff')->group(function () {
    Route::get('/', [StaffController::class, 'index']);
    Route::post('/', [StaffController::class, 'store']);
    Route::get('/{id}', [StaffController::class, 'show']);
    Route::patch('/{id}', [StaffController::class, 'update']);
});

Route::prefix('attendances')->group(function () {
    Route::get('/', [AttendanceController::class, 'index']);
    Route::post('/preview', [AttendanceController::class, 'previewFiles']);
    Route::post('/import', [AttendanceController::class, 'importExcel']);
    Route::post('/logs/{id}/revise', [AttendanceController::class, 'reviseLog']);
    Route::delete('/{id}', [AttendanceController::class, 'destroy']);
});

Route::prefix('claims')->group(function () {
    Route::get('/', [ClaimController::class, 'index']);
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
