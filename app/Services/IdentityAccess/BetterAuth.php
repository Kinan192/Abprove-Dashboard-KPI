<?php

namespace App\Services\IdentityAccess;

use App\Exceptions\BusinessRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Cookie;

class BetterAuth
{
    private const REPLACED = 'kpi:session-replaced:';

    private array $cookies = [];

    public function call(Request $r, string $path, ?array $body = null): Response
    {
        try {
            $headers = ['Origin' => config('better_auth.origin'), 'Cookie' => $this->cookieHeader($r), 'User-Agent' => $r->userAgent() ?? '', 'X-Kpi-Client-Ip' => $r->ip(), 'X-Kpi-Internal' => config('better_auth.internal_key')];
            $client = Http::baseUrl(config('better_auth.url').'/api/auth')->acceptJson()->withHeaders($headers)
                // On shared hosting the Node.js app may be asleep; its first request includes the start-up time.
                ->connectTimeout(5)->timeout(20);
            $response = $body === null ? $client->get($path) : $client->post($path, $body);
            foreach ($response->toPsrResponse()->getHeader('Set-Cookie') as $cookie) {
                $parsed = Cookie::fromString($cookie);
                $this->cookies[$parsed->getName()] = $parsed;
            }
            if ($response->serverError()) {
                throw new BusinessRule('AUTH_UNAVAILABLE', 'Layanan autentikasi belum siap. Coba kembali.', 503);
            }
            if ($response->status() === 429) {
                throw new BusinessRule('AUTH_RATE_LIMITED', 'Terlalu banyak percobaan. Tunggu sebelum mencoba kembali.', 429);
            }

            return $response;
        } catch (ConnectionException $e) {
            report($e);

            throw new BusinessRule('AUTH_UNAVAILABLE', 'Layanan masuk belum dapat dihubungi. Coba lagi beberapa saat lagi.', 503);
        }
    }

    public function user(Request $r): ?User
    {
        if (! $r->cookies->has(config('better_auth.cookie'))) {
            return null;
        }
        $response = $this->call($r, '/get-session');
        $data = $response->json();
        if (! $response->successful() || ! isset($data['user']['id'], $data['session']['id'])) {
            // A session ended by a newer sign-in of the same account (one session per account) is reported as such.
            if (Cache::pull(self::REPLACED.hash('sha256', $this->token($r)))) {
                $r->attributes->set('auth_replaced', true);
            }
            $this->expire($r);

            return null;
        }
        $r->attributes->set('better_auth_session', $data['session']);
        $session = DB::table('auth_sessions')->where('id', $data['session']['id'])->where('userId', $data['user']['id'])->first();
        $idle = $session ? now()->diffInSeconds(CarbonImmutable::parse($session->last_activity_at, 'UTC'), true) : null;
        if ($idle === null || $idle >= 1800) {
            $this->expire($r);

            return null;
        }
        $user = User::find($data['user']['id']);
        if (! $user?->is_active) {
            $this->expire($r);

            return null;
        }
        try {
            $ctx = app(ScopeResolver::class)->resolve($user);
        } catch (BusinessRule $e) {
            $this->expire($r);

            return null;
        }
        if (($data['session']['context_key'] ?? null) !== $ctx->role.':'.$ctx->assignmentId) {
            $this->expire($r);

            return null;
        }
        $r->attributes->set('better_auth_session', $data['session']);
        // ActiveContext reuses this instead of resolving the same user and scope a second time.
        $r->attributes->set('better_auth_context', $ctx);

        // Activity is stored at most once a minute: a skipped write only makes the stored time older, so the
        // 30-minute idle timeout can end up to a minute early, never later.
        if ($idle >= 60) {
            DB::table('auth_sessions')->where('id', $session->id)->update(['last_activity_at' => now()]);
        }

        return $user;
    }

    /**
     * Ends sessions of an account: every session, or all but `$keepToken` (the session just created at sign-in,
     * so an account is signed in on one device at a time). Replaced sessions are remembered for a day so the
     * other device is told why it was signed out.
     */
    public function revokeSessions(int $userId, ?string $keepToken = null): void
    {
        $sessions = DB::table('auth_sessions')->where('userId', $userId)->when($keepToken, fn ($q) => $q->where('token', '!=', $keepToken));
        if ($keepToken) {
            foreach ((clone $sessions)->pluck('token') as $token) {
                Cache::put(self::REPLACED.hash('sha256', $token), true, now()->addDay());
            }
        }
        $sessions->delete();
    }

    /** Session token of the request cookie (the part before the signature). */
    private function token(Request $r): string
    {
        $value = (string) $r->cookies->get(config('better_auth.cookie'), '');

        return explode('.', rawurldecode($value))[0];
    }

    public function expire(Request $r): void
    {
        $id = $r->attributes->get('better_auth_session')['id'] ?? null;
        if ($id) {
            DB::table('auth_sessions')->where('id', $id)->delete();
        }
        $name = config('better_auth.cookie');
        $this->cookies[$name] = Cookie::create($name)->withValue('')->withExpires(1)->withPath('/')->withHttpOnly(true)->withSecure(str_starts_with($name, '__Secure-'))->withSameSite('lax');
    }

    public function appendCookies($response): void
    {
        foreach ($this->cookies as $cookie) {
            $response->headers->setCookie($cookie);
        }
    }

    private function cookieHeader(Request $r): string
    {
        $value = $r->cookies->get(config('better_auth.cookie'));

        $remember = str_starts_with(config('better_auth.cookie'), '__Secure-') ? '__Secure-kpi_dont_remember' : 'kpi_dont_remember';

        return $value ? config('better_auth.cookie').'='.rawurlencode($value).($r->cookies->has($remember) ? '; '.$remember.'='.rawurlencode($r->cookies->get($remember)) : '') : '';
    }
}
