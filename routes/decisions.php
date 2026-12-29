<?php

use App\Http\Controllers\Administration\RegistrationApplicationReviewController;
use App\Http\Controllers\Finance\FinancialPeriodController;
use App\Http\Controllers\Subscriptions\SubscriptionController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/register/complete/{token}', [RegistrationApplicationReviewController::class, 'completionForm'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('register.complete');
    Route::post('/register/complete/{token}', [RegistrationApplicationReviewController::class, 'complete'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:5,1')
        ->name('register.complete.store');
});

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscriptions.show');
    Route::get('/enterprises/{enterprise}/subscription', [SubscriptionController::class, 'show'])->name('enterprises.subscriptions.show');
    Route::post('/enterprises/{enterprise}/subscription/payments', [SubscriptionController::class, 'pay'])->name('enterprises.subscriptions.pay');
    Route::post('/enterprises/{enterprise}/subscription/plan', [SubscriptionController::class, 'changePlan'])->name('enterprises.subscriptions.plan');
    Route::post('/enterprises/{enterprise}/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('enterprises.subscriptions.cancel');
    Route::post('/enterprises/{enterprise}/financial-periods', [FinancialPeriodController::class, 'store'])->name('enterprises.financial-periods.store');
    Route::post('/financial-periods/{period}/reopen', [FinancialPeriodController::class, 'reopen'])->name('financial-periods.reopen');

    Route::middleware('role:beacon_admin')->group(function () {
        Route::get('/admin/registration-applications', [RegistrationApplicationReviewController::class, 'index'])->name('admin.registration-applications.index');
        Route::post('/admin/registration-applications/{application}', [RegistrationApplicationReviewController::class, 'decide'])->name('admin.registration-applications.decide');
        Route::post('/admin/users/{user}/two-factor/approve', [\App\Http\Controllers\Administration\TwoFactorApprovalController::class, 'approve'])->name('admin.users.two-factor.approve');

        Route::get('/admin/subscriptions', [SubscriptionController::class, 'index'])->name('admin.subscriptions.index');
        Route::post('/admin/subscription-payments/{payment}/confirm', [SubscriptionController::class, 'confirm'])->name('admin.subscription-payments.confirm');
        Route::post('/admin/subscriptions/settings', [SubscriptionController::class, 'settings'])->name('admin.subscriptions.settings');
    });
});
