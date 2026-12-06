import { $, confirm, open, toast } from '../abprove/ui';
import { node, status, field, initials } from '../abprove/flow-dom';
import { remoteTable } from './remote-table';
import { ROLE_LABELS, when } from './labels';
import { validateAccount, watchAccount, serverErrors, clearAccountErrors } from './account-rules';

const ROLE_HINTS = {
    admin: 'Admin mengelola akun, membaca seluruh log dan mengirim pengingat email. Akses aktif setelah disimpan.',
    super_hc:
        'Super HC mengelola struktur, staf, KPI dan periode. Akses aktif setelah disimpan.',
    kepala_divisi:
        'Akun bisa masuk setelah Super HC menunjuknya sebagai Kepala Divisi di menu Struktur & Staf.',
    kepala_unit:
        'Untuk kepala unit maupun kepala ruang rawat inap. Akun bisa masuk setelah Super HC menunjuknya sebagai kepala unit/ruang di menu Struktur & Staf.',
};

/** "Unit Laboratorium"; an area already named "Ruang …", "Unit …" or "Divisi …" is shown as named. */
const withPrefix = (prefix, area) =>
    /^(unit|ruang|divisi)\b/i.test(area) ? area : `${prefix} ${area}`;

export function initAccounts(config) {
    const root = $('[data-admin-accounts]');
    const { api } = config;
    const form = $('#account-form');
    watchAccount(form);
    const resetForm = $('#password-reset-form');
    const rows = new Map();

    const table = remoteTable({
        api,
        root,
        endpoint: '/data/accounts',
        key: 'admin-accounts',
        columns: 7,
        emptyText: 'Belum ada akun yang cocok dengan filter.',
        renderRow: renderAccount,
        onLoaded: (result) => {
            $('[data-account-stats]').textContent = `${result.meta.total} akun`;
        },
    });

    function renderAccount(account) {
        rows.set(String(account.id), account);
        const tr = node('tr');
        const identity = node('td');
        const person = node('div', null, 'reference-person');
        const copy = node('div');
        copy.append(
            node('strong', account.name),
            node('small', account.loginNip || '-'),
        );
        person.append(node('span', initials(account.name), 'avatar'), copy);
        identity.append(person);
        const area = account.unitName || account.divisionName;
        const global = ['admin', 'super_hc'].includes(account.roleKey);
        const access = global
            ? 'Seluruh organisasi'
            : area
              ? withPrefix(
                    account.roleKey === 'kepala_unit' ? 'Unit' : 'Divisi',
                    area,
                )
              : 'Belum ditugaskan';
        const stateCell = node('td');
        const badge = node('span');
        status(
            badge,
            account.isActive ? 'Aktif' : 'Belum',
            account.isActive ? 'Aktif' : 'Nonaktif',
        );
        stateCell.append(badge);
        const actions = node('td', null, 'numeric');
        const wrap = node('div', null, 'admin-row-actions');
        for (const [action, label] of [
            ['edit', 'Ubah'],
            ['reset', 'Sandi'],
            ['toggle', account.isActive ? 'Nonaktifkan' : 'Aktifkan'],
            ['delete', 'Hapus'],
        ]) {
            const button = node(
                'button',
                label,
                action === 'delete'
                    ? 'v2-row-action admin-action-danger'
                    : 'link v2-row-action',
            );
            button.type = 'button';
            button.dataset.accountAction = action;
            button.dataset.id = account.id;
            if (action === 'delete')
                button.setAttribute('aria-label', `Hapus akun ${account.name}`);
            wrap.append(button);
        }
        actions.append(wrap);
        tr.append(
            identity,
            node('td', account.email || '-', 'admin-email'),
            node(
                'td',
                ROLE_LABELS[account.roleKey] || account.roleKey,
                'admin-role',
            ),
            node('td', access, area || global ? '' : 'text-muted'),
            node(
                'td',
                account.lastLoginAt
                    ? when(account.lastLoginAt)
                    : 'Belum pernah',
                account.lastLoginAt ? 'admin-time' : 'admin-time text-muted',
            ),
            stateCell,
            actions,
        );
        return tr;
    }

    function fill(account) {
        form.reset();
        $('[data-form-error]', form).hidden = true;
        clearAccountErrors(form);
        field(form, 'id').value = account?.id ?? '';
        field(form, 'name').value = account?.name ?? '';
        field(form, 'login_nip').value = account?.loginNip ?? '';
        field(form, 'email').value = account?.email ?? '';
        field(form, 'role_key').value = account?.roleKey ?? 'kepala_unit';
        field(form, 'is_active').checked = account ? !!account.isActive : true;
        $('[data-password-field]', form).hidden = !!account;
        field(form, 'password').required = !account;
        $('#account-form-dialog-title').textContent = account
            ? 'Ubah akun'
            : 'Tambah akun';
        hint();
        open('account-form-dialog');
    }
    const hint = () => {
        $('[data-role-hint]', form).textContent =
            ROLE_HINTS[field(form, 'role_key').value];
    };
    field(form, 'role_key').addEventListener('change', hint);

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        $('[data-form-error]', form).hidden = true;
        // Name, NIP and email get a message under the field; the password keeps its own checklist.
        if (!validateAccount(form) || !form.reportValidity()) return;
        const id = field(form, 'id').value;
        const payload = {
            name: field(form, 'name').value.trim(),
            login_nip: field(form, 'login_nip').value.trim(),
            email: field(form, 'email').value.trim(),
            role_key: field(form, 'role_key').value,
            is_active: field(form, 'is_active').checked,
        };
        if (!id) payload.password = field(form, 'password').value;
        api.perform(form, async () => {
            try {
                await api.request(
                    id ? `/accounts/${id}` : '/accounts',
                    id ? 'PATCH' : 'POST',
                    payload,
                );
            } catch (e) {
                // Field errors from the server (e.g. NIP or email already used) go under their fields too.
                if (serverErrors(form, e.details?.errors))
                    throw new Error('Periksa kembali isian yang ditandai merah.');
                throw e;
            }
            form.closest('dialog').close();
            toast(id ? 'Akun diperbarui.' : 'Akun dibuat.');
            await table.reload();
        });
    });

    resetForm.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!resetForm.reportValidity()) return;
        const id = field(resetForm, 'id').value;
        api.perform(resetForm, async () => {
            await api.request(`/accounts/${id}`, 'PATCH', {
                password: field(resetForm, 'password').value,
            });
            resetForm.closest('dialog').close();
            toast('Kata sandi diatur ulang. Sesi akun tersebut diakhiri.');
        });
    });

    $('[data-account-new]').addEventListener('click', () => fill(null));
    root.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-account-action]');
        if (!button) return;
        const account = rows.get(button.dataset.id);
        const action = button.dataset.accountAction;
        if (action === 'edit') return fill(account);
        if (action === 'reset') {
            resetForm.reset();
            $('[data-form-error]', resetForm).hidden = true;
            field(resetForm, 'id').value = account.id;
            $('[data-reset-name]', resetForm).textContent =
                `${account.name} · ${account.email}`;
            return open('password-reset-dialog');
        }
        if (action === 'toggle') {
            const ok = await confirm(
                account.isActive
                    ? `Nonaktifkan ${account.name}? Akun tidak dapat masuk dan sesi aktifnya diakhiri.`
                    : `Aktifkan kembali ${account.name}?`,
                { label: account.isActive ? 'Nonaktifkan' : 'Aktifkan' },
            );
            if (!ok) return;
            return api.perform(null, async () => {
                await api.request(`/accounts/${account.id}`, 'PATCH', {
                    is_active: !account.isActive,
                });
                toast(
                    account.isActive
                        ? 'Akun dinonaktifkan.'
                        : 'Akun diaktifkan.',
                );
                await table.reload();
            });
        }
        if (action === 'delete') {
            const ok = await confirm(
                `Hapus akun ${account.name}? Penghapusan hanya untuk akun yang belum pernah dipakai; akun berhistori cukup dinonaktifkan.`,
                { label: 'Hapus akun' },
            );
            if (!ok) return;
            return api.perform(null, async () => {
                await api.request(`/accounts/${account.id}`, 'DELETE', {});
                toast('Akun dihapus.');
                await table.reload();
            });
        }
    });

    table.load();
}
