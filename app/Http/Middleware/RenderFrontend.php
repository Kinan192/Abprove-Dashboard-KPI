<?php

namespace App\Http\Middleware;

use App\Http\Controllers\FrontendController;
use Closure;
use Illuminate\Http\Request;

/**
 * Renders the Blade page for browser GETs on the page group. JSON reads live under /{role}/data/* (outside this
 * middleware), so a page URL never answers with JSON; `Vary: Accept` keeps caches from mixing the two anyway.
 */
class RenderFrontend
{
    public function handle(Request $r, Closure $next)
    {
        $response = $r->isMethod('GET') && ! $r->expectsJson() ? app(FrontendController::class)->show($r) : $next($r);
        $response->headers->set('Vary', 'Accept', false);

        return $response;
    }
}
