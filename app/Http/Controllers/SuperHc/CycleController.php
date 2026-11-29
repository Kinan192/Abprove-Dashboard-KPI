<?php

namespace App\Http\Controllers\SuperHc;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestIdRequest;
use App\Services\IdentityAccess\MutationRunner;
use App\Services\KpiMaster\KpiMasterService;

/** Period close (Perpanjangan page). Creating and editing periods goes through the KPI & Periode workspace. */
class CycleController extends Controller
{
    public function __construct(private KpiMasterService $service, private MutationRunner $mutations) {}

    public function close(RequestIdRequest $r, int $cycle)
    {
        return response()->json($this->mutations->run($r, $r->validated(), 'cycle.close:'.$cycle, fn ($ctx) => abort_unless($ctx->role === 'super_hc', 403), fn ($ctx) => $this->service->close($ctx, $cycle)));
    }
}
