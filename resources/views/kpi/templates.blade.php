@extends('layouts.app')
@section('content')
{{-- Read-only KPI of the Kepala Unit (unit KPI) and Kepala Divisi (division KPI). Super HC manages KPI in KPI & Periode. --}}
<div class="page-content page-stack reference-kpi-definition" data-flow-kpi>
<div class="section-heading kpi-page-heading">
    <div class="min-w-0">
        <h2 class="lead">{{ $vm->role==='kd'?'KPI Divisi':'KPI Unit' }}</h2>
        <p class="mt-1 text-sm text-muted">KPI diatur oleh SDM. Hubungi SDM untuk usulan perubahan.</p>
    </div>
    <div class="flex flex-wrap justify-end gap-2">
        <button class="btn" type="button" data-flow-action="export-kpi"><x-abprove.icon name="download"/>Ekspor KPI</button>
    </div>
</div>
<div class="card kpi-workspace">
    <div class="card-toolbar kpi-workspace-head">
        <div class="min-w-0">
            <h3 class="section-title" data-kpi-heading>KPI</h3>
        </div>
        <div class="flex flex-wrap items-center justify-end gap-x-3 gap-y-2">
            <label class="inline-filter"><span>Unit / divisi</span><select class="field" data-kpi-area aria-label="Unit atau divisi target"></select></label>
            <p class="text-xs text-muted">Total bobot <strong class="num text-ink" data-kpi-weight></strong>%</p>
            <span class="status">Hanya baca</span>
        </div>
    </div>
    <div class="kpi-editor-form page-stack">
        <div class="table-wrap">
            <table class="data-table reference-kpi-table">
                <thead><tr><th>No.</th><th>Pilar</th><th>KPI</th><th>Numerator</th><th>Denominator</th><th>Formula pengukuran</th><th>Target</th><th class="numeric">Bobot (%)</th></tr></thead>
                <tbody data-kpi-body></tbody>
                <tfoot><tr>
                    <td colspan="7"><div class="kpi-table-summary"><span>Total bobot</span></div></td>
                    <td class="numeric"><span data-kpi-weight></span>%</td>
                </tr></tfoot>
            </table>
        </div>
    </div>
</div>
<template id="flow-kpi-item"><tr><td data-item-number data-label="No." class="text-muted text-xs"></td>
@foreach(['pillar'=>'Pilar','name'=>'KPI','numerator'=>'Numerator','denominator'=>'Denominator','formula'=>'Formula pengukuran','target'=>'Target'] as $key=>$label)<td data-label="{{ $label }}"><span data-item-{{ $key }} class="{{ $key==='name'?'font-semibold':'' }}"></span></td>@endforeach
<td class="numeric" data-label="Bobot (%)"><span data-item-weight></span></td></tr></template>
</div>
@endsection
