<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route(config('chatify.routes.prefix'));
    }

    return redirect()->route('login');
});

Route::get('/dashboard', function () {
    return redirect()->route(config('chatify.routes.prefix'));
})->middleware(['auth'])->name('dashboard');

Route::get('/chat', function () {
    return redirect()->route(config('chatify.routes.prefix'));
})->middleware(['auth'])->name('chat.home');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
