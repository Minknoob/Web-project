<?php

use App\Http\Controllers\Notes\NoteController;
use App\Http\Controllers\Notes\NoteImageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/notes', [NoteController::class, 'index'])->name('notes.index');
    Route::get('/notes/offline', [NoteController::class, 'offlineIndex'])->name('notes.offline');
    Route::post('/notes', [NoteController::class, 'store'])->name('notes.store');
    Route::get('/notes/{note}', [NoteController::class, 'show'])->name('notes.show');
    Route::put('/notes/{note}', [NoteController::class, 'update'])->name('notes.update');
    Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->name('notes.destroy');
    Route::post('/notes/{note}/pin', [NoteController::class, 'togglePin'])->name('notes.pin');
    Route::post('/notes/{note}/lock', [NoteController::class, 'lock'])->name('notes.lock');
    Route::put('/notes/{note}/lock', [NoteController::class, 'changePassword'])->name('notes.lock.change');
    Route::post('/notes/{note}/unlock-check', [NoteController::class, 'unlockCheck'])->name('notes.unlock-check');
    Route::post('/notes/{note}/unlock-session/clear', [NoteController::class, 'clearUnlockSession'])->name('notes.unlock-session.clear');
    Route::delete('/notes/{note}/lock', [NoteController::class, 'unlock'])->name('notes.lock.remove');
    Route::post('/notes/{note}/images', [NoteImageController::class, 'store'])->name('notes.images.store');
    Route::delete('/notes/{note}/images/{image}', [NoteImageController::class, 'destroy'])->name('notes.images.destroy');
    Route::get('/offline', fn () => view('offline'))->name('offline');
});
