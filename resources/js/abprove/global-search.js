import { node } from './flow-dom';

/**
 * Global search (Ctrl K / "Cari"): features and pages of the role, staff, heads, units and divisions, grouped.
 * Everything is searched in the data the shell already loaded, so typing never waits for the server.
 * Each word of the query must appear in the label, its details or its keywords (case and accents ignored).
 */
const FEATURES = {
    common: [
        ['Dashboard', 'dashboard', {}, 'beranda ringkasan grafik'],
        ['Notifikasi', 'notifikasi', {}, 'pemberitahuan pesan'],
        ['Profil', 'profil', {}, 'akun foto email telepon'],
        ['Ubah kata sandi', 'profil', { panel: 'security' }, 'password sandi keamanan ganti'],
        ['Panduan', 'panduan', {}, 'bantuan cara tutorial faq'],
    ],
    ku: [
        ['Isi nilai', 'nilai', {}, 'penilaian input skor draft staf'],
        ['Pengajuan', 'pengajuan', {}, 'kirim ajukan status dikembalikan'],
        ['Riwayat penilaian', 'riwayat', {}, 'histori lalu'],
        ['KPI Unit', 'kpi', {}, 'indikator pola bobot'],
        ['Anggota Unit', 'tim', {}, 'staf tim daftar'],
    ],
    kd: [
        ['Persetujuan', 'persetujuan', {}, 'acc setujui kembalikan review'],
        ['Nilai Kepala Unit/Ruang', 'nilai-kepala', {}, 'penilaian kepala unit ruang'],
        ['KPI Divisi', 'kpi', {}, 'indikator pola bobot'],
        ['Tim Divisi', 'tim', {}, 'staf unit daftar'],
    ],
    hc: [
        ['Rekap Penilaian', 'rekap', {}, 'laporan export unduh excel hasil'],
        ['Perpanjangan tenggat', 'perpanjangan', {}, 'deadline batas waktu extension'],
        ['Data Staf', 'karyawan', {}, 'karyawan pegawai daftar staf'],
        ['Tambah staf', 'karyawan', { open: 'new' }, 'karyawan baru pegawai'],
        ['Impor staf', 'karyawan', { open: 'import' }, 'upload excel csv karyawan massal'],
        ['Mutasi staf massal', 'karyawan', { open: 'transfer' }, 'pindah unit karyawan'],
        ['Divisi', 'struktur', { tab: 'division' }, 'struktur organisasi kepala divisi'],
        ['Unit/Ruang', 'struktur', { tab: 'unit' }, 'struktur ruang kepala unit'],
        ['Jabatan', 'jabatan', {}, 'ketua unit pelaksana posisi'],
        ['Pola KPI', 'kpi', { screen: 'patterns' }, 'kpi template indikator master'],
        ['Impor pola KPI', 'kpi', { screen: 'import' }, 'upload excel master rsab kpi'],
        ['Terapkan pola', 'kpi', { screen: 'apply' }, 'tetapkan pola staf kepala kpi'],
        ['Cek bobot', 'kpi', { screen: 'matrix' }, 'bobot 100 persen kpi lengkap'],
        ['Periode penilaian', 'pengaturan', { screen: 'periods' }, 'jadwal buka tutup periode bulan'],
        ['Riwayat Aktivitas', 'aktivitas', {}, 'audit log jejak perubahan'],
    ],
};
const LIMIT = 6;
const fold = (value) =>
    String(value ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();

export function searchResults({ c, s, link, query }) {
    const words = fold(query).split(/\s+/).filter(Boolean),
        hit = (...parts) => {
            const text = fold(parts.join(' '));
            return words.every((w) => text.includes(w));
        };
    const groups = [];
    const add = (title, rows) => rows.length && groups.push({ title, rows: rows.slice(0, words.length ? LIMIT : 8), more: Math.max(0, rows.length - LIMIT) });
    const features = [...(FEATURES[c.role] || []), ...FEATURES.common]
        .filter(([label, page, , keywords]) => c.links[page] && (!words.length || hit(label, keywords)))
        .map(([label, page, extra]) => ({ label, detail: 'Fitur', href: link(page, extra) }));
    add('Fitur & halaman', dedupe(features));
    if (!words.length) return groups;

    const unit = (id) => s.unit?.(id),
        division = (id) => s.division?.(id),
        position = (id) => s.data.positions?.find((p) => p.id === id)?.name;
    // Staff: Super HC searches every staff member (also those starting later); heads search their own scope.
    if (c.role === 'hc') {
        const staff = (s.data.staff || [])
            .map((p) => {
                const placement = s.placement?.(p, s.cycleKey) || p.placements?.at(-1),
                    u = unit(placement?.unitId);
                return { p, u };
            })
            .filter(({ p, u }) => hit(p.name, p.nip, u?.name, position(p.positionId)))
            .map(({ p, u }) => ({
                label: p.name,
                detail: [p.nip, position(p.positionId), u ? u.name : 'Tanpa penempatan', p.active ? '' : 'Nonaktif'].filter(Boolean).join(' · '),
                href: link('karyawan', { q: p.nip || p.name }),
            }));
        add('Staf', staff);
        const heads = (s.data.accounts || [])
            .filter((a) => ['ku', 'kd'].includes(a.role) && a.active)
            .map((a) => {
                const area = a.role === 'ku' ? s.data.units.find((u) => u.headId === a.id && u.active) : s.data.divisions.find((d) => d.headId === a.id && d.active);
                return { a, area };
            })
            .filter(({ a, area }) => hit(a.name, a.nip, area?.name, a.role === 'ku' ? 'kepala unit ruang' : 'kepala divisi'))
            .map(({ a, area }) => ({
                label: a.name,
                detail: [a.role === 'ku' ? 'Kepala Unit/Ruang' : 'Kepala Divisi', area?.name || 'Belum memimpin area'].join(' · '),
                href: link('struktur', { tab: a.role === 'ku' ? 'unit' : 'division', q: area?.name || '' }),
            }));
        add('Kepala', heads);
    } else {
        const people = (s.people?.() || []).filter((p) => hit(p.name, p.nip, p.unitName, p.job));
        add(
            'Staf & kepala',
            people.map((p) => ({
                label: p.name,
                detail: [p.nip, p.job, p.unitName].filter(Boolean).join(' · '),
                href: link(c.role === 'ku' ? 'nilai' : p.type === 'unit_head' ? 'nilai-kepala' : 'persetujuan', { person: p.id }),
            })),
        );
    }
    const units = (s.data.units || [])
        .filter((u) => u.active && hit(u.name, u.code, division(u.divisionId)?.name))
        .map((u) => ({
            label: u.name,
            detail: ['Unit/Ruang', division(u.divisionId)?.name, s.account?.(u.headId)?.name].filter(Boolean).join(' · '),
            href: c.role === 'hc' ? link('struktur', { tab: 'unit', q: u.name }) : link('tim', { unit: u.id }),
        }));
    add('Unit/Ruang', units);
    if (c.role === 'hc') {
        const divisions = (s.data.divisions || [])
            .filter((d) => d.active && hit(d.name, d.code))
            .map((d) => ({
                label: d.name,
                detail: ['Divisi', s.account?.(d.headId)?.name].filter(Boolean).join(' · '),
                href: link('struktur', { tab: 'division', q: d.name }),
            }));
        add('Divisi', divisions);
    }
    return groups;
}

const dedupe = (rows) => rows.filter((r, i) => rows.findIndex((x) => x.label === r.label) === i);

/** Renders the grouped results; the first link is the one Enter opens. */
export function renderSearch(host, groups, query) {
    host.replaceChildren();
    if (!groups.length) {
        host.append(node('p', query.trim() ? `Tidak ada hasil untuk “${query.trim()}”.` : 'Ketik nama, NIP, unit atau fitur.', 'empty'));
        return;
    }
    for (const group of groups) {
        const section = node('section', null, 'mb-3'),
            list = node('div', null, 'space-y-0.5');
        section.append(node('h3', group.title, 'px-3 pb-1 text-[11px] font-semibold tracking-[0.08em] text-muted uppercase'));
        for (const row of group.rows) {
            const a = node('a', null, 'menu-item flex-col! items-start! gap-0!');
            a.href = row.href;
            a.dataset.searchResult = '';
            a.append(node('span', row.label, 'font-medium'), node('small', row.detail, 'text-xs text-muted'));
            list.append(a);
        }
        section.append(list);
        if (group.more) section.append(node('p', `+${group.more} hasil lain. Ketik lebih spesifik.`, 'px-3 pt-1 text-xs text-muted'));
        host.append(section);
    }
}
