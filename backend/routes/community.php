<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('/community', [CommunityController::class, 'index']);
Route::post('/teams', [TeamController::class, 'store']);
Route::post('/teams/{id}', [TeamController::class, 'update'])->whereNumber('id');
Route::delete('/teams/{id}/members/{userId}', [TeamController::class, 'removeMember'])->whereNumber(['id', 'userId']);
Route::post('/teams/{id}/invitations', [InvitationController::class, 'store'])
    ->whereNumber('id')->middleware('throttle:20,1');
Route::post('/invitations/{id}/accept', [InvitationController::class, 'accept'])->whereNumber('id');
Route::post('/invitations/{id}/decline', [InvitationController::class, 'decline'])->whereNumber('id');

Route::prefix('follows/{type}/{id}')->where([
    'type' => 'teams|competitions',
    'id' => '-?[1-9][0-9]{0,17}',
])->group(function () {
    Route::post('/', [CommunityController::class, 'follow']);
    Route::delete('/', [CommunityController::class, 'unfollow']);
});

if (! app()->isProduction()) {
    Route::get('/admin', [AdminController::class, 'index']);
    Route::patch('/admin/users/{id}', [AdminController::class, 'user'])->whereNumber('id');
    Route::patch('/admin/teams/{id}', [AdminController::class, 'team'])->whereNumber('id');
}
