<?php

use App\Infrastructure\Auth\Ownership\OwnedResource;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Http\Middleware\EnsureOwnership;
use App\Infrastructure\Http\Middleware\RateLimit;
use App\Infrastructure\Http\Middleware\RequireRole;
use App\Infrastructure\Http\MiddlewareAlias;
use App\Infrastructure\RateLimit\RateLimitPolicy;
use App\Modules\Appointments\Controllers\AppointmentsController;
use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Doctors\Controllers\DoctorsController;
use App\Modules\Health\Controllers\HealthController;
use App\Modules\Slots\Controllers\SlotsController;
use App\Modules\Specialties\Controllers\SpecialtiesController;
use Illuminate\Support\Facades\Route;

/*
| Middleware order on a protected route (contracts/endpoints.md "Guard order"):
| auth.jwt -> role -> uuid.params -> owns -> idempotent -> request validation (FormRequest).
| Every route under the auth.jwt group MUST declare RequireRole::of(...); Authenticate denies
| any that doesn't (deny by default), and tests/Feature/RouteAccessTest enforces it.
*/

$anyRole = RequireRole::of(UserRole::Patient, UserRole::Doctor, UserRole::Admin);
$patient = RequireRole::of(UserRole::Patient);
$doctor = RequireRole::of(UserRole::Doctor);
$admin = RequireRole::of(UserRole::Admin);
$doctorOrAdmin = RequireRole::of(UserRole::Doctor, UserRole::Admin);
$ownsAppointment = EnsureOwnership::of(OwnedResource::Appointment, 'appointmentId');
$ownsSlot = EnsureOwnership::of(OwnedResource::Slot, 'slotId');
$uuid = MiddlewareAlias::UUID_PARAMS;
$idempotent = MiddlewareAlias::IDEMPOTENT;

// Unversioned infrastructure probes (feature 001); they satisfy the brief's "/v1/health".
Route::prefix('health')->name('health.')->group(function (): void {
    Route::get('live', [HealthController::class, 'live'])->name('live');
    Route::get('ready', [HealthController::class, 'ready'])->name('ready');
});

Route::prefix('v1')->group(function () use ($anyRole, $patient, $doctor, $admin, $doctorOrAdmin, $ownsAppointment, $ownsSlot, $uuid, $idempotent): void {
    // Public: register, login, refresh, logout.
    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function (): void {
        Route::post('register', 'register')->middleware(RateLimit::policy(RateLimitPolicy::Register))->name('register');
        Route::post('login', 'login')->middleware(RateLimit::policy(RateLimitPolicy::Login))->name('login');
        Route::post('refresh', 'refresh')->middleware(RateLimit::policy(RateLimitPolicy::Refresh))->name('refresh');
        Route::post('logout', 'logout')->name('logout');
    });

    Route::middleware(MiddlewareAlias::AUTHENTICATE)->group(function () use ($anyRole, $patient, $doctor, $admin, $doctorOrAdmin, $ownsAppointment, $ownsSlot, $uuid, $idempotent): void {
        Route::controller(SpecialtiesController::class)->prefix('specialties')->name('specialties.')->group(function () use ($anyRole, $admin): void {
            Route::get('/', 'index')->middleware($anyRole)->name('index');
            Route::post('/', 'store')->middleware($admin)->name('store');
        });

        Route::prefix('doctors')->name('doctors.')->group(function () use ($anyRole, $admin, $uuid): void {
            Route::get('/', [DoctorsController::class, 'index'])->middleware($anyRole)->name('index');
            Route::post('/', [DoctorsController::class, 'store'])->middleware($admin)->name('store');
            Route::get('{doctorId}', [DoctorsController::class, 'show'])->middleware([$anyRole, $uuid])->name('show');
            Route::patch('{doctorId}', [DoctorsController::class, 'update'])->middleware([$admin, $uuid])->name('update');
            Route::get('{doctorId}/slots', [SlotsController::class, 'free'])->middleware([$anyRole, $uuid])->name('slots.free');
        });

        Route::controller(SlotsController::class)->prefix('slots')->name('slots.')->group(function () use ($doctor, $doctorOrAdmin, $ownsSlot, $uuid): void {
            Route::post('/', 'store')->middleware($doctor)->name('store');
            Route::get('/', 'index')->middleware($doctorOrAdmin)->name('index');
            Route::delete('{slotId}', 'destroy')->middleware([$doctor, $uuid, $ownsSlot])->name('destroy');
        });

        Route::controller(AppointmentsController::class)->prefix('appointments')->name('appointments.')->group(function () use ($anyRole, $patient, $ownsAppointment, $uuid, $idempotent): void {
            Route::post('/', 'store')->middleware([$patient, $idempotent])->name('book');
            Route::get('/', 'index')->middleware($anyRole)->name('index');
            Route::get('{appointmentId}', 'show')->middleware([$anyRole, $uuid, $ownsAppointment])->name('show');
            Route::post('{appointmentId}/cancel', 'cancel')->middleware([$patient, $uuid, $ownsAppointment, $idempotent])->name('cancel');
            Route::post('{appointmentId}/reschedule', 'reschedule')->middleware([$patient, $uuid, $ownsAppointment, $idempotent])->name('reschedule');
        });
    });
});
