<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DiscordController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\TeamController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\RecordActivity;
use Illuminate\Support\Facades\Route;

Route::get('/api/events', EventController::class)->withoutMiddleware('web');
Route::get('/api/updates', [EventController::class, 'updates'])->withoutMiddleware('web');
Route::prefix('api')->middleware(RecordActivity::class)->group(function () {
    Route::get('/catalog', CatalogController::class);
    Route::get('/teams/{id}/logo', [TeamController::class, 'logo'])->whereNumber('id');
    Route::get('/auth/config', [DiscordController::class, 'configuration']);
    Route::middleware('throttle:authentication')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class])->group(function () {
        Route::get('/user', [AuthController::class, 'user']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::middleware('throttle:writes')->group(function () {
            require __DIR__.'/community.php';
            require __DIR__.'/competitions.php';
        });
    });
});

Route::get('/auth/discord/redirect', [DiscordController::class, 'redirect'])->middleware('throttle:authentication');
Route::get('/auth/discord/callback', [DiscordController::class, 'callback'])
    ->middleware(['throttle:authentication', RecordActivity::class]);
