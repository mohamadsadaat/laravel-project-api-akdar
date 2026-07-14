<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\DoctorDashboardController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SpecialtyController;
use App\Http\Controllers\Api\VitalMeasurementController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::prefix('auth')->controller(AuthController::class)->group(function (): void {
        Route::post('register', 'register');
        Route::post('login', 'login');
        Route::post('dashboard-login', 'dashboardLogin');
        Route::post('forgot-password', 'forgotPassword');
        Route::post('reset-password', 'resetPassword');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('dashboard/me', [AuthController::class, 'dashboardMe']);
    });

    Route::middleware(['auth:sanctum', 'patient'])->group(function (): void {
        Route::get('me', [MeController::class, 'show']);
        Route::patch('me', [MeController::class, 'update']);
        Route::post('me/avatar', [MeController::class, 'avatar']);
        Route::get('dashboard', DashboardController::class);

        Route::get('specialties', [SpecialtyController::class, 'index']);
        Route::get('doctors', [DoctorController::class, 'index']);
        Route::get('doctors/{doctor}', [DoctorController::class, 'show']);
        Route::get('doctors/{doctor}/availability', [DoctorController::class, 'availability']);

        Route::get('appointments', [AppointmentController::class, 'index']);
        Route::post('appointments', [AppointmentController::class, 'store']);
        Route::patch('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
        Route::patch('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule']);

        Route::get('medical-records', [MedicalRecordController::class, 'index']);
        Route::get('medical-records/{record}', [MedicalRecordController::class, 'show']);
        Route::get('medical-records/{record}/prescription', [MedicalRecordController::class, 'prescription']);
        Route::get('attachments/{attachment}/download', [MedicalRecordController::class, 'download'])->name('api.v1.attachments.download');

        Route::get('vital-measurements', [VitalMeasurementController::class, 'index']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'read']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('device-tokens', [DeviceTokenController::class, 'store']);
    });

    Route::prefix('doctor-dashboard')->middleware(['auth:sanctum', 'role:doctor'])->controller(DoctorDashboardController::class)->group(function (): void {
        Route::get('overview', 'overview');
        Route::get('appointments', 'appointments');
        Route::post('appointments', 'createAppointment');
        Route::get('availability', 'availability');
        Route::patch('appointments/{appointment}/status', 'updateAppointmentStatus');
        Route::patch('appointments/{appointment}/reschedule', 'rescheduleAppointment');
        Route::get('patients', 'patients');
        Route::get('patients/{patient}', 'patient');
        Route::patch('patients/{patient}/profile', 'updatePatientProfile');
        Route::post('patients/{patient}/records', 'createPatientRecord');
        Route::post('patients/{patient}/vitals', 'createPatientVital');
        Route::get('schedule', 'schedule');
        Route::put('schedule', 'updateSchedule');
        Route::post('time-offs', 'createTimeOff');
    });

    Route::prefix('admin-dashboard')->middleware(['auth:sanctum', 'role:admin'])->controller(AdminDashboardController::class)->group(function (): void {
        Route::get('overview', 'overview');
        Route::get('users', 'users');
        Route::patch('users/{user}', 'updateUser');
        Route::get('appointments', 'appointments');
        Route::get('doctors', 'doctors');
        Route::post('doctors', 'createDoctor');
        Route::patch('doctors/{doctor}', 'updateDoctor');
        Route::get('catalogs', 'catalogs');
        Route::post('specialties', 'createSpecialty');
        Route::post('facilities', 'createFacility');
        Route::get('support', 'supportSummary');
    });
});
