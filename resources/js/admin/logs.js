import { $, $$, open } from '../abprove/ui';
import { node } from '../abprove/flow-dom';
import { activityLabel, withActionSearch } from '../abprove/activity-labels';
import { auditDiff } from '../abprove/audit-diff';
import { remoteTable } from './remote-table';
import { ROLE_LABELS, when } from './labels';
import { badge, row, device } from './log-cells';

const LOGIN_EVENTS = {
    login: ['Final', 'Login berhasil'],
    failed: ['Dikembalikan', 'Login gagal'],
    logout: ['Belum', 'Keluar'],
};
/** Columns per log table (Email pengingat lives on the Pengingat Email page, see email-history.js). */
const COLUMNS = { audit: 6, login: 5 };

const renderers = {
    audit: (event) => {
        const detail = node('td');
        const button = node('button', 'Lihat', 'link v2-row-action');
        button.type = 'button';
        button.dataset.auditOpen = event.id;
        detail.append(button);
        return row(
            when(event.recordedAt),
            event.actorName || 'Sistem',
            ROLE_LABELS[event.actorRoleKey] || '-',
            activityLabel(event.action),
            [event.summary, event.reason].filter(Boolean).join(' · ') || `${event.subjectType} #${event.subjectId}`,
            detail,
        );
    },
    login: (event) => {
        const account = node('td');
        if (event.userName) account.append(node('strong', event.userName, 'block'), node('span', ROLE_LABELS[event.roleKey] || '-', 'text-xs text-muted'));
        else account.append(node('span', 'Tidak dikenal', 'text-muted'));
        return row(
            when(event.occurredAt),
            account,
            event.identifier,
            badge(...(LOGIN_EVENTS[event.event] || ['Belum', event.event])),
            deviceCell(event),
        );
    },
};

/** "Chrome · Windows" with the IP address below; the full browser string as a tooltip. */
function deviceCell(event) {
    const { label, title } = device(event.userAgent),
        cell = node('td');
    cell.title = title;
    cell.append(node('strong', label, 'block font-medium'), node('span', `IP ${event.ipAddress || '-'}`, 'text-xs text-muted'));
    return cell;
}

export function initLogs(config) {
    const root = $('[data-admin-logs]');
    const tables = new Map();
    for (const panel of $$('[data-log-panel]', root)) {
        const type = panel.dataset.logPanel;
        tables.set(
            type,
            remoteTable({
                api: config.api,
                root: panel,
                endpoint: `/data/logs/${type}`,
                key: `admin-log-${type}`,
                columns: COLUMNS[type],
                emptyText: 'Belum ada log yang cocok dengan filter.',
                renderRow: renderers[type],
                query: type === 'audit' ? withActionSearch : undefined,
                onLoaded: (result) => {
                    $('[data-log-count]', panel).textContent = `${result.meta.total} entri`;
                },
            }),
        );
    }
    const loaded = new Set();
    const show = (type) => {
        if (!tables.has(type) || loaded.has(type)) return;
        loaded.add(type);
        tables.get(type).load();
    };
    root.addEventListener('click', async (event) => {
        const tab = event.target.closest('[data-panel-tab]');
        if (tab) show(tab.dataset.panelTab);
        const detailButton = event.target.closest('[data-audit-open]');
        if (!detailButton) return;
        const { data } = await config.api.request(`/data/logs/audit/${detailButton.dataset.auditOpen}`);
        const host = $('[data-audit-detail]');
        const summary = node('dl', null, 'record-detail detail-summary');
        for (const [term, value] of [
            ['Tindakan', activityLabel(data.action)],
            ['Pelaku', data.actorName || 'Sistem'],
            ['Waktu (WIB)', when(data.recordedAt)],
        ])
            summary.append(node('dt', term), node('dd', value));
        const diff = auditDiff(data.fields);
        host.replaceChildren(summary, diff);
        if (data.reason) host.append(node('p', `Alasan: ${data.reason}`, 'notice mt-3 text-sm'));
        open('audit-detail-dialog');
    });
    const initial = location.hash.slice(1);
    if (tables.has(initial)) $(`[data-panel-tab="${initial}"]`, root)?.click();
    show(tables.has(initial) ? initial : 'audit');
}
