<?php

use App\Http\Controllers\HabitController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/api/habits', [HabitController::class, 'store'])->name('habits.store')->block();
Route::get('/api/habits', [HabitController::class, 'index'])->name('habits.index');
Route::match(['POST', 'PUT', 'DELETE'], '/api/habits/{habitId}/completion', [HabitController::class, 'complete'])->whereNumber('habitId')->name('habits.complete');
