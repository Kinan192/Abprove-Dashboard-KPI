import { $, $$, confirm, toast } from '../abprove/ui';
import { node, field } from '../abprove/flow-dom';
import { ROLE_LABELS, monthLabel } from './labels';
import { initEmailHistory } from './email-history';

const STATUS_LABELS = { planned: 'direncanakan', open: 'dibuka', closed: 'ditutup' };

function workload(recipient) {
    return recipient.role === 'kepala_unit'
        ? `${recipient.pending} dari ${recipient.total} staf belum diajukan · ${recipient.secondary} dikembalikan`
        : `${recipient.secondary} menunggu persetujuan · ${recipient.pending} dari ${recipient.total} Kepala Unit/Ruang belum dinilai`;
}

/** "Y-m-d H:i" WIB from the server → "Sen, 24 Nov 08.00". */
const wib = (value) =>
    new Date(`${value.replace(' ', 'T')}:00+07:00`).toLocaleString('id-ID', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta',
    });

/** "2026-01-05 17:00" (WIB) → "Sen, 5 Jan". */
const shortDay = (value) =>
    new Date(`${value.slice(0, 10)}T12:00:00+07:00`).toLocaleDateString('id-ID', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'Asia/Jakarta',
    });

/** One planned send: when, to whom, which deadline it reminds of, and why it moved (day off) or differs (extension). */
function scheduleLabel(row) {
    const deadline = row.role === 'kepala_unit' ? 'batas pengajuan' : 'batas persetujuan';
    const parts = [
        `${wib(row.sendAt)} · ${ROLE_LABELS[row.role]}`,
        `H-${row.offset} sebelum ${deadline} ${shortDay(row.due)} (${monthLabel(row.month)})`,
    ];
    if (row.extendedAreas) parts.push(`${row.extendedAreas} ${row.role === 'kepala_unit' ? 'unit' : 'divisi'} diperpanjang`);
    if (row.movedFrom) parts.push(`dimajukan dari ${shortDay(row.movedFrom)}`);
    return parts.join(' · ');
}

/** Automatic reminder settings: persisted server-side, audited, run by `php artisan kpi:auto-reminders`. */
async function initAutoReminders(api) {
    const form = $('#auto-reminder-form');
    const targets = $$('input[name="targets"]', form);
    const skipDays = $$('input[name="skip_weekdays"]', form);
    const errorBox = $('[data-form-error]', form);

    function fill(settings) {
        field(form, 'enabled').checked = settings.enabled;
        field(form, 'offsets').value = settings.offsets.join(', ');
        field(form, 'send_time').value = settings.sendTime;
        targets.forEach((box) => (box.checked = settings.targets.includes(box.value)));
        skipDays.forEach((box) => (box.checked = (settings.skipWeekdays || []).includes(Number(box.value))));
        const meta = [settings.enabled ? 'Aktif' : 'Nonaktif'];
        if (settings.lastSentAt) meta.push(`terakhir kirim ${wib(settings.lastSentAt)}`);
        if (settings.updatedBy) meta.push(`diubah ${settings.updatedBy}, ${wib(settings.updatedAt)}`);
        $('[data-auto-meta]', form).textContent = meta.join(' · ');
        $('[data-auto-upcoming]', form).hidden = !settings.enabled;
        $('[data-auto-list]', form).replaceChildren(
            ...(settings.upcoming.length
                ? settings.upcoming.map((row) => node('li', scheduleLabel(row)))
                : [node('li', 'Belum ada jadwal pada periode dibuka.')]),
        );
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        errorBox.hidden = true;
        if (!form.reportValidity()) return;
        const offsets = field(form, 'offsets')
            .value.split(/[\s,;]+/)
            .map((token) => token.replace(/^h-?/i, ''))
            .filter(Boolean)
            .map((token) => (/^\d+$/.test(token) ? Number(token) : token));
        api.perform(form, async () => {
            const result = await api.request('/reminders/settings', 'PUT', {
                enabled: field(form, 'enabled').checked,
                offsets,
                send_time: field(form, 'send_time').value,
                targets: targets.filter((box) => box.checked).map((box) => box.value),
                skip_weekdays: skipDays.filter((box) => box.checked).map((box) => Number(box.value)),
            });
            fill(result.data);
            toast('Pengingat otomatis disimpan.');
        });
    });
    try {
        fill((await api.request('/data/reminders/settings')).data);
    } catch (error) {
        toast(error.message, true);
    }
}

export async function initReminders(config) {
    const { api } = config;
    initAutoReminders(api);
    const history = initEmailHistory(config);
    const form = $('#reminder-form');
    const tbody = $('[data-recipient-rows]');
    const sendButton = $('[data-reminder-send]');
    const selectAll = $('[data-recipient-all]');
    let recipients = [];
    let controller = null;

    function defaults() {
        const cycle = field(form, 'cycle_id').selectedOptions[0]?.dataset.month;
        const period = cycle ? monthLabel(cycle) : '';
        field(form, 'subject').value = `Pengingat penilaian KPI ${period}`.trim();
        field(form, 'message').value =
            field(form, 'target').value === 'division_heads_pending'
                ? `Mohon segera meninjau dan menyetujui penilaian KPI periode ${period} serta melengkapi nilai Kepala Unit/Ruang sebelum batas waktu.`
                : `Mohon segera melengkapi dan mengajukan penilaian KPI staf periode ${period} sebelum batas waktu pengajuan.`;
    }

    function selected() {
        return $$('[data-recipient]:checked', tbody).map((box) => Number(box.value));
    }
    function sync() {
        const count = selected().length;
        $('[data-selected-count]').textContent = count;
        sendButton.disabled = count === 0;
        const boxes = $$('[data-recipient]:not(:disabled)', tbody);
        selectAll.checked = boxes.length > 0 && boxes.every((box) => box.checked);
    }

    function render() {
        const deliverable = recipients.filter((r) => r.deliverable).length;
        $('[data-recipient-summary]').textContent = recipients.length
            ? `${recipients.length} penerima sesuai kriteria · ${deliverable} dapat dikirimi email.`
            : 'Tidak ada penerima: semua pekerjaan pada kriteria ini sudah selesai.';
        const empty = node('tr');
        const message = node('td', 'Tidak ada penerima untuk kriteria ini.', 'empty text-sm');
        message.colSpan = 7;
        empty.append(message);
        tbody.replaceChildren(
            ...(recipients.length ? [] : [empty]),
            ...recipients.map((recipient) => {
                const tr = node('tr', null, recipient.deliverable ? '' : 'admin-row-muted');
                const pick = node('td');
                const box = node('input');
                Object.assign(box, { type: 'checkbox', value: recipient.userId, checked: recipient.deliverable, disabled: !recipient.deliverable });
                box.className = 'size-4 accent-primary';
                box.dataset.recipient = '';
                box.setAttribute('aria-label', `Pilih ${recipient.name}`);
                pick.append(box);
                const email = node('td');
                email.append(node('span', recipient.email || 'Tanpa email', recipient.email ? 'block' : 'block text-muted'));
                if (recipient.optedOut) email.append(node('span', 'Email pengingat dimatikan di profil', 'text-xs text-warning'));
                tr.append(
                    pick,
                    node('td', recipient.name, 'font-semibold'),
                    node('td', ROLE_LABELS[recipient.role]),
                    node('td', recipient.area || '-'),
                    node('td', workload(recipient), 'text-[12.5px]'),
                    node('td', recipient.dueAt || '-', 'num'),
                    email,
                );
                return tr;
            }),
        );
        sync();
    }

    async function preview() {
        const cycle = field(form, 'cycle_id').value;
        if (!cycle) return;
        controller?.abort();
        controller = new AbortController();
        tbody.setAttribute('aria-busy', 'true');
        try {
            const params = new URLSearchParams({ cycle_id: cycle, target: field(form, 'target').value });
            recipients = (await api.request(`/data/reminders/preview?${params}`, 'GET', null, { signal: controller.signal })).data;
            render();
        } catch (error) {
            if (error.name !== 'AbortError') toast(error.message, true);
        } finally {
            tbody.removeAttribute('aria-busy');
        }
    }

    const { data: cycles } = await api.request('/data/reminders/cycles');
    const cycleSelect = field(form, 'cycle_id');
    cycleSelect.replaceChildren(
        ...cycles.map((cycle) => {
            const option = new Option(`${monthLabel(cycle.month)} · ${STATUS_LABELS[cycle.status] || cycle.status}`, cycle.id);
            option.dataset.month = cycle.month;
            option.disabled = cycle.status === 'closed';
            return option;
        }),
    );
    const firstOpen = cycles.find((cycle) => cycle.status === 'open') || cycles.find((cycle) => cycle.status !== 'closed');
    if (firstOpen) cycleSelect.value = firstOpen.id;
    else $('[data-recipient-summary]').textContent = 'Belum ada periode yang terbuka.';

    for (const name of ['cycle_id', 'target'])
        field(form, name).addEventListener('change', () => {
            defaults();
            preview();
        });
    tbody.addEventListener('change', sync);
    selectAll.addEventListener('change', () => {
        $$('[data-recipient]:not(:disabled)', tbody).forEach((box) => (box.checked = selectAll.checked));
        sync();
    });
    sendButton.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        const ids = selected();
        const ok = await confirm(`Kirim email pengingat ke ${ids.length} penerima?`, { label: 'Kirim email' });
        if (!ok) return;
        api.perform(form, async () => {
            const result = await api.request('/reminders', 'POST', {
                cycle_id: Number(field(form, 'cycle_id').value),
                target: field(form, 'target').value,
                user_ids: ids,
                subject: field(form, 'subject').value.trim(),
                message: field(form, 'message').value.trim(),
            });
            toast(`${result.data.queued} email pengingat diproses. Statusnya tampil di Riwayat pengiriman di bawah.`);
            history?.reload();
        });
    });
    defaults();
    preview();
}
