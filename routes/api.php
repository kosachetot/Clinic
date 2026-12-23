<?php

use App\Http\Controllers\AnnualMedicalExamController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\PhilpenAssessmentController;
use Illuminate\Support\Facades\Route;

// At most 5 login attempts per minute, to slow down password guessing
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

// Everything below needs a valid login token (Authorization: Bearer <token>)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/divisions', [DivisionController::class, 'index']);
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
    Route::get('/dashboard/coverage', [DashboardController::class, 'coverage']);
    Route::get('/dashboard/members', [DashboardController::class, 'members']);
    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    // These must stay ABOVE the apiResource lines, otherwise "years" and "export" are read as an ID
    Route::get('/philpen-assessments/years', [PhilpenAssessmentController::class, 'years']);
    Route::get('/philpen-assessments/export', [PhilpenAssessmentController::class, 'export']);
    Route::get('/annual-medical-exams/years', [AnnualMedicalExamController::class, 'years']);
    Route::get('/annual-medical-exams/export', [AnnualMedicalExamController::class, 'export']);

    Route::apiResource('philpen-assessments', PhilpenAssessmentController::class);
    Route::apiResource('annual-medical-exams', AnnualMedicalExamController::class);
});
