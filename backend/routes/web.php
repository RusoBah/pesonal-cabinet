<?php

use App\Http\Controllers\HabitController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\ProfileController;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/api/habits', [HabitController::class, 'store'])->name('habits.store')->block();
Route::get('/api/habits', [HabitController::class, 'index'])->name('habits.index');
Route::match(['POST', 'PUT', 'DELETE'], '/api/habits/{habitId}/completion', [HabitController::class, 'complete'])->whereNumber('habitId')->name('habits.complete');

Route::get('/api/profile', [ProfileController::class, 'show'])
    ->name('profile.show');

Route::put('/api/profile', [ProfileController::class, 'update'])
    ->name('profile.update')
    ->block();

Route::get('/api/news', [NewsController::class, 'index'])->name('news.index');
Route::get('/api/news/feed', [NewsController::class, 'feed'])->name('news.feed');

Route::put('/api/news/reactions/{articleId}', [NewsController::class, 'react'])
    ->where('articleId', '[a-f0-9]{64}')
    ->name('news.reactions.update')
    ->block();
Route::delete('/api/news/reactions', [NewsController::class, 'resetReactions'])
    ->name('news.reactions.reset')
    ->block();