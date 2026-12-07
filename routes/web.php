<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CannedReplyController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WorkloadController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:6,1');
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

// The customer's side. The reference is the credential.
Route::get('/t/{ticket:reference}', [PortalController::class, 'show'])->name('portal.show');
Route::post('/t/{ticket:reference}', [PortalController::class, 'reply'])->name('portal.reply');

Route::middleware('auth')->group(function () {
    Route::get('/', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::patch('/tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
    Route::post('/tickets/{ticket}/replies', [TicketController::class, 'reply'])->name('tickets.reply');
    Route::post('/tickets/{ticket}/pause', [TicketController::class, 'pause'])->name('tickets.pause');
    Route::post('/tickets/{ticket}/resume', [TicketController::class, 'resume'])->name('tickets.resume');
    Route::post('/tickets/{ticket}/resolve', [TicketController::class, 'resolve'])->name('tickets.resolve');
    Route::post('/tickets/{ticket}/reopen', [TicketController::class, 'reopen'])->name('tickets.reopen');

    Route::get('/workload', WorkloadController::class)->name('workload');

    Route::get('/canned-replies', [CannedReplyController::class, 'index'])->name('canned.index');
    Route::post('/canned-replies', [CannedReplyController::class, 'store'])->name('canned.store');
    Route::patch('/canned-replies/{cannedReply}', [CannedReplyController::class, 'update'])->name('canned.update');
    Route::delete('/canned-replies/{cannedReply}', [CannedReplyController::class, 'destroy'])->name('canned.destroy');
});
