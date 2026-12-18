<?php

use App\Http\Controllers\Api\WordpressConnectorController;
use Illuminate\Support\Facades\Route;

/*
 * The ACME Change Connector plugin on each website calls these, with that
 * website's key as a bearer token. No session and no cookies, so no CSRF.
 */
Route::get('/changes', [WordpressConnectorController::class, 'changes'])->name('connector.changes');
Route::post('/results', [WordpressConnectorController::class, 'results'])->name('connector.results');
Route::post('/pages', [WordpressConnectorController::class, 'pages'])->name('connector.pages');
Route::get('/plugin', [WordpressConnectorController::class, 'plugin'])->name('connector.plugin');
Route::get('/plugin.zip', [WordpressConnectorController::class, 'pluginZip'])->name('connector.plugin-zip');
