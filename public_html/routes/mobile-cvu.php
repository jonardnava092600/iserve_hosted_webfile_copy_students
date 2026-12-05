<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CvuFlowController;
use App\Http\Controllers\MobileCvuController;
use App\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile/cvu')->name('mobile.cvu.')->group(function () {
    Route::get('/session', [MobileCvuController::class, 'session'])->middleware('throttle:60,1')->name('session');
    Route::middleware(['guest', 'throttle:5,1'])->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->name('login');
        Route::post('/register', [AuthController::class, 'register'])->name('register');
        Route::post('/challenge', [AuthController::class, 'challenge'])->name('challenge');
        Route::post('/forgot-password', [AuthController::class, 'forgot'])->name('forgot');
    });
    Route::post('/resend-verification', [AuthController::class, 'resendVerification'])->middleware(['auth', 'throttle:3,1'])->name('resendVerification');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
    Route::middleware(['auth', 'verified', \App\Http\Middleware\EnsureMobileCvuStudent::class, 'throttle:60,1'])->group(function () {
        Route::get('/records', [MobileCvuController::class, 'records'])->name('records');
        Route::get('/profile', [MobileCvuController::class, 'profile'])->name('profile');
Route::post('/profile', [MobileCvuController::class, 'updateProfile'])->name('updateProfile');
Route::post('/profile/avatar', [MobileCvuController::class, 'updateAvatar'])->name('updateAvatar');
        Route::get('/events', [MobileCvuController::class, 'events'])->name('events');
        Route::get('/organizations', [MobileCvuController::class, 'organizations'])->name('organizations');
        Route::get('/leaderboard', [MobileCvuController::class, 'leaderboard'])->name('leaderboard');
        Route::get('/posts', [MobileCvuController::class, 'posts'])->name('posts');
Route::post('/posts', [MobileCvuController::class, 'createPost'])->name('createPost');
        Route::get('/members', [MobileCvuController::class, 'members'])->name('members');
        Route::get('/proposals', [MobileCvuController::class, 'proposals'])->name('proposals');
        Route::post('/proposals', [MobileCvuController::class, 'submitProposal'])->name('proposals.submit');
        Route::get('/proposals/{proposal}', [MobileCvuController::class, 'proposal'])->name('proposals.show');
        Route::post('/proposals/{proposal}/revise', [MobileCvuController::class, 'reviseProposal'])->name('proposals.revise');
        Route::get('/announcements', [MobileCvuController::class, 'announcements'])->name('announcements');
        Route::get('/achievements', [MobileCvuController::class, 'achievements'])->name('achievements');
        Route::get('/tuition', [MobileCvuController::class, 'tuition'])->name('tuition');
        Route::get('/scholar', [MobileCvuController::class, 'scholar'])->name('scholar');
        Route::post('/scholar', [MobileCvuController::class, 'submitScholar'])->name('scholar.submit');
        Route::get('/manual', [MobileCvuController::class, 'manual'])->name('manual');
        Route::get('/manual/download', [MobileCvuController::class, 'manualDownload'])->name('manual.download');
        Route::post('/organization', [PortalController::class, 'updateOrganizationApi'])->name('organization.update');
        Route::post('/confirm', [CvuFlowController::class, 'confirmStudent'])->middleware('throttle:5,1')->name('confirm');
        Route::post('/clock', [PortalController::class, 'clock'])->name('clock');
        Route::post('/journal', [PortalController::class, 'journal'])->name('journal');
        Route::post('/attendance/{attendance}/revise', [PortalController::class, 'reviseAttendance'])->name('attendance.revise');
    });
});
