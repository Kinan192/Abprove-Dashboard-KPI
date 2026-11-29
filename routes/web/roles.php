<?php

use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AssessmentDraftController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExtensionController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\FrontendDataController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportingController;
use App\Http\Controllers\SuperHc\ActivityController;
use App\Http\Controllers\SuperHc\KpiWorkspaceController;
use App\Http\Controllers\SuperHc\OrganizationController;
use App\Http\Controllers\WorkspaceController;
use App\Services\Organization\OrganizationService;
use Illuminate\Support\Facades\Route;

// Pages and data shared by the assessment roles. Admin is deliberately not part of this loop.
// URL convention (see docs/architecture/ROUTES.md):
//   GET  /{role}/data/*            JSON reads only, never HTML
//   GET  /{role}/<page>            HTML pages only (FrontendController)
//   POST|PUT|PATCH|DELETE /{role}/<resource>[/{id}][/<action>]   mutations; previews are POST <action>-preview
// People, KPI and filter lists come from /data/workspace sections, not separate endpoints.
foreach (['unit' => 'kepala_unit', 'division' => 'kepala_divisi', 'hc' => 'super_hc'] as $prefix => $role) {
    Route::prefix($prefix.'/data')->middleware(['context:'.$role, 'schema.v2'])->group(function () use ($role) {
        Route::get('/workspace', [WorkspaceController::class, 'show']);
        Route::get('/insights', [FrontendDataController::class, 'insights']);
        Route::get('/report-export', [ReportingController::class, 'export']);
        Route::get('/dashboard', DashboardController::class);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/assessments/{assessment}/timeline', [AssessmentController::class, 'timeline'])->whereNumber('assessment');
        Route::get('/assessment-history', [AssessmentController::class, 'history']);
        if ($role === 'super_hc') {
            Route::get('/activities', [ActivityController::class, 'index']);
            Route::get('/activities/{activity}', [ActivityController::class, 'show'])->whereNumber('activity');
            Route::get('/extensions', [ExtensionController::class, 'overview']);
            Route::get('/kpi-workspace', [KpiWorkspaceController::class, 'show']);
            Route::get('/organization/{resource}/{id}', [OrganizationController::class, 'show'])
                ->whereIn('resource', OrganizationService::RESOURCES)->whereNumber('id');
        }
    });
    Route::prefix($prefix)->middleware(['context:'.$role, 'frontend', 'schema.v2'])->group(function () use ($role) {
        Route::get('/dashboard', [FrontendController::class, 'show']);
        Route::get('/help', [FrontendController::class, 'show']);
        Route::get('/notifications', [FrontendController::class, 'show']);
        Route::post('/notifications/read', [NotificationController::class, 'read']);
        Route::get('/profile', [FrontendController::class, 'show']);
        Route::get('/profile/photo', [ProfileController::class, 'photo'])->withoutMiddleware('frontend');
        Route::post('/profile', [ProfileController::class, 'update']);
        if ($role !== 'super_hc') {
            Route::post('/extensions', [ExtensionController::class, 'store']);
            Route::post('/extensions/{extension}/cancel', [ExtensionController::class, 'cancel'])->whereNumber('extension');
        }
        if ($role === 'super_hc') {
            Route::get('/recap', [FrontendController::class, 'show']);
        }
        if ($role === 'kepala_unit') {
            Route::get('/members', [FrontendController::class, 'show']);
            Route::get('/score', [FrontendController::class, 'show']);
            Route::get('/submissions', [FrontendController::class, 'show']);
            Route::get('/history', [FrontendController::class, 'show']);
            Route::get('/kpis', [FrontendController::class, 'show']);
            Route::post('/assessments/{assessment}/withdraw', [AssessmentController::class, 'withdraw'])->whereNumber('assessment');
        }
        if ($role === 'kepala_divisi') {
            Route::get('/team', [FrontendController::class, 'show']);
            Route::get('/approvals', [FrontendController::class, 'show']);
            Route::get('/kpis', [FrontendController::class, 'show']);
            Route::get('/heads', [FrontendController::class, 'show']);
            Route::post('/assessments/{assessment}/approve', [AssessmentController::class, 'approve'])->whereNumber('assessment');
            Route::post('/assessments/{assessment}/adjust', [AssessmentController::class, 'adjust'])->whereNumber('assessment');
            Route::post('/assessments/{assessment}/return', [AssessmentController::class, 'returnAssessment'])->whereNumber('assessment');
            Route::post('/assessments/bulk-approve', [AssessmentController::class, 'bulk']);
        }
        if ($role !== 'super_hc') {
            Route::post('/assessments', [AssessmentController::class, 'store']);
            Route::post('/assessments/{assessment}/resubmit', [AssessmentController::class, 'resubmit'])->whereNumber('assessment');
            Route::put('/assessment-drafts', [AssessmentDraftController::class, 'save']);
            Route::delete('/assessment-drafts', [AssessmentDraftController::class, 'destroy']);
        }
    });
}
