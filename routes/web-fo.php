<?php

declare(strict_types=1);

use App\Http\Controllers\Controller;
use App\Http\Controllers\Fo\AjaxController;
use App\Http\Controllers\Fo\PageController;
use Illuminate\Support\Facades\Route;

Route::name('fo.')
    ->group(function (): void {
        // * AJAX.
        Route::get('/game/{slug}/pictures', [AjaxController::class, 'getNextPicturesGame'])
            ->where('slug', '^[a-zA-Z0-9-]*$')
            ->name('games.pictures');
        Route::get('/game/{slug}/related', [AjaxController::class, 'getNextRelatedGames'])
            ->where('slug', '^[a-zA-Z0-9-]*$')
            ->name('games.related');
        Route::get('/games/filtered', [AjaxController::class, 'getGamesFiltered'])
            ->name('games.filtered');
        Route::post('/music/options', [AjaxController::class, 'saveMusicOptions'])
            ->name('music.options');
        Route::post('/ratings/{picture_id}/{picture_place}', [AjaxController::class, 'setRantingPicture'])
            ->where('PICTUREID', '^[0-9]*$')
            ->where('PICTUREPLACE', '^[0-9]*$')
            ->name('ratings.update');

        // * PAGES.
        Route::get('/', [PageController::class, 'home'])
            ->name('games.index');
        Route::get('/game/{slug}', [PageController::class, 'game'])
            ->where('slug', '^[a-zA-Z0-9-]*$')
            ->name('games.show');
        Route::get('/ranking', [PageController::class, 'ranking'])
            ->name('ranks.index');

        // * ACTIONS.
        Route::post('/lang/set', [Controller::class, 'setLang'])
            ->name('lang.set');
    });
