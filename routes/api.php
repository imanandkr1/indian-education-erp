<?php

declare(strict_types=1);

use App\Http\Controllers\Api\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| These routes are loaded by bootstrap/app.php withRouting(api: ...).
| All routes here are prefixed with /api automatically.
|
*/

/**
 * Health check endpoint — no authentication required.
 * Used by load-balancers, uptime monitors, and CI pipeline smoke tests.
 *
 * GET /api/health
 */
Route::get('/health', [HealthController::class, 'check'])->name('api.health');
