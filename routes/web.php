<?php

use App\Http\Controllers\AppointmentController as Appointment;
use App\Http\Controllers\AuthController as Auth;
use App\Http\Controllers\PatientController as Patient;
use App\Http\Controllers\ProfessionalController as Professional;
use App\Http\Controllers\ScheduleController as Schedule;
use App\Http\Controllers\SpecialtyController as Specialty;
use App\Http\Controllers\UserController as User;
use Illuminate\Support\Facades\Route;

Route::pattern('appointment', '[0-9]+');

Route::prefix('api')->group(function (): void {
    Route::get('session', [Auth::class, 'session'])->middleware('throttle:60,1');
    Route::middleware('throttle:8,1')->group(function (): void {
        Route::post('login', [Auth::class, 'login']);
        Route::post('register', [Auth::class, 'register']);
    });
    Route::post('logout', [Auth::class, 'logout'])->middleware('auth');
    Route::middleware(['auth', 'auth.session', 'active'])->group(function (): void {
        Route::get('me', [Auth::class, 'me']);
        Route::patch('me/password', [Auth::class, 'changePassword'])->middleware('throttle:8,1');
        Route::get('availability', [Appointment::class, 'availability'])->middleware('throttle:60,1');
        Route::apiResource('specialties', Specialty::class)->only(['index', 'show']);
        Route::apiResource('professionals', Professional::class)->only(['index', 'show']);
        Route::apiResource('appointments', Appointment::class)->only(['index', 'show']);
        Route::get('appointments/{appointment}/history', [Appointment::class, 'history'])->whereNumber('appointment');

        Route::middleware('active:administrador')->group(function (): void {
            Route::apiResource('users', User::class);
            Route::apiResource('specialties', Specialty::class)->only(['store', 'update', 'destroy']);
            Route::apiResource('professionals', Professional::class)->only(['store', 'update', 'destroy']);
        });
        Route::middleware('active:administrador,profesional')->group(function (): void {
            Route::get('professionals/{professional}/schedules', [Schedule::class, 'index']);
            Route::get('professionals/{professional}/schedules/{schedule}', [Schedule::class, 'show']);
            Route::post('professionals/{professional}/schedules', [Schedule::class, 'store']);
            Route::match(['put', 'patch'], 'professionals/{professional}/schedules/{schedule}', [Schedule::class, 'update']);
            Route::delete('professionals/{professional}/schedules/{schedule}', [Schedule::class, 'destroy']);
        });
        Route::middleware('active:administrador,recepcionista')->group(function (): void {
            Route::apiResource('patients', Patient::class)->only(['index', 'store', 'destroy']);
            Route::post('patients/{patient}/identity-code', [Patient::class, 'issueIdentityCode'])->middleware('throttle:12,1');
            Route::patch('appointments/{appointment}/assign', [Appointment::class, 'assign'])->whereNumber('appointment');
        });
        Route::middleware('active:administrador,recepcionista,paciente')->group(function (): void {
            Route::apiResource('patients', Patient::class)->only(['show', 'update']);
            Route::post('appointments', [Appointment::class, 'store']);
            Route::patch('appointments/{appointment}/reschedule', [Appointment::class, 'reschedule'])->whereNumber('appointment');
            Route::patch('appointments/{appointment}/cancel', [Appointment::class, 'cancel'])->whereNumber('appointment');
        });
        Route::patch('appointments/{appointment}/close', [Appointment::class, 'close'])->whereNumber('appointment')
            ->middleware('active:administrador,recepcionista,profesional');
    });
});
