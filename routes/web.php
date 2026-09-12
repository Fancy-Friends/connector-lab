<?php

use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\FlowController;
use App\Http\Controllers\LaneController;
use App\Http\Controllers\OverseerController;
use App\Http\Controllers\ParityController;
use App\Http\Controllers\RunController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The lab — open, no login wall
|--------------------------------------------------------------------------
|
| The owner, 2026-09-11: "we don't need to worry about auth for this". The lab
| is private and served only on this machine through Genie, so its pages open
| straight away. The starter kit's auth routes are still registered
| (routes/auth.php) but nothing in the lab links to them.
|
*/

Route::redirect('/', '/dashboard')->name('home');

Route::get('dashboard', DashboardController::class)->name('dashboard');
Route::get('catalogue', CatalogueController::class)->name('catalogue');

/*
| The automations. Flows live in the engine's own workflow table, and a run is
| QUEUED through `FancyFlow::dispatch()` rather than executed in the request —
| the whole point of the engine's persistence being on.
*/
Route::get('flows', [FlowController::class, 'index'])->name('flows.index');
Route::post('flows', [FlowController::class, 'store'])->name('flows.store');
Route::get('flows/{workflow}', [FlowController::class, 'show'])->name('flows.show');
Route::put('flows/{workflow}', [FlowController::class, 'update'])->name('flows.update');
Route::post('flows/{workflow}/runs', [RunController::class, 'store'])->name('flows.runs.store');
Route::post('flows/{workflow}/parity', [ParityController::class, 'store'])->name('flows.parity.store');

Route::get('runs', [RunController::class, 'index'])->name('runs.index');
Route::get('runs/{run}', [RunController::class, 'show'])->name('runs.show');

Route::get('lanes', [LaneController::class, 'index'])->name('lanes.index');

/*
| The Overseer designs test workflows and stops. ACCEPTING is what creates a
| flow, and it is a route a person hits — never something the agent can reach.
*/
Route::get('overseer', [OverseerController::class, 'index'])->name('overseer.index');
Route::post('overseer/plan', [OverseerController::class, 'plan'])->name('overseer.plan');
Route::post('overseer/brief', [OverseerController::class, 'brief'])->name('overseer.brief');
Route::post('overseer/proposals/{proposal}/accept', [OverseerController::class, 'accept'])->name('overseer.accept');
Route::post('overseer/proposals/{proposal}/reject', [OverseerController::class, 'reject'])->name('overseer.reject');

Route::get('docs', [DocsController::class, 'index'])->name('docs');
Route::get('docs/connectors/{service}', [DocsController::class, 'connector'])->name('docs.connector');
Route::get('docs/rigging/{name}', [DocsController::class, 'rigging'])->name('docs.rigging');

require __DIR__.'/auth.php';
