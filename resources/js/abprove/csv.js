/** MIME type of every CSV download. */
export const CSV_TYPE = 'text/csv;charset=utf-8';

/**
 * CSV for Excel with an Indonesian locale (list separator ";", decimal comma), so it opens in columns with
 * numbers that stay numbers: UTF-8 BOM, CRLF, ";" between cells, decimal comma. The importers detect ";".
 * Text a spreadsheet would run as a formula gets an apostrophe. Columns in `keep` (NIP …) are written as
 * ="…" when they hold only digits, so Excel keeps every digit and leading zero instead of 1,98E+17.
 */
export function csvText(rows, { keep = [] } = {}) {
    const quote = (value) => (/[";,\r\n]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value);
    const cell = (v, i) => {
        if (v == null || v === '') return '';
        if (typeof v === 'number') return Number.isFinite(v) ? String(Math.round(v * 10000) / 10000).replace('.', ',') : '';
        let value = String(v);
        if (keep.includes(i) && /^\d+$/.test(value)) return quote(`="${value}"`);
        if (/^[=+\-@\t\r]/.test(value)) value = `'${value}`;
        return quote(value);
    };
    return `﻿${rows.map((r) => r.map(cell).join(';')).join('\r\n')}\r\n`;
}
