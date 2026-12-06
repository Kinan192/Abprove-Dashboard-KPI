import { node } from './flow-dom';

/**
 * "Sebelum / Sesudah" table of an activity, from the readable rows the server prepares (AuditPresenter):
 * a value is text or a list (shown as bullet points); changed rows are highlighted.
 */
export function auditDiff(fields) {
    if (!fields?.length) return node('p', 'Tindakan ini tercatat tanpa perubahan data.', 'empty mt-4 text-sm');
    const columns = ['Data', 'Sebelum', 'Sesudah'],
        table = node('table', null, 'data-table'),
        thead = node('thead'),
        head = node('tr'),
        body = node('tbody');
    head.append(...columns.map((label) => node('th', label)));
    thead.append(head);
    const cell = (value) => {
        const td = node('td', null, 'align-top');
        if (Array.isArray(value)) {
            const list = node('ul', null, 'list-disc space-y-1 pl-4');
            list.append(...value.map((line) => node('li', line)));
            td.append(list);
        } else td.textContent = value ?? '-';
        return td;
    };
    for (const row of fields) {
        const tr = node('tr');
        tr.append(node('td', row.label, 'align-top font-medium whitespace-nowrap'), cell(row.before), cell(row.after));
        columns.forEach((label, i) => (tr.cells[i].dataset.label = label));
        if (row.changed) {
            tr.dataset.changed = '';
            tr.classList.add('admin-changed');
        }
        body.append(tr);
    }
    table.append(thead, body);
    const wrap = node('div', null, 'table-wrap org-diff mt-4');
    wrap.append(table);
    return wrap;
}
