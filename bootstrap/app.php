<?php

use App\Exceptions\BusinessRule;
use App\Http\Middleware\ActiveContext;
use App\Http\Middleware\AppendWorkspaceUpdate;
use App\Http\Middleware\BetterAuthCookies;
use App\Http\Middleware\CamelCaseJson;
use App\Http\Middleware\CompressFrontendResponse;
use App\Http\Middleware\RenderFrontend;
use App\Http\Middleware\RequireDomainV2;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy (Docker/Dokploy: Traefik) the web server passes TRUSTED_PROXIES (docker/nginx.conf).
        // Unset on cPanel, where PHP faces clients directly and forwarded headers must not be trusted.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ?: null);
        $middleware->encryptCookies(except: ['kpi_session', '__Secure-kpi_session', 'kpi_dont_remember', '__Secure-kpi_dont_remember']);
        // Worksheet names of the KPI pattern import must stay exact (e.g. "MPP " with a trailing space).
        $middleware->trimStrings(except: ['sheets.*', 'edits.*.sheet']);
        $middleware->web(append: [
            SecurityHeaders::class,
            BetterAuthCookies::class,
            CompressFrontendResponse::class,
            CamelCaseJson::class,
            AppendWorkspaceUpdate::class,
        ]);
        $middleware->alias(['context' => ActiveContext::class, 'frontend' => RenderFrontend::class, 'schema.v2' => RequireDomainV2::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $r) => $r->expectsJson());
        // Business rule refusals (duplicate, stale version, closed period…) are answered to the user with a 4xx
        // message; they are expected outcomes, not server errors, so they are not written to the error log.
        $exceptions->dontReport([BusinessRule::class]);
        // A sign-in page left open past the session lifetime has a stale CSRF token: send the user back to the
        // form with a clear message instead of the bare "419 Page Expired" screen.
        $exceptions->render(function (HttpException $e, Request $r) {
            if ($e->getStatusCode() === 419 && ! $r->expectsJson() && $r->is('login', 'forgot-password', 'reset-password')) {
                $back = $r->is('login') ? '/login' : (url()->previous() ?: '/login');

                return redirect($back)->withInput($r->except('password', 'password_confirmation', '_token'))
                    ->withErrors(['identifier' => 'Halaman sudah terlalu lama terbuka. Silakan coba lagi.']);
            }
        });
        $exceptions->render(function (BusinessRule $e, Request $r) {
            if (! $r->expectsJson()) {
                return response()->view('errors.business', ['message' => $e->getMessage(), 'status' => $e->httpStatus], $e->httpStatus);
            }

            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus);
        });
    })->create();
