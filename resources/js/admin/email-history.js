import { $ } from '../abprove/ui';
import { node } from '../abprove/flow-dom';
import { remoteTable } from './remote-table';
import { ROLE_LABELS, when, monthLabel } from './labels';
import { badge, row } from './log-cells';

const EMAIL_STATUS = {
    sent: ['Final', 'Terkirim'],
    failed: ['Dikembalikan', 'Gagal'],
    queued: ['Diajukan', 'Antre'],
};

function renderRow(mail) {
    const state = badge(...(EMAIL_STATUS[mail.status] || ['Belum', mail.status]));
    if (mail.error) state.title = mail.error;
    const recipient = node('td');
    recipient.append(
        node('strong', mail.recipientName, 'block'),
        node('span', `${mail.recipientEmail} · ${ROLE_LABELS[mail.recipientRole] || ''}`, 'text-xs text-muted'),
    );
    return row(when(mail.createdAt), recipient, monthLabel(mail.assessmentMonth), mail.subject, state, mail.senderName);
}

/** "Riwayat pengiriman" of the Pengingat Email page: every reminder sent manually or automatically, with its outcome. */
export function initEmailHistory(config) {
    const root = $('[data-email-history]');
    if (!root) return null;
    const table = remoteTable({
        api: config.api,
        root,
        endpoint: '/data/logs/email',
        key: 'admin-email-history',
        columns: 6,
        emptyText: 'Belum ada email pengingat yang cocok dengan filter.',
        renderRow,
        onLoaded: (result) => {
            $('[data-email-count]', root).textContent = `${result.meta.total} email`;
        },
    });
    table.load();
    return table;
}
