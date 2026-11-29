<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reporting\ExportRequest;
use App\Services\Reporting\PeriodExport;
use App\Support\ApiJson;
use Illuminate\Support\Arr;

/** Report export data; the report pages themselves render from /data/workspace and /data/insights. */
class ReportingController extends Controller
{
    /**
     * Period export data (month, quarter, semester or year) in the actor scope; KPI items stream when requested.
     * Streamed responses bypass the CamelCaseJson middleware, so the keyed part is converted here; `items` and
     * `definitions` are positional rows and stream as they are, items first.
     */
    public function export(ExportRequest $r, PeriodExport $export)
    {
        $data = $export->build($r->attributes->get('access_context'), $r->validated());
        $streams = Arr::only($data, ['items', 'definitions']);

        return response()->streamJson(['data' => ApiJson::camel(Arr::except($data, ['items', 'definitions'])) + $streams], 200, ['Cache-Control' => 'no-store']);
    }
}
