<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\IdentityAccess\BetterAuth;
use App\Services\IdentityAccess\ScopeResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActiveContext
{
    public const REPLACED = 'Akun Anda baru saja masuk di perangkat lain, sehingga sesi di perangkat ini diakhiri. Masuk kembali bila itu Anda.';

    public function __construct(private ScopeResolver $scopes) {}

    public function handle(Request $request, Closure $next, ?string $role = null)
    {
        if (! $request->user()) {
            // The account signed in on another device, which ended this session (one session per account).
            if ($request->attributes->get('auth_replaced')) {
                if (! $request->expectsJson()) {
                    return redirect('/login')->with('session_expired', self::REPLACED);
                }

                return response()->json(['message' => self::REPLACED, 'code' => 'SESSION_REPLACED'], 401);
            }
            if (! $request->expectsJson()) {
                return redirect('/login');
            }

            return response()->json(['message' => 'Silakan login.', 'code' => 'UNAUTHENTICATED'], 401);
        }
        // The Better Auth guard has just loaded the user and resolved its scope in this request; reuse both.
        $resolved = $request->attributes->get('better_auth_context');
        $user = $resolved ? $request->user() : User::find($request->user()->id);
        $last = $request->session()->get('last_activity_at');
        if (! $user?->is_active || ($last && now()->timestamp - $last >= 1800)) {
            app(BetterAuth::class)->expire($request);
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if (! $request->expectsJson()) {
                return redirect('/login')->with('session_expired', 'Sesi berakhir. Silakan masuk kembali.');
            }

            return response()->json(['message' => 'Sesi berakhir atau akun dinonaktifkan.', 'code' => 'SESSION_EXPIRED'], 401);
        }
        Auth::setUser($user);
        $ctx = $resolved && $resolved->userId === (int) $user->id ? $resolved : $this->scopes->resolve($user);
        if ($role && $ctx->role !== $role) {
            abort(403, 'Role tidak berwenang.');
        }
        $request->attributes->set('access_context', $ctx);
        $request->session()->put('last_activity_at', now()->timestamp);

        return $next($request);
    }
}
