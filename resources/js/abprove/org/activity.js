import { $, node, optionList } from '../flow-dom';
import { open } from '../ui';
import { activityLabel, activityActions, withActionSearch } from '../activity-labels';
import { remoteTable } from '../../admin/remote-table';
import { ROLE_LABELS, when } from '../../admin/labels';
import { auditDiff } from '../audit-diff';

const DAY = 86_400_000;
const wibDate = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' });

/** Super HC activity history: GET /hc/data/activities pages on the server; snapshots load per row on demand. */
export function initActivity(s) {
    const root = $('[data-activity-root]'),
        periodSelect = $('[data-activity-period]', root),
        range = $('[data-activity-range]', root),
        from = $('[data-filter="from"]', root),
        to = $('[data-filter="to"]', root),
        details = new Map();
    optionList($('[data-filter="action"]', root), activityActions(), 'Semua tindakan');

    function show(event) {
        const host = $('[data-activity-detail]'),
            summary = node('dl', null, 'record-detail detail-summary');
        for (const [term, value] of [
            ['Tindakan', activityLabel(event.action)],
            ['Pelaku', `${event.actorName || 'Sistem'}${event.actorRole ? ` · ${ROLE_LABELS[event.actorRole] || event.actorRole}` : ''}`],
            ['Waktu (WIB)', when(event.recordedAt)],
            ['Alasan', event.reason || '-'],
        ])
            summary.append(node('dt', term), node('dd', value));
        const content = [summary, auditDiff(event.fields)];
        host.replaceChildren(...content);
        open('activity-dialog');
    }

    const table = remoteTable({
        api: s.api,
        root,
        endpoint: '/data/activities',
        query: withActionSearch,
        key: 'activities',
        columns: 5,
        emptyText: 'Tidak ada aktivitas sesuai filter.',
        onLoaded: (result) => {
            $('[data-activity-count]', root).textContent = `${result.meta.total} aktivitas`;
        },
        renderRow(event) {
            const tr = node('tr'),
                detail = node('td'),
                button = node('button', 'Lihat', 'link v2-row-action');
            button.type = 'button';
            button.dataset.activityId = event.id;
            detail.append(button);
            tr.append(
                node('td', when(event.recordedAt), 'text-xs whitespace-nowrap'),
                node('td', event.actorName || 'Sistem', 'font-semibold'),
                node('td', activityLabel(event.action)),
                node('td', [event.summary, event.reason].filter(Boolean).join(' · ') || '-', 'finding-cell'),
                detail,
            );
            return tr;
        },
    });

    /** Turns the period shortcut into the WIB date range sent as from/to. */
    function applyPeriod() {
        const value = periodSelect.value,
            today = wibDate.format(new Date()),
            daysAgo = (n) => wibDate.format(new Date(Date.now() - n * DAY));
        range.hidden = value !== 'custom';
        if (value !== 'custom') {
            [from.value, to.value] = {
                today: [today, today],
                7: [daysAgo(6), today],
                30: [daysAgo(29), today],
                month: [today.slice(0, 8) + '01', today],
            }[value] || ['', ''];
        }
        from.dispatchEvent(new Event('input', { bubbles: true }));
    }
    root.addEventListener('change', (event) => {
        if (event.target === periodSelect) applyPeriod();
        // "Reset filter" only dispatches change; the remote table listens to input.
        else if (!event.isTrusted && event.target.matches('select[data-filter]'))
            event.target.dispatchEvent(new Event('input', { bubbles: true }));
    });
    root.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-activity-id]');
        if (!button || button.disabled) return;
        const id = button.dataset.activityId;
        if (!details.has(id)) {
            button.disabled = true;
            try {
                details.set(id, (await s.api.request(`/data/activities/${id}`)).data);
            } catch (error) {
                $('[data-activity-detail]').replaceChildren(node('p', error.message, 'notice notice-error'));
                open('activity-dialog');
                return;
            } finally {
                button.disabled = false;
            }
        }
        show(details.get(id));
    });
    table.load();
}
