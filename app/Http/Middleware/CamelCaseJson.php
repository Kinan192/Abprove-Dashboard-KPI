<?php

namespace App\Http\Middleware;

use App\Support\ApiJson;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Response keys of the role APIs (/unit, /division, /hc, /admin) are camelCase, whatever the service built.
 * Runs outside AppendWorkspaceUpdate, so the appended workspace delta follows the same convention. Validation
 * errors keep their request field names; stored snapshots keep their recorded keys (see ApiJson::SNAPSHOTS).
 */
class CamelCaseJson
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! $response instanceof JsonResponse || ! preg_match('#^(unit|division|hc|admin)/#', $request->path())) {
            return $response;
        }
        // `original` is the data the response was last built from (setData keeps it), so nothing is decoded again.
        $response->setData(ApiJson::camel($response->original, [...ApiJson::SNAPSHOTS, 'errors']));

        return $response;
    }
}
