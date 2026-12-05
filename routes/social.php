<?php

use App\Http\Controllers\Auth\PreferenceController;
use App\Http\Controllers\Notes\NoteBroadcastController;
use App\Http\Controllers\Social\LabelController;
use App\Http\Controllers\Social\ShareController;
use App\Http\Controllers\Social\SharedNoteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes của TV1: cài đặt, nhãn, chia sẻ, realtime
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {

    // User preferences
    Route::get('/preferences', [PreferenceController::class, 'edit'])->name('preferences.edit');
    Route::put('/preferences', [PreferenceController::class, 'update'])->name('preferences.update');

    // Nhãn
    Route::get('/labels', [LabelController::class, 'index'])->name('labels.index');
    Route::post('/labels', [LabelController::class, 'store'])->name('labels.store');
    Route::put('/labels/{label}', [LabelController::class, 'update'])->name('labels.update');
    Route::delete('/labels/{label}', [LabelController::class, 'destroy'])->name('labels.destroy');
    Route::put('/notes/{note}/labels', [LabelController::class, 'sync'])->name('notes.labels.sync');

    // Chia sẻ
    Route::get('/shared', [SharedNoteController::class, 'index'])->name('shared.index');
    Route::get('/notes/{note}/shares', [ShareController::class, 'index'])->name('notes.shares.index');
    Route::post('/notes/{note}/shares', [ShareController::class, 'store'])
        ->middleware('throttle:30,1')->name('notes.shares.store');
    Route::put('/notes/{note}/shares/{share}', [ShareController::class, 'update'])->name('notes.shares.update');
    Route::delete('/notes/{note}/shares/{share}', [ShareController::class, 'destroy'])->name('notes.shares.destroy');

    // Realtime: phát thay đổi tới những người khác đang mở cùng note
    Route::post('/notes/{note}/broadcast', [NoteBroadcastController::class, 'store'])
        ->middleware('throttle:240,1')->name('notes.broadcast');
});
