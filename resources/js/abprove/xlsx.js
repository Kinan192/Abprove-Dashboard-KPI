const RS = 'RS Awal Bros Botania';
export const XL = (() => {
    const CRC = (() => {
        const t = new Uint32Array(256);
        for (let n = 0; n < 256; n++) {
            let c = n;
            for (let k = 0; k < 8; k++)
                c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
            t[n] = c >>> 0;
        }
        return t;
    })();
    const crc32 = (b) => {
        let c = 0xffffffff;
        for (let k = 0; k < b.length; k++)
            c = CRC[(c ^ b[k]) & 255] ^ (c >>> 8);
        return (c ^ 0xffffffff) >>> 0;
    };
    const enc = new TextEncoder();
    function zip(files) {
        const d = new Date(),
            dt =
                ((d.getHours() << 11) |
                    (d.getMinutes() << 5) |
                    (d.getSeconds() >> 1)) &
                0xffff,
            dd =
                (((d.getFullYear() - 1980) << 9) |
                    ((d.getMonth() + 1) << 5) |
                    d.getDate()) &
                0xffff;
        const parts = [],
            cen = [];
        let off = 0;
        files.forEach(([name, txt]) => {
            const nb = enc.encode(name),
                data = enc.encode(txt),
                c = crc32(data);
            const h = new DataView(new ArrayBuffer(30));
            h.setUint32(0, 0x04034b50, true);
            h.setUint16(4, 20, true);
            h.setUint16(6, 0x0800, true);
            h.setUint16(8, 0, true);
            h.setUint16(10, dt, true);
            h.setUint16(12, dd, true);
            h.setUint32(14, c, true);
            h.setUint32(18, data.length, true);
            h.setUint32(22, data.length, true);
            h.setUint16(26, nb.length, true);
            h.setUint16(28, 0, true);
            parts.push(new Uint8Array(h.buffer), nb, data);
            const z = new DataView(new ArrayBuffer(46));
            z.setUint32(0, 0x02014b50, true);
            z.setUint16(4, 20, true);
            z.setUint16(6, 20, true);
            z.setUint16(8, 0x0800, true);
            z.setUint16(10, 0, true);
            z.setUint16(12, dt, true);
            z.setUint16(14, dd, true);
            z.setUint32(16, c, true);
            z.setUint32(20, data.length, true);
            z.setUint32(24, data.length, true);
            z.setUint16(28, nb.length, true);
            z.setUint32(42, off, true);
            cen.push(new Uint8Array(z.buffer), nb);
            off += 30 + nb.length + data.length;
        });
        const cs = cen.reduce((a, b) => a + b.length, 0),
            e = new DataView(new ArrayBuffer(22));
        e.setUint32(0, 0x06054b50, true);
        e.setUint16(8, files.length, true);
        e.setUint16(10, files.length, true);
        e.setUint32(12, cs, true);
        e.setUint32(16, off, true);
        const all = [...parts, ...cen, new Uint8Array(e.buffer)],
            out = new Uint8Array(all.reduce((a, b) => a + b.length, 0));
        let p = 0;
        all.forEach((b) => {
            out.set(b, p);
            p += b.length;
        });
        return out;
    }
    const x = (s) =>
        String(s ?? '')
            .replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g, '')
            .replace(
                /[&<>"]/g,
                (c) =>
                    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[
                        c
                    ],
            );
    const col = (n) => {
        let s = '';
        n++;
        while (n) {
            const r = (n - 1) % 26;
            s = String.fromCharCode(65 + r) + s;
            n = Math.floor((n - 1) / 26);
        }
        return s;
    };
    /*
     * Cell styles (cellXfs index), in the app palette (resources/css/app.css @theme): teal rail header,
     * hairline grid in the line colour, accent-soft totals, warning-soft input cells. Body rows under a
     * header are banded automatically (BAND maps a style to its banded twin).
     */
    const ST = {
        def: 0,
        title: 1,
        muted: 2,
        head: 3,
        txt: 4,
        num: 5,
        pct: 6,
        totL: 7,
        totV: 8,
        totT: 9,
        stat: 10,
        dec: 11,
        lbl: 12,
        fill: 13,
        txtC: 14,
        headL: 15,
        totP: 16,
        /** Text number format (@): typed values such as NIP keep leading zeros. */
        text: 17,
    };
    const C = {
        ink: 'FF0F1A1C',
        muted: 'FF5C6B6E',
        deep: 'FF0D545C',
        rail: 'FF0B5F68',
        primary: 'FF07818E',
        line: 'FFE2E9EA',
        band: 'FFF4F7F7',
        total: 'FFE6FAFB',
        input: 'FFFDF3E2',
    };
    const font = (size, color, extra = '') => `<font>${extra}<sz val="${size}"/><color rgb="${color}"/><name val="Calibri"/><family val="2"/></font>`;
    const fill = (color) => `<fill><patternFill patternType="solid"><fgColor rgb="${color}"/><bgColor indexed="64"/></patternFill></fill>`;
    const side = (name, color, style = 'thin') => `<${name} style="${style}"><color rgb="${color}"/></${name}>`;
    const box = (color, top = side('top', color)) => `<border>${side('left', color)}${side('right', color)}${top}${side('bottom', color)}<diagonal/></border>`;
    const FONTS = [
        font(11, C.ink), // 0 body
        font(16, C.deep, '<b/>'), // 1 title
        font(10, C.muted), // 2 muted note
        font(11, 'FFFFFFFF', '<b/>'), // 3 header
        font(11, C.ink, '<b/>'), // 4 bold
        font(10, C.muted, '<i/>'), // 5 status placeholder
        font(10.5, C.muted, '<b/>'), // 6 label
    ];
    const FILLS = ['<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>', fill(C.rail), fill(C.total), fill(C.input), fill(C.band)];
    const BORDERS = ['<border><left/><right/><top/><bottom/><diagonal/></border>', box(C.line), box(C.rail), box(C.line, side('top', C.primary, 'medium'))];
    const al = (h, wrap = false) => `<alignment${h ? ` horizontal="${h}"` : ''} vertical="center"${wrap ? ' wrapText="1"' : ''}${h === 'left' ? ' indent="1"' : ''}/>`;
    /** [numFmt, font, fill, border, alignment] per ST index. */
    const XF = [
        [0, 0, 0, 0, ''],
        [0, 1, 0, 0, al(null)],
        [0, 2, 0, 0, al(null)],
        [0, 3, 2, 2, al('center', true)],
        [0, 0, 0, 1, al('left', true)],
        [1, 0, 0, 1, al('center')],
        [9, 0, 0, 1, al('center')],
        [0, 4, 3, 3, al('left')],
        [2, 4, 3, 3, al('center')],
        [0, 4, 3, 3, al('center', true)],
        [0, 5, 0, 1, al('center', true)],
        [2, 0, 0, 1, al('center')],
        [0, 6, 0, 0, al(null)],
        [1, 0, 4, 1, al('center')],
        [0, 0, 0, 1, al('center', true)],
        [0, 3, 2, 2, al('left', true)],
        [9, 4, 3, 3, al('center')],
        [49, 0, 0, 1, al('left')],
    ];
    /** Banded twin (same look on the band fill) of each body style. */
    const BAND = {};
    [ST.txt, ST.num, ST.pct, ST.stat, ST.dec, ST.txtC, ST.text].forEach((k) => {
        BAND[k] = XF.length;
        XF.push([XF[k][0], XF[k][1], 5, XF[k][3], XF[k][4]]);
    });
    const HEAD = new Set([ST.head, ST.headL]),
        TOTAL = new Set([ST.totL, ST.totV, ST.totT, ST.totP]);
    const styles = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="${FONTS.length}">${FONTS.join('')}</fonts>
<fills count="${FILLS.length}">${FILLS.join('')}</fills>
<borders count="${BORDERS.length}">${BORDERS.join('')}</borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="${XF.length}">${XF.map(([n, f, fi, b, a]) => `<xf numFmtId="${n}" fontId="${f}" fillId="${fi}" borderId="${b}" xfId="0"${n ? ' applyNumberFormat="1"' : ''} applyFont="1"${fi ? ' applyFill="1"' : ''}${b ? ' applyBorder="1"' : ''}${a ? ` applyAlignment="1">${a}</xf>` : '/>'}`).join('')}</cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>`;
    const styleOf = (c) => (c != null && typeof c === 'object' ? c.s : undefined);
    /**
     * Layout of a sheet: the header row (first row whose cells all use a header style) and the body rows
     * under it, up to the first empty or totals row.
     */
    function layout(sh) {
        const head = sh.rows.findIndex((r) => r && r.some((c) => HEAD.has(styleOf(c))) && r.every((c) => c == null || HEAD.has(styleOf(c))));
        if (head < 0) return null;
        let end = head;
        for (let i = head + 1; i < sh.rows.length; i++) {
            const r = sh.rows[i];
            if (!r || !r.length || r.some((c) => TOTAL.has(styleOf(c)))) break;
            end = i;
        }
        return { head, end, width: sh.rows[head].length };
    }
    // cell: {v, s, f}  v: number|string|null, f: formula (tanpa "=")
    function cellXml(ref, c) {
        if (c == null) return '';
        if (typeof c !== 'object') c = { v: c };
        const s = c.s ? ` s="${c.s}"` : '';
        if (c.f != null) {
            if (typeof c.v === 'number')
                return `<c r="${ref}"${s}><f>${x(c.f)}</f><v>${c.v}</v></c>`;
            return `<c r="${ref}"${s} t="str"><f>${x(c.f)}</f><v>${x(c.v ?? '')}</v></c>`;
        }
        if (c.v == null || c.v === '') return c.s ? `<c r="${ref}"${s}/>` : '';
        if (typeof c.v === 'number')
            return `<c r="${ref}"${s}><v>${c.v}</v></c>`;
        return `<c r="${ref}"${s} t="inlineStr"><is><t xml:space="preserve">${x(c.v)}</t></is></c>`;
    }
    /**
     * Cell validations, each `{ ref: 'C2:C501', prompt?: [title, text], error?: [title, text], strict? }`:
     *  - drop-down: `list` is a range ('Jabatan!$A$2:$A$700') or an array of short values (['naik', 'turun']);
     *  - number: `number: 'decimal' | 'whole'` with `min`/`max`.
     * Values outside the rule only warn, so a code added later to a source sheet can still be typed; `strict`
     * rejects them (fixed choices such as Arah).
     */
    function validations(list) {
        if (!list || !list.length) return '';
        // Without list or number the validation only shows its prompt (input hint).
        const rule = (v) => (v.number ? `type="${v.number}" operator="between" ` : v.list ? 'type="list" ' : '');
        const formulas = (v) =>
            v.number
                ? `<formula1>${v.min ?? 0}</formula1><formula2>${v.max ?? 999999999}</formula2>`
                : v.list
                  ? `<formula1>${x(Array.isArray(v.list) ? `"${v.list.join(',')}"` : v.list)}</formula1>`
                  : '';
        const error = (v) =>
            v.error ||
            (v.number
                ? ['Angka di luar batas', `Isi angka ${v.min ?? 0}–${v.max ?? ''}.`]
                : ['Isian tidak ada di daftar', v.strict ? 'Pilih salah satu isian dari daftar.' : 'Pilih dari daftar, atau tambahkan dulu isiannya di sheet sumber.']);
        return `<dataValidations count="${list.length}">${list
            .map((v) => {
                const [errorTitle, errorText] = error(v);
                return `<dataValidation ${rule(v)}allowBlank="1" showInputMessage="${v.prompt ? 1 : 0}" showErrorMessage="1" errorStyle="${v.strict ? 'stop' : 'warning'}" errorTitle="${x(errorTitle)}" error="${x(errorText)}" ${v.prompt ? `promptTitle="${x(v.prompt[0].slice(0, 32))}" prompt="${x(v.prompt[1].slice(0, 255))}" ` : ''}sqref="${v.ref}">${formulas(v)}</dataValidation>`;
            })
            .join('')}</dataValidations>`;
    }
    const FOOTER = `&amp;L&amp;8&amp;K5C6B6EABiva · KPI Kinerja · ${x(RS)}&amp;R&amp;8&amp;K5C6B6EHalaman &amp;P dari &amp;N`;
    const quote = (name) => `'${name.replace(/'/g, "''")}'`;
    /** Banded body rows, taller title/header rows, filter on the header (sh.filter) and print titles. */
    function sheetXml(sh, first) {
        const lay = (sh.layout = layout(sh));
        const rows = sh.rows
            .map((r, ri) => {
                if (!r) return '';
                const body = lay && ri > lay.head && ri <= lay.end,
                    banded = body && (ri - lay.head) % 2 === 0;
                const h = (sh.heights && sh.heights[ri]) || (lay && ri === lay.head ? 30 : r.some((c) => styleOf(c) === ST.title) ? 24 : 0);
                const source = body && r.length < lay.width ? [...r, ...Array(lay.width - r.length).fill(null)] : r;
                const cells = source.map((c, ci) => {
                    // Unstyled body cells get the grid style of their value; every other body row is banded.
                    if (body) {
                        const cell = c != null && typeof c === 'object' ? { ...c } : { v: c };
                        if (cell.s == null) cell.s = typeof cell.v === 'number' ? (Number.isInteger(cell.v) ? ST.num : ST.dec) : ST.txt;
                        if (banded && BAND[cell.s] != null) cell.s = BAND[cell.s];
                        c = cell;
                    }
                    return cellXml(col(ci) + (ri + 1), c);
                });
                return `<row r="${ri + 1}"${h ? ` ht="${h}" customHeight="1"` : ''}>${cells.join('')}</row>`;
            })
            .join('');
        const fz = sh.freeze
            ? `<pane xSplit="${sh.freeze[0]}" ySplit="${sh.freeze[1]}" topLeftCell="${col(sh.freeze[0]) + (sh.freeze[1] + 1)}" activePane="bottomRight" state="frozen"/><selection pane="bottomRight"/>`
            : '';
        sh.filterRef = sh.filter && lay && lay.end > lay.head ? `$A$${lay.head + 1}:$${col(lay.width - 1)}$${lay.end + 1}` : null;
        const filter = sh.filterRef ? `<autoFilter ref="${sh.filterRef.replace(/\$/g, '')}"/>` : '';
        return `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheetPr><tabColor rgb="${first ? C.primary : C.line}"/><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0" zoomScale="100"${first ? ' tabSelected="1"' : ''} showGridLines="0">${fz}</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols>${sh.cols.map((w, k) => `<col min="${k + 1}" max="${k + 1}" width="${w}" customWidth="1"/>`).join('')}</cols><sheetData>${rows}</sheetData>${filter}${sh.merges && sh.merges.length ? `<mergeCells count="${sh.merges.length}">${sh.merges.map((m) => `<mergeCell ref="${m}"/>`).join('')}</mergeCells>` : ''}${validations(sh.validations)}<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/><headerFooter><oddFooter>${FOOTER}</oddFooter></headerFooter></worksheet>`;
    }
    /** Workbook-level names: the filter range and the header row repeated on every printed page. */
    function definedNames(sheets) {
        const names = sheets.flatMap((sh, k) => [
            ...(sh.filterRef ? [`<definedName name="_xlnm._FilterDatabase" localSheetId="${k}" hidden="1">${x(quote(sh.name))}!${sh.filterRef}</definedName>`] : []),
            ...(sh.freeze && sh.layout ? [`<definedName name="_xlnm.Print_Titles" localSheetId="${k}">${x(quote(sh.name))}!$${sh.layout.head + 1}:$${sh.layout.head + 1}</definedName>`] : []),
        ]);
        return names.length ? `<definedNames>${names.join('')}</definedNames>` : '';
    }
    /** `title` is the document property; it defaults to a neutral name instead of a fixed year. */
    function build(sheets, { title = 'Penilaian KPI' } = {}) {
        const used = new Set();
        sheets.forEach((sh) => {
            let n =
                String(sh.name)
                    .replace(/[\[\]:*?\/\\]/g, ' ')
                    .replace(/^'+|'+$/g, '')
                    .trim()
                    .slice(0, 31) || 'Sheet';
            let b = n,
                k = 2;
            while (used.has(n.toLowerCase())) {
                const suf = ' (' + k++ + ')';
                n = b.slice(0, 31 - suf.length) + suf;
            }
            used.add(n.toLowerCase());
            sh.name = n;
        });
        // Worksheets first: their layout feeds the workbook's defined names.
        const worksheets = sheets.map((s, k) => [`xl/worksheets/sheet${k + 1}.xml`, sheetXml(s, k === 0)]);
        const files = [
            [
                '[Content_Types].xml',
                `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>${sheets.map((s, k) => `<Override PartName="/xl/worksheets/sheet${k + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`).join('')}<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>`,
            ],
            [
                '_rels/.rels',
                `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>`,
            ],
            [
                'docProps/core.xml',
                `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>${x(title)}</dc:title><dc:creator>ABiva · KPI Kinerja ${x(RS)}</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">${new Date().toISOString().slice(0, 19)}Z</dcterms:created></cp:coreProperties>`,
            ],
            [
                'xl/workbook.xml',
                `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView activeTab="0"/></bookViews><sheets>${sheets.map((s, k) => `<sheet name="${x(s.name)}" sheetId="${k + 1}" r:id="rId${k + 1}"/>`).join('')}</sheets>${definedNames(sheets)}<calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>`,
            ],
            [
                'xl/_rels/workbook.xml.rels',
                `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">${sheets.map((s, k) => `<Relationship Id="rId${k + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet${k + 1}.xml"/>`).join('')}<Relationship Id="rId${sheets.length + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>`,
            ],
            ['xl/styles.xml', styles],
            ...worksheets,
        ];
        return zip(files);
    }
    return { build, col, ST };
})();
