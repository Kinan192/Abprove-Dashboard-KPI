<?php

use App\Http\Controllers\ExtensionController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\SuperHc\CycleController;
use App\Http\Controllers\SuperHc\EmployeeImportController;
use App\Http\Controllers\SuperHc\HeadAssignmentController;
use App\Http\Controllers\SuperHc\KpiWorkspaceController;
use App\Http\Controllers\SuperHc\OrganizationController;
use App\Http\Controllers\SuperHc\PlacementController;
use App\Services\Organization\OrganizationService;
use Illuminate\Support\Facades\Route;

// Prefix /hc, middleware context:super_hc + frontend + schema.v2 (see routes/web.php). Super HC reads
// (/hc/data/*) are registered with the shared data routes in routes/web/roles.php.
$resources = OrganizationService::RESOURCES;

Route::get('/organization', [FrontendController::class, 'show']);
Route::get('/organization/{resource}', [FrontendController::class, 'show'])->whereIn('resource', ['employees', 'positions']);
Route::post('/organization/{resource}', [OrganizationController::class, 'store'])->whereIn('resource', $resources);
Route::patch('/organization/{resource}/{id}', [OrganizationController::class, 'update'])->whereIn('resource', $resources)->whereNumber('id');
Route::delete('/organization/{resource}/{id}', [OrganizationController::class, 'destroy'])->whereIn('resource', $resources)->whereNumber('id');
Route::post('/employees/transfer-preview', [PlacementController::class, 'preview']);
Route::post('/employees/transfer', [PlacementController::class, 'transfer']);
Route::post('/employees/import-preview', [EmployeeImportController::class, 'preview']);
Route::post('/employees/import', [EmployeeImportController::class, 'store']);
Route::post('/heads/reassign-preview', [HeadAssignmentController::class, 'preview']);
Route::post('/heads/reassign', [HeadAssignmentController::class, 'reassign']);
Route::get('/audit', [FrontendController::class, 'show']);

// KPI & Periode: one HTML page (two tabs) on the integrated workspace document; the period close stays separate
// because it auto-finalises submissions and needs its own confirmation.
Route::get('/kpi-templates', [FrontendController::class, 'show']);
Route::get('/settings', [FrontendController::class, 'show']);
Route::put('/kpi-workspace', [KpiWorkspaceController::class, 'update']);
Route::delete('/kpi-workspace/periods/{month}', [KpiWorkspaceController::class, 'destroyPeriod'])->where('month', '\d{4}-(0[1-9]|1[0-2])');
Route::post('/kpi-workspace/import-preview', [KpiWorkspaceController::class, 'importPreview']);
Route::post('/kpi-workspace/import', [KpiWorkspaceController::class, 'import']);
Route::post('/cycles/{cycle}/close', [CycleController::class, 'close'])->whereNumber('cycle');

// Deadline extensions (perpanjangan tenggat): page, direct grant and decisions on requests.
Route::get('/extensions', [FrontendController::class, 'show']);
Route::post('/extensions/grant', [ExtensionController::class, 'grant']);
Route::post('/extensions/{extension}/approve', [ExtensionController::class, 'approve'])->whereNumber('extension');
Route::post('/extensions/{extension}/reject', [ExtensionController::class, 'reject'])->whereNumber('extension');
