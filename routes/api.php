<?php

use App\Http\Controllers\Api\V1\TournamentApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => b40_setting('brand_name', config('b40.brand.name', 'B40')),
        'version' => '1.0.0',
    ]));

    Route::post('/tournaments', [TournamentApiController::class, 'store']);

    Route::prefix('/tournaments/{tournament}')->group(function (): void {
        Route::get('/', [TournamentApiController::class, 'show']);
        Route::patch('/', [TournamentApiController::class, 'update']);
        Route::post('/teams', [TournamentApiController::class, 'addTeam']);
        Route::post('/teams/import', [TournamentApiController::class, 'importTeams']);
        Route::post('/brackets/preview', [TournamentApiController::class, 'previewBrackets']);
        Route::post('/brackets/confirm', [TournamentApiController::class, 'confirmBrackets']);
        Route::post('/brackets/reorganize', [TournamentApiController::class, 'reorganizePending']);
        Route::post('/start', [TournamentApiController::class, 'start']);
        Route::get('/matches', [TournamentApiController::class, 'matches']);
        Route::post('/matches/{match}/start', [TournamentApiController::class, 'startMatch']);
        Route::post('/matches/{match}/score', [TournamentApiController::class, 'scoreMatch'])->middleware('throttle:scoring');
        Route::post('/matches/{match}/correct', [TournamentApiController::class, 'correctMatch']);
        Route::post('/matches/{match}/confirm', [TournamentApiController::class, 'confirmMatch']);
        Route::get('/standings', [TournamentApiController::class, 'standings']);
        Route::post('/tables/assign', [TournamentApiController::class, 'assignTable']);
        Route::get('/updates', [TournamentApiController::class, 'updates'])->name('api.v1.updates');
        Route::post('/finish', [TournamentApiController::class, 'finish']);
        Route::get('/export', [TournamentApiController::class, 'export']);
    });
});
