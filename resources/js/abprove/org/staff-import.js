import { $, node, field, error } from '../flow-dom';
import { open, close, toast } from '../ui';
import { MAX_BATCH, monthLabel } from './shared';
import { csvText, CSV_TYPE } from '../csv';

/** Mirrors EmployeeImport::COLUMNS (header of the first sheet / CSV). */
const COLUMNS = ['nip', 'nama_lengkap', 'kode_jabatan', 'kode_unit', 'bulan_efektif'];
const MAX_BYTES = 2 * 1024 * 1024;
const byName = (a, b) => a.name.localeCompare(b.name, 'id');
/** Empty rows below the listed masters of the XLSX template, for new entries typed by hand. */
const FREE_ROWS = 200;
/** Master sheets of EmployeeImport::MASTERS: preview key, sheet name, label. */
const MASTER_SHEETS = [
    ['divisions', 'Divisi', 'divisi'],
    ['units', 'Unit', 'unit'],
    ['positions', 'Jabatan', 'jabatan'],
];
const GUIDE = [
    '1. Sheet Staf: satu baris per staf. Kolom nip dan nama_lengkap wajib. kode_jabatan, kode_unit dan bulan_efektif dipilih dari daftar (dropdown); daftar unit menampilkan kode beserta namanya. bulan_efektif ditulis TTTT-BB, misalnya 2026-11; kosong berarti periode tertua yang belum ditutup.',
    '2. Jabatan tetap: KETUA-UNIT (Ketua Unit) atau PELAKSANA (Pelaksana); jabatan baru tidak dapat dibuat. Unit atau divisi yang belum ada di aplikasi: tambahkan barisnya di sheet Unit atau Divisi. Isi kode unik (maksimal 32 karakter tanpa spasi, misalnya UNIT-IT) dan namanya. Unit baru wajib mengisi kode_divisi dari sheet Divisi.',
    '3. Kode yang sudah ada di aplikasi tidak diubah. Kode baru dibuat otomatis saat impor, sebelum staf disimpan.',
    '4. Boleh mengimpor sheet Divisi dan Unit saja tanpa staf, misalnya untuk menyiapkan seluruh unit lebih dulu.',
    '5. Divisi dan unit baru wajib punya kepala: isi akun_kepala dengan email atau NIP login akun Kepala Divisi atau Kepala Unit/Ruang yang dibuat Admin dan belum memimpin area lain (daftarnya di sheet Akun Kepala). Kolom akun_kepala pada baris yang sudah ada hanya informasi; penggantian kepala dilakukan lewat menu Struktur & Staf.',
    '6. Unggah file di Struktur & Staf > Impor staf. Periksa pratinjau; tidak ada data yang disimpan sampai Anda menekan Impor.',
    '7. Jangan mengubah nama sheet maupun baris judul kolom, dan gunakan teks biasa, bukan formula.',
];

function save(content, name, type) {
    const url = URL.createObjectURL(new Blob([content], { type })),
        anchor = node('a');
    anchor.href = url;
    anchor.download = name;
    anchor.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
}

/**
 * Mass staff import (staff without login accounts): download the template with active position/unit codes,
 * upload CSV/XLSX to POST /employees/import-preview for per-row errors, then POST /employees/import creates
 * every row in one transaction. The request_id is kept per preview so a retried submit is replayed, not duplicated.
 */
export function initStaffImport(s) {
    const dialog = $('#staff-import-dialog'),
        form = $('#staff-import-form'),
        input = field(form, 'file'),
        root = $('[data-import-preview]', form),
        submit = $('[data-import-submit]', dialog);
    let preview = null,
        requestId = null,
        controller = null;

    function reset() {
        preview = null;
        requestId = null;
        root.replaceChildren();
        submit.disabled = true;
        submit.textContent = 'Impor';
        $('[data-form-error]', form).hidden = true;
    }

    /**
     * XLSX template: Staf (imported rows) plus the master sheets Jabatan, Unit and Divisi listing the active
     * codes, each with free rows for new entries (created on import), "KODE · Nama" drop-downs (sheet Daftar
     * pilihan), input hints on every column and a Petunjuk sheet. The CSV template only has the staff header and references existing codes.
     */
    async function template(format) {
        if (format === 'csv') return save(csvText([COLUMNS]), 'Template-Impor-Staf.csv', CSV_TYPE);
        const { XL } = await import('../xlsx');
        const head = (labels) => labels.map((v) => ({ v, s: XL.ST.headL })),
            text = (v) => ({ v, s: XL.ST.text }),
            free = (width) => Array.from({ length: FREE_ROWS }, () => Array.from({ length: width }, () => text(null)));
        const positions = s.data.positions.filter((p) => p.active).sort(byName),
            divisions = s.data.divisions.filter((d) => d.active).sort(byName),
            units = s.data.units.filter((u) => u.active && s.division(u.divisionId)?.active).sort(byName),
            heads = s.data.accounts.filter((a) => a.active && ['kd', 'ku'].includes(a.role)).sort(byName),
            login = (id) => {
                const account = s.data.accounts.find((a) => a.id === id);
                return account?.nip || account?.email || null;
            },
            area = (account) =>
                account.role === 'kd'
                    ? s.data.divisions.find((d) => d.active && d.headId === account.id)?.name
                    : s.data.units.find((u) => u.active && u.headId === account.id)?.name;
        const last = (count) => count + FREE_ROWS + 1,
            staffEnd = MAX_BATCH + 1,
            unitRows = units.length + FREE_ROWS,
            divisionRows = divisions.length + FREE_ROWS;
        // "KODE · Nama" choices (the importer keeps the part before " · "). Units and divisions follow their
        // sheets by formula, so a row typed there appears in the drop-downs; the cached value covers the listed ones.
        const labelOf = (code, name) => (code ? `${code} · ${name || ''}`.trim() : ''),
            follow = (sheet, row, entry) => ({
                f: `IF(${sheet}!$A$${row}="","",${sheet}!$A$${row}&" · "&${sheet}!$B$${row})`,
                v: entry ? labelOf(entry.code, entry.name) : '',
                s: XL.ST.txt,
            }),
            months = [...new Set(s.data.cycles.filter((c) => c.status !== 'closed').map((c) => c.id))].sort();
        const choiceRows = Math.max(positions.length, unitRows, divisionRows, heads.length);
        const choices = Array.from({ length: choiceRows }, (_, i) => [
            positions[i] ? { v: labelOf(positions[i].code, positions[i].name), s: XL.ST.txt } : null,
            i < unitRows ? follow('Unit', i + 2, units[i]) : null,
            i < divisionRows ? follow('Divisi', i + 2, divisions[i]) : null,
            heads[i] ? { v: `${heads[i].email} · ${heads[i].name}`, s: XL.ST.txt } : null,
        ]);
        const pick = (column, count) => `'Daftar pilihan'!$${column}$2:$${column}$${count + 1}`;
        const sheets = [
            {
                name: 'Staf',
                cols: [22, 34, 30, 40, 16],
                freeze: [0, 1],
                // Pre-formatted as text so NIP keeps leading zeros and the month is not turned into a date.
                rows: [head(COLUMNS), ...Array.from({ length: MAX_BATCH }, () => COLUMNS.map(() => text(null)))],
                validations: [
                    { ref: `A2:A${staffEnd}`, prompt: ['NIP', 'Wajib. Ketik NIP tanpa spasi; angka 0 di depan tetap tersimpan.'] },
                    { ref: `B2:B${staffEnd}`, prompt: ['Nama lengkap', 'Wajib. Nama lengkap beserta gelar.'] },
                    {
                        ref: `C2:C${staffEnd}`,
                        list: pick('A', positions.length),
                        prompt: ['Jabatan', 'Pilih dari daftar: Ketua Unit atau Pelaksana.'],
                    },
                    {
                        ref: `D2:D${staffEnd}`,
                        list: pick('B', unitRows),
                        prompt: ['Unit', 'Pilih dari daftar (kode · nama unit). Unit baru: tambahkan dulu di sheet Unit.'],
                    },
                    {
                        ref: `E2:E${staffEnd}`,
                        ...(months.length ? { list: months } : {}),
                        prompt: ['Bulan efektif', `Format TTTT-BB, mis. ${months[0] || '2026-12'}. Kosong = periode tertua yang belum ditutup.`],
                    },
                ],
            },
            {
                name: 'Jabatan',
                cols: [26, 44],
                freeze: [0, 1],
                // Fixed positions only (Ketua Unit, Pelaksana): no free rows for new ones.
                rows: [head(['kode_jabatan', 'nama_jabatan']), ...positions.map((p) => [text(p.code), text(p.name)])],
            },
            {
                name: 'Unit',
                cols: [26, 40, 34, 40],
                freeze: [0, 1],
                rows: [
                    head(['kode_unit', 'nama_unit', 'kode_divisi', 'akun_kepala']),
                    ...units.map((u) => [text(u.code), text(u.name), text(s.division(u.divisionId)?.code), text(login(u.headId))]),
                    ...free(4),
                ],
                validations: [
                    { ref: `A${units.length + 2}:A${last(units.length)}`, prompt: ['Kode unit baru', 'Kode unik tanpa spasi, maksimal 32 karakter, mis. UNIT-IT.'] },
                    {
                        ref: `C2:C${last(units.length)}`,
                        list: pick('C', divisionRows),
                        prompt: ['Divisi', 'Pilih dari daftar (kode · nama divisi). Divisi baru: tambahkan dulu di sheet Divisi.'],
                    },
                    {
                        ref: `D2:D${last(units.length)}`,
                        list: pick('D', heads.length),
                        prompt: ['Akun kepala unit', 'Wajib untuk unit baru: akun Kepala Unit/Ruang yang belum memimpin unit lain (lihat sheet Akun Kepala).'],
                    },
                ],
            },
            {
                name: 'Divisi',
                freeze: [0, 1],
                cols: [26, 44, 40],
                rows: [head(['kode_divisi', 'nama_divisi', 'akun_kepala']), ...divisions.map((d) => [text(d.code), text(d.name), text(login(d.headId))]), ...free(3)],
                validations: [
                    { ref: `A${divisions.length + 2}:A${last(divisions.length)}`, prompt: ['Kode divisi baru', 'Kode unik tanpa spasi, maksimal 32 karakter, mis. DIV-PENUNJANG.'] },
                    {
                        ref: `C2:C${last(divisions.length)}`,
                        list: pick('D', heads.length),
                        prompt: ['Akun kepala divisi', 'Wajib untuk divisi baru: akun Kepala Divisi yang belum memimpin divisi lain (lihat sheet Akun Kepala).'],
                    },
                ],
            },
            {
                name: 'Akun Kepala',
                cols: [36, 34, 22, 18, 34],
                freeze: [0, 1],
                rows: [
                    head(['email', 'nama', 'nip_login', 'role', 'memimpin']),
                    ...heads.map((a) => [
                        text(a.email),
                        text(a.name),
                        text(a.nip || null),
                        text(a.role === 'kd' ? 'Kepala Divisi' : 'Kepala Unit/Ruang'),
                        text(area(a) || 'Belum ditunjuk'),
                    ]),
                ],
            },
            {
                name: 'Daftar pilihan',
                cols: [34, 44, 44, 52],
                freeze: [0, 1],
                rows: [head(['Jabatan', 'Unit', 'Divisi', 'Akun kepala']), ...choices],
            },
            {
                name: 'Petunjuk',
                cols: [120],
                rows: [
                    [{ v: 'Petunjuk pengisian template impor staf', s: XL.ST.title }],
                    [{ v: 'Arahkan kursor ke sel untuk melihat petunjuk singkat; kolom berpanah dipilih dari daftar.', s: XL.ST.muted }],
                    [],
                    ...GUIDE.map((line) => [{ v: line, s: XL.ST.txt }]),
                ],
            },
        ];
        save(XL.build(sheets, { title: 'Template Impor Staf' }), 'Template-Impor-Staf.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** "2 divisi, 5 unit" of the masters the import creates. */
    function newMasters() {
        const fresh = preview.summary.new || {};
        return MASTER_SHEETS.filter(([key]) => fresh[key]).map(([key, , label]) => `${fresh[key]} ${label}`);
    }

    function table(columns, rows) {
        const element = node('table', null, 'data-table'),
            thead = node('thead'),
            head = node('tr'),
            tbody = node('tbody');
        head.append(...columns.map((label) => node('th', label)));
        thead.append(head);
        for (const cells of rows) {
            const tr = node('tr');
            cells.forEach((cell, i) => {
                const td = cell instanceof Node ? node('td') : node('td', cell ?? '-');
                if (cell instanceof Node) td.append(cell);
                td.dataset.label = columns[i];
                tr.append(td);
            });
            tbody.append(tr);
        }
        element.append(thead, tbody);
        const wrap = node('div', null, 'table-wrap org-preview-table');
        wrap.append(element);
        return wrap;
    }

    function state(errors, ok, notes = []) {
        if (errors.length) {
            const issues = node('ul', null, 'org-issues');
            issues.append(...errors.map((message) => node('li', message)));
            return issues;
        }
        const wrap = node('div'),
            badge = node('span', ok, 'status');
        badge.dataset.status = 'Aktif';
        wrap.append(badge);
        if (notes.length) wrap.append(...notes.map((note) => node('p', note, 'mt-1 text-xs text-muted')));
        return wrap;
    }

    function render() {
        const { total, ready, blocked, masterBlocked } = preview.summary,
            created = newMasters();
        root.replaceChildren(
            node('p', `${total} staf · ${ready} siap · ${blocked} bermasalah${created.length ? ` · baru: ${created.join(', ')}` : ''}`, 'notice'),
        );
        if (blocked || masterBlocked) {
            const box = node('p', 'Perbaiki baris bermasalah lalu unggah ulang. Tidak ada data yang disimpan sebelum semua baris valid.', 'notice notice-error');
            box.setAttribute('role', 'alert');
            root.append(box);
        }
        // Masters: new rows, and existing rows with a problem or a note; unchanged existing rows are not listed.
        const masters = MASTER_SHEETS.flatMap(([key, sheet]) =>
            (preview.masters?.[key] || [])
                .filter((r) => r.status === 'new' || r.errors.length || r.notes.length)
                .map((r) => ({ ...r, sheet })),
        );
        if (masters.length) {
            root.append(node('p', 'Divisi, unit dan jabatan', 'text-sm font-semibold'));
            root.append(
                table(
                    ['Sheet', 'Baris', 'Kode', 'Nama', 'Status'],
                    masters
                        .sort((a, b) => (b.errors.length > 0) - (a.errors.length > 0))
                        .map((r) => [
                            r.sheet,
                            String(r.line),
                            r.code || '-',
                            [r.name || '-', r.sheet === 'Unit' ? r.divisionName : null, r.headName ? `kepala ${r.headName}` : null]
                                .filter(Boolean)
                                .join(' · '),
                            state(r.errors, r.status === 'new' ? 'Baru' : 'Sudah ada', r.notes),
                        ]),
                ),
            );
        }
        if (preview.rows.length) {
            if (masters.length) root.append(node('p', 'Staf', 'text-sm font-semibold'));
            const rows = [...preview.rows].sort((a, b) => (b.errors.length > 0) - (a.errors.length > 0) || a.line - b.line);
            root.append(
                table(
                    ['Baris', 'NIP', 'Nama', 'Jabatan', 'Unit', 'Mulai', 'Status'],
                    rows.map((row) => [
                        String(row.line),
                        row.nip || '-',
                        row.fullName || '-',
                        `${row.positionName || row.positionCode || '-'}${row.newPosition ? ' (baru)' : ''}`,
                        `${row.unitName ? `${row.unitName}${row.divisionName ? ` · ${row.divisionName}` : ''}` : row.unitCode || '-'}${row.newUnit ? ' (baru)' : ''}`,
                        /^\d{4}-\d{2}$/.test(row.effectiveMonth) ? monthLabel(row.effectiveMonth) : row.effectiveMonth || '-',
                        state(row.errors, 'Siap'),
                    ]),
                ),
            );
        }
        submit.disabled = !preview.valid;
        submit.textContent = !preview.valid ? 'Impor' : ready ? `Impor ${ready} staf` : `Simpan ${created.join(', ')}`;
    }

    /** Row errors found again at commit (data changed after preview) replace the preview state. */
    function markErrors(errors) {
        const clean = (messages) => messages.map((m) => m.replace(/^(Sheet \S+ baris|Baris) \d+: /, ''));
        const byLine = new Map(
            Object.entries(errors)
                .filter(([key]) => /^rows\.\d+$/.test(key))
                .map(([key, messages]) => [+key.slice(5), clean(messages)]),
        );
        const masters = Object.entries(errors).filter(([key]) => /^masters\.\w+\.\d+$/.test(key));
        if (!preview || (!byLine.size && !masters.length)) return;
        preview.rows.forEach((row) => (row.errors = byLine.get(row.line) || row.errors));
        for (const [key, messages] of masters) {
            const [, resource, line] = key.split('.');
            const row = preview.masters?.[resource]?.find((r) => r.line === +line);
            if (row) row.errors = clean(messages);
        }
        const blocked = preview.rows.filter((row) => row.errors.length).length,
            masterBlocked = MASTER_SHEETS.flatMap(([key]) => preview.masters?.[key] || []).filter((r) => r.errors.length).length;
        preview.summary = { ...preview.summary, total: preview.rows.length, ready: preview.rows.length - blocked, blocked, masterBlocked };
        preview.valid = !blocked && !masterBlocked;
        render();
    }

    input.addEventListener('change', async () => {
        reset();
        const file = input.files[0];
        if (!file) return;
        if (!/\.(csv|xlsx)$/i.test(file.name)) return error(form, 'Gunakan file CSV atau XLSX.');
        if (file.size > MAX_BYTES) return error(form, 'Ukuran file maksimal 2 MB.');
        controller?.abort();
        controller = new AbortController();
        const data = new FormData();
        data.append('file', file);
        try {
            preview = (await s.api.request('/employees/import-preview', 'POST', data, { signal: controller.signal })).data;
            requestId = crypto.randomUUID();
            render();
        } catch (e) {
            if (e.name !== 'AbortError') error(form, e.message);
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!preview?.valid) return;
        // Preview rows come back camelCase; the import request takes the sheet's snake_case field names.
        const rows = preview.rows.map(({ line, nip, fullName, positionCode, unitCode, effectiveMonth }) => ({
            line,
            nip,
            full_name: fullName,
            position_code: positionCode,
            unit_code: unitCode,
            effective_month: effectiveMonth,
        }));
        const masters = Object.fromEntries(
            MASTER_SHEETS.map(([key]) => [
                key,
                (preview.masters?.[key] || []).map(({ line, code, name, divisionCode, head }) => ({
                    line,
                    code,
                    name,
                    ...(key === 'units' ? { division_code: divisionCode } : {}),
                    ...(key === 'positions' ? {} : { head: head ?? '' }),
                })),
            ]),
        );
        const done = await s.api.perform(form, async () => {
            let result;
            try {
                result = await s.api.request('/employees/import', 'POST', { request_id: requestId, rows, masters, confirmed: true });
            } catch (e) {
                if (e.status === 422 && e.details?.errors) markErrors(e.details.errors);
                throw e;
            }
            close('staff-import-dialog');
            await s.refresh();
            const created = MASTER_SHEETS.filter(([key]) => result.data.created?.[key]).map(([key, , label]) => `${result.data.created[key]} ${label}`);
            toast(`${result.data.imported} staf diimpor${created.length ? `; dibuat: ${created.join(', ')}` : ''}.`);
        });
        // perform() re-enables form buttons; keep Impor disabled when the commit found new row errors.
        if (!done) submit.disabled = !preview?.valid;
    });

    dialog.addEventListener('click', (event) => {
        const button = event.target.closest('[data-import-template]');
        if (button) template(button.dataset.importTemplate).catch((e) => toast(e.message, true));
    });
    dialog.addEventListener('close', () => controller?.abort());

    return {
        open() {
            form.reset();
            reset();
            open('staff-import-dialog');
        },
    };
}
