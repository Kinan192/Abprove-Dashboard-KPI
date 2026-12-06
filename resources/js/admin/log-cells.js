import { node, status } from '../abprove/flow-dom';

/** Status badge cell: [badge tone, label]. */
export function badge(value, label) {
    const cell = node('td');
    const span = node('span');
    status(span, value, label);
    cell.append(span);
    return cell;
}

export function row(...cells) {
    const tr = node('tr');
    tr.append(...cells.map((cell) => (cell instanceof Node ? cell : node('td', cell ?? '-'))));
    return tr;
}

const BROWSERS = [
    [/Edg(?:e|A|iOS)?\//, 'Edge'],
    [/OPR\/|Opera/, 'Opera'],
    [/SamsungBrowser\//, 'Samsung Internet'],
    [/Firefox\/|FxiOS\//, 'Firefox'],
    [/Chrome\/|CriOS\//, 'Chrome'],
    [/Safari\//, 'Safari'],
];
const SYSTEMS = [
    [/iPhone/, 'iPhone'],
    [/iPad/, 'iPad'],
    [/Android/, 'Android'],
    [/Windows/, 'Windows'],
    [/Mac OS X|Macintosh/, 'macOS'],
    [/CrOS/, 'ChromeOS'],
    [/Linux/, 'Linux'],
];

/** "Chrome · Windows" from a browser user agent; the raw string stays available as a tooltip. */
export function device(agent) {
    if (!agent) return { label: 'Tidak diketahui', title: '' };
    const browser = BROWSERS.find(([re]) => re.test(agent))?.[1],
        system = SYSTEMS.find(([re]) => re.test(agent))?.[1];
    const label = [browser, system].filter(Boolean).join(' · ') || (/curl|python|bot|http/i.test(agent) ? 'Aplikasi/otomatis' : 'Lainnya');
    return { label, title: agent };
}
