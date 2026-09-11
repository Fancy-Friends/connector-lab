<?php

use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocsController;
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

Route::get('docs', [DocsController::class, 'index'])->name('docs');
Route::get('docs/connectors/{service}', [DocsController::class, 'connector'])->name('docs.connector');
Route::get('docs/rigging/{name}', [DocsController::class, 'rigging'])->name('docs.rigging');

require __DIR__.'/auth.php';
