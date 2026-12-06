<?php

namespace App\Http\Requests\KpiMaster;

use App\Http\Requests\MutationRequest;

/** Deletes a planned period of the KPI workspace (DELETE /hc/kpi-workspace/periods/{month}). */
class KpiPeriodDeleteRequest extends MutationRequest
{
    public function rules(): array
    {
        return $this->baseRules() + ['revision' => ['required', 'integer', 'min:0']];
    }
}
