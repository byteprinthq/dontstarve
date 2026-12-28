<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use DontStarve\ModsController;
use DontStarve\OverviewController;
use DontStarve\PlanController;
use DontStarve\PlayersController;
use DontStarve\SettingsController;
use DontStarve\WorldsController;

// /api/client/servers/{server}/extensions/dontstarve. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [OverviewController::class, 'here']);
Route::get('/overview', [OverviewController::class, 'overview'])->middleware('throttle:60,1,dontstarve-overview');
Route::get('/now', [OverviewController::class, 'now']);
Route::get('/settings', [SettingsController::class, 'index']);
Route::get('/world', [SettingsController::class, 'world']);
Route::get('/players', [PlayersController::class, 'index'])->middleware('throttle:40,1,dontstarve-people');
Route::get('/worlds', [WorldsController::class, 'index'])->middleware('throttle:40,1,dontstarve-list');
Route::get('/worlds/link', [WorldsController::class, 'link'])->middleware('throttle:20,1,dontstarve-link');
Route::get('/mods', [ModsController::class, 'index'])->middleware('throttle:40,1,dontstarve-modlist');
Route::get('/mods/options', [ModsController::class, 'options']);
Route::get('/mods/find', [ModsController::class, 'find'])->middleware('throttle:20,1,dontstarve-find');
Route::get('/plan', [PlanController::class, 'index']);

// The panel counts a limit without a name of its own for all extensions together: used up here, it would shut the pages of others. So each kind has its own.
Route::middleware('throttle:30,1,dontstarve-server')->group(function (): void {
    Route::post('/say', [OverviewController::class, 'say']);
    Route::post('/save', [OverviewController::class, 'save']);
    Route::post('/restart', [OverviewController::class, 'restart']);
    Route::delete('/jobs/{job}', [OverviewController::class, 'cancel'])->whereNumber('job');
    Route::put('/plan/restart', [PlanController::class, 'restart']);
});
Route::middleware('throttle:30,1,dontstarve-settings')->group(function (): void {
    Route::post('/settings', [SettingsController::class, 'save']);
    Route::post('/token', [SettingsController::class, 'token']);
    Route::post('/world', [SettingsController::class, 'put_world']);
    Route::post('/past', [SettingsController::class, 'past']);
});
Route::middleware('throttle:30,1,dontstarve-players')->group(function (): void {
    Route::post('/players', [PlayersController::class, 'act']);
});
Route::middleware('throttle:30,1,dontstarve-worlds')->group(function (): void {
    Route::post('/worlds/copy', [WorldsController::class, 'copy']);
    Route::post('/worlds/back', [WorldsController::class, 'back']);
    Route::post('/worlds/fresh', [WorldsController::class, 'fresh']);
    Route::post('/worlds/rollback', [WorldsController::class, 'rollback']);
    Route::post('/worlds/forget', [WorldsController::class, 'forget']);
    Route::post('/worlds/upload', [WorldsController::class, 'upload']);
    Route::post('/worlds/take', [WorldsController::class, 'take']);
    Route::post('/worlds/gone', [WorldsController::class, 'gone']);
});
Route::middleware('throttle:30,1,dontstarve-mods')->group(function (): void {
    Route::post('/mods', [ModsController::class, 'save']);
});
