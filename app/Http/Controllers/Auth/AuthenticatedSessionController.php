<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\BusinessRule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\LoginEvent;
use App\Models\User;
use App\Services\Audit\AuditWriter;
use App\Services\IdentityAccess\BetterAuth;
use App\Services\IdentityAccess\ScopeResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $r)
    {
        if (! $r->expectsJson()) {
            if ($r->user()) {
                return redirect(app(ScopeResolver::class)->resolve($r->user())->home());
            }

            return view('auth.login');
        }

        return response()->json(['csrf_token' => $r->session()->token(), 'login_url' => '/login']);
    }

    public function forgot()
    {
        return view('auth.login', ['review' => false, 'forgot' => true]);
    }

    public function store(LoginRequest $r, ScopeResolver $scopes, AuditWriter $audit, BetterAuth $auth)
    {
        $id = trim($r->validated('identifier'));
        $matches = User::where('email', $id)->orWhere('login_nip', $id)->limit(2)->get();
        $user = $matches->count() === 1 ? $matches->first() : null;
        try {
            $result = $auth->call($r, '/sign-in/email', ['email' => $user?->email ?? 'unknown@invalid.test', 'password' => $r->validated('password'), 'rememberMe' => $r->boolean('remember')]);
        } catch (BusinessRule $e) {
            // Service not reachable or rate limited: shown on the sign-in form instead of an error page.
            LoginEvent::record($r, 'failed', $id, $user?->id);
            throw ValidationException::withMessages(['identifier' => $e->getMessage()]);
        }
        if (! $result->successful() || ! $user || ! $user->is_active || (string) $result->json('user.id') !== (string) $user->id) {
            LoginEvent::record($r, 'failed', $id, $user?->id);
            throw ValidationException::withMessages(['identifier' => $this->failure($result, $user)]);
        }
        // One session per account: signing in here ends the sessions on other devices.
        $auth->revokeSessions($user->id, (string) $result->json('token'));
        $ctx = DB::transaction(function () use ($r, $id, $user, $scopes, $audit) {
            $fresh = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $ctx = $scopes->resolve($fresh, true);
            $fresh->last_login_at = now();
            $fresh->save();
            $audit->record($ctx, 'user', $fresh->id, 'login', null, ['id' => $fresh->id]);
            LoginEvent::record($r, 'login', $id, $fresh->id);

            return $ctx;
        });
        Auth::setUser($user);
        $r->session()->regenerate();
        $r->session()->put('last_activity_at', now()->timestamp);
        if (! $r->expectsJson()) {
            return redirect($ctx->home());
        }

        return response()->json(['data' => ['user' => $user->fresh(), 'role' => $ctx->role, 'home' => $ctx->home(), 'csrf_token' => $r->session()->token()]]);
    }

    /**
     * Message of a refused sign-in. Wrong credentials keep one generic message (no account enumeration); an
     * account that passed the password check but has no area yet, and an unexpected answer of the sign-in
     * service (logged for the administrator), get their own message instead of "wrong password".
     */
    private function failure($result, ?User $user): string
    {
        if ($user && $result->status() === 403 && $result->json('code') === 'ACCOUNT_NOT_ASSIGNED') {
            return 'Kata sandi benar, tetapi akun belum aktif atau belum ditugaskan sebagai kepala area. Hubungi Super HC atau Admin.';
        }
        if ($result->successful() || in_array($result->status(), [400, 401, 422], true)) {
            return 'Identitas atau kata sandi tidak sesuai.';
        }
        Log::warning('Layanan masuk menjawab tidak terduga.', ['status' => $result->status(), 'body' => mb_substr($result->body(), 0, 300)]);

        return 'Layanan masuk sedang bermasalah. Coba lagi beberapa saat lagi.';
    }

    public function destroy(Request $r)
    {
        $auth = app(BetterAuth::class);
        if ($user = $r->user()) {
            LoginEvent::record($r, 'logout', $user->email ?? $user->login_nip ?? (string) $user->id, $user->id);
        }
        $auth->call($r, '/sign-out', []);
        $auth->expire($r);
        Auth::forgetGuards();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        if (! $r->expectsJson()) {
            return redirect('/login');
        }

        return response()->json(['message' => 'Berhasil logout.']);
    }
}
