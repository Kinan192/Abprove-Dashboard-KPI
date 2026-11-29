<?php

namespace App\Http\Controllers;

use App\Services\IdentityAccess\ScopeResolver;
use App\Support\FrontendPages;
use App\ViewModels\AbproveDesign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FrontendController extends Controller
{
    public function landing(Request $r, ScopeResolver $scopes)
    {
        if ($r->expectsJson()) {
            return response()->json(['application' => 'KPI Kinerja', 'phase' => 'frontend', 'login' => '/login']);
        }

        return redirect(Auth::check() ? $scopes->resolve($r->user())->home() : '/login');
    }

    public function show(Request $r)
    {
        $ctx = $r->attributes->get('access_context');
        $page = FrontendPages::page($r->path());
        $view = match ($page) {
            'dashboard' => 'dashboard','score' => 'nilai','heads' => 'nilai-kepala','approvals' => 'persetujuan','submissions' => 'pengajuan',
            'history' => 'riwayat','kpis','templates' => 'kpi','members','team' => 'tim','recap' => 'rekap',
            'settings' => 'pengaturan','organization' => 'struktur','employees' => 'karyawan','positions' => 'jabatan',
            'audit' => 'aktivitas','help' => 'panduan','notifications' => 'notifikasi','profile' => 'profil',
            'accounts' => 'akun','logs' => 'log','reminders' => 'pengingat','extensions' => 'perpanjangan',
            default => abort(404),
        };
        $role = AbproveDesign::ROLE_KEYS[$ctx->role];
        $vm = new AbproveDesign($role, $view, false, $r);

        return response()->view($vm->view(), compact('vm'))
            ->header('Content-Type', 'text/html; charset=utf-8');
    }
}
