<?php

namespace App\Providers;

use App\Services\IdentityAccess\BetterAuth;
use App\Services\Notification\AssessmentNotices;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(BetterAuth::class);
        // Collects the staff assessment emails of one request and sends them after the response.
        $this->app->scoped(AssessmentNotices::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::viaRequest('better-auth', fn (Request $r) => app(BetterAuth::class)->user($r));
        // Reset links: a few per address and per IP, so the form cannot be used to flood a mailbox.
        RateLimiter::for('password-reset', fn (Request $r) => [
            Limit::perMinutes(15, 3)->by('reset|'.hash('sha256', mb_strtolower((string) ($r->input('identifier') ?? $r->input('email'))).'|'.$r->ip()))
                ->response($this->tooMany('Terlalu banyak permintaan atur ulang kata sandi.')),
            Limit::perMinute(10)->by('reset|'.$r->ip())->response($this->tooMany('Terlalu banyak permintaan atur ulang kata sandi.')),
        ]);
        // Per account: stops password guessing. Per IP: generous, because a hospital network usually shares one
        // public IP, and many heads sign in at the start of a shift.
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(hash('sha256', mb_strtolower((string) $r->input('identifier')).'|'.$r->ip()))
                ->response($this->tooMany('Terlalu banyak percobaan masuk untuk akun ini.')),
            Limit::perMinute(60)->by($r->ip())->response($this->tooMany('Terlalu banyak percobaan masuk dari jaringan ini.')),
        ]);
    }

    /** A refused attempt goes back to the form with the waiting time, instead of a bare "429" page. */
    private function tooMany(string $message): \Closure
    {
        return function (Request $r, array $headers) use ($message) {
            $text = $message.' Coba lagi dalam '.max(1, (int) ($headers['Retry-After'] ?? 60)).' detik.';
            if ($r->expectsJson()) {
                return response()->json(['message' => $text, 'code' => 'TOO_MANY_ATTEMPTS'], 429, $headers);
            }
            $field = $r->is('reset-password') ? 'password' : 'identifier';

            return back()->withInput($r->except('password', 'password_confirmation', '_token'))->withErrors([$field => $text]);
        };
    }
}
