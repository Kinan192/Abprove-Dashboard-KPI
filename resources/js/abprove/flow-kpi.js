import { $, node, text, optionList, clone } from './flow-dom';
import { toast } from './ui';
import { paginate } from './pagination';

/**
 * Read-only KPI page of the Kepala Unit (unit KPI of the units in their division) and the Kepala Divisi
 * (division KPI). Shows the version in force for the selected month and exports it to Excel. Super HC edits
 * KPI in KPI & Periode (kpi-workspace).
 */
export function initKpi(c, s) {
    const level = c.role === 'kd' ? 'division' : 'unit',
        body = $('[data-kpi-body]');
    let areaId = new URLSearchParams(location.search).get('area'),
        selected;
    if (!body) return;
    function areas() {
        if (c.role === 'ku') {
            const divisions = new Set(s.scopedUnits().map((u) => u.divisionId));
            return (s.data.kpiUnits || s.data.units).filter(
                (u) => u.active && divisions.has(u.divisionId),
            );
        }
        return s.data.divisions.filter(
            (d) => d.active && d.headId === s.actor?.id,
        );
    }
    function row(item) {
        const el = clone('flow-kpi-item', body);
        el.dataset.itemId = item.id;
        for (const key of [
            'name',
            'pillar',
            'numerator',
            'denominator',
            'formula',
            'target',
        ])
            text(el, `[data-item-${key}]`, item[key] || '-');
        text(el, '[data-item-weight]', `${item.weight || 0}%`);
        text(el, '[data-item-number]', body.children.length);
    }
    function render() {
        const options = areas();
        optionList($('[data-kpi-area]'), options, 'Pilih area KPI');
        if (!options.some((a) => a.id === areaId))
            areaId =
                (c.role === 'ku'
                    ? options.find((a) => a.id === s.scopedUnits()[0]?.id)
                    : null
                )?.id || options[0]?.id;
        $('[data-kpi-area]').value = areaId || '';
        const versions = s.data.kpis
            .filter((k) => k.level === level && k.areaId === areaId)
            .sort((a, b) => b.version - a.version);
        selected =
            versions.find(
                (k) =>
                    k.from <= s.cycleKey && (!k.until || k.until >= s.cycleKey),
            ) || versions[0];
        const area = options.find((a) => a.id === areaId);
        text(
            document,
            '[data-kpi-heading]',
            `KPI ${level === 'unit' ? 'Unit' : 'Divisi'}: ${area?.name || 'pilih area'}`,
        );
        body.replaceChildren();
        if (selected) selected.items.forEach(row);
        else {
            const tr = node('tr'),
                td = node(
                    'td',
                    'KPI untuk area ini belum disusun. Hubungi Super HC.',
                    'empty',
                );
            td.colSpan = 8;
            tr.append(td);
            body.append(tr);
        }
        const sum = (selected?.items || []).reduce(
            (n, i) => n + (+i.weight || 0),
            0,
        );
        document
            .querySelectorAll('[data-kpi-weight]')
            .forEach(
                (el) => (el.textContent = Math.round(sum * 10000) / 10000),
            );
        paginate(body, 'kpi-items', { token: areaId + level, kind: 'kpi' });
    }
    async function download(id) {
        const { XL } = await import('./xlsx');
        await s.refresh();
        const k = s.data.kpis.find((k) => k.id === id);
        if (!k) throw new Error('KPI tidak lagi tersedia. Muat ulang halaman.');
        const area =
            k.level === 'unit' ? s.unit(k.areaId) : s.division(k.areaId);
        const sheets = [
            {
                name: 'Indikator KPI',
                cols: [22, 50, 26, 26, 30, 22, 12],
                rows: [
                    [k.name, area?.name || '', k.from],
                    [
                        'Pilar',
                        'Indikator',
                        'Numerator',
                        'Denominator',
                        'Formula',
                        'Target',
                        'Bobot (%)',
                    ],
                    ...k.items.map((i) => [
                        i.pillar,
                        i.name,
                        i.numerator,
                        i.denominator,
                        i.formula,
                        i.target,
                        +i.weight,
                    ]),
                ],
            },
        ];
        const url = URL.createObjectURL(
            new Blob([XL.build(sheets)], {
                type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            }),
        );
        const a = node('a');
        a.href = url;
        a.download = `KPI_${k.level}_${area?.name || k.areaId}_${k.from}.xlsx`;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1500);
        toast('Indikator dan bobot KPI telah diekspor.');
    }
    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-flow-action="export-kpi"]') && selected) {
            const id = selected.id;
            s.api.perform(null, () => download(id));
        }
    });
    $('[data-kpi-area]')?.addEventListener('change', (e) => {
        areaId = e.target.value;
        render();
    });
    render();
}
