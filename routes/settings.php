<?php

use App\Http\Controllers\Predictions\EditPredictionPreferencesController;
use App\Http\Controllers\Settings\ConfirmSocialLinkController;
use App\Http\Controllers\Settings\DeleteAccountController;
use App\Http\Controllers\Settings\EditAccountController;
use App\Http\Controllers\Settings\SendDeletionCodeController;
use App\Http\Controllers\Settings\UpdateAccountController;
use App\Http\Controllers\Settings\UpdatePasswordController;
use App\Http\Controllers\Settings\UpdatePredictionPreferencesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('predictions/preferences', EditPredictionPreferencesController::class)
        ->name('predictions.preferences');

    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', EditAccountController::class)->name('edit-account');
    Route::patch('settings/profile', UpdateAccountController::class)->middleware('throttle:6,1,profile')->name('update-account');
    Route::patch('settings/prediction-preferences', UpdatePredictionPreferencesController::class)
        ->name('update-prediction-preferences');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('settings/social-link', ConfirmSocialLinkController::class)->middleware('throttle:6,1,link')->name('confirm-social-link');
    Route::post('settings/deletion-code', SendDeletionCodeController::class)->middleware('throttle:3,1,code')->name('send-deletion-code');
    Route::delete('settings/profile', DeleteAccountController::class)->middleware('throttle:6,1,delete')->name('delete-account');

    Route::put('settings/password', UpdatePasswordController::class)
        ->middleware('throttle:6,1,password')
        ->name('update-password');
});
