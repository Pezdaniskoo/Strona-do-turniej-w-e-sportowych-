<?php

use App\Http\Controllers\CompetitionController;
use App\Http\Controllers\MatchController;
use Illuminate\Support\Facades\Route;

Route::controller(CompetitionController::class)->prefix('competitions')->whereNumber(['id', 'teamId'])->group(function () {
    Route::post('/', 'store');
    Route::post('{id}/registrations', 'register');
    Route::delete('{id}/registrations/{teamId}', 'withdraw');
    Route::post('{id}/extend', 'extend');
    Route::post('{id}/start', 'start');
});

Route::controller(MatchController::class)->prefix('matches/{id}')->whereNumber('id')->group(function () {
    Route::post('report', 'report');
    Route::post('approve', 'approve');
    Route::post('dispute', 'dispute');
    Route::post('resolve', 'resolve');
    Route::get('comments', 'comments');
    Route::post('comments', 'comment');
    Route::get('comments/{commentId}/attachment', 'attachment')->whereNumber('commentId');
});
