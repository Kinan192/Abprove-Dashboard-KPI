<?php

namespace App\Http\Controllers;

use App\Services\Reporting\Insights;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Report insights of the shared report page (KU, KD, Super HC) for one cycle and the screen filters. */
class FrontendDataController extends Controller
{
    private const FILTERS = [
        'cycle_id' => ['required', 'integer', 'exists:assessment_cycles,id'], 'unit_id' => ['sometimes', 'integer', 'min:1'],
        'division_id' => ['sometimes', 'integer', 'min:1'], 'kind' => ['sometimes', 'in:member,unit_head'],
        'template_id' => ['sometimes', 'integer', 'min:1'], 'search' => ['sometimes', 'string', 'max:160'],
    ];

    public function insights(Request $r, Insights $insights): JsonResponse
    {
        $f = $r->validate(self::FILTERS);

        return response()->json(['data' => $insights->forCycle($r->attributes->get('access_context'), $f['cycle_id'], $f)]);
    }
}
