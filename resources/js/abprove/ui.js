export const $ = (selector, root = document) => root.querySelector(selector);
export const $$ = (selector, root = document) => [
    ...root.querySelectorAll(selector),
];
export const number = (value) =>
    value == null
        ? '-'
        : Number(value).toLocaleString('id-ID', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          });
export function toast(message, error = false) {
    const item = document.createElement('div');
    item.className = `toast ${error ? 'toast-error' : ''}`;
    item.textContent = message;
    item.setAttribute('role', error ? 'alert' : 'status');
    $('#toast-stack')?.append(item);
    setTimeout(() => item.remove(), 6000);
}
export function open(id) {
    const dialog = document.getElementById(id);
    if (dialog && !dialog.open) dialog.showModal();
    return dialog;
}
export function close(id) {
    document.getElementById(id)?.close();
}
export function confirm(
    message,
    { reason = false, label = 'Konfirmasi' } = {},
) {
    const dialog = $('#confirm-dialog');
    if (!dialog) return Promise.resolve(false);
    $('[data-confirm-message]', dialog).textContent = message;
    $('[data-confirm-reason-wrap]', dialog).hidden = !reason;
    $('[data-confirm-reason]', dialog).value = '';
    $('[data-confirm-error]', dialog).hidden = true;
    const submit = $('[data-action="confirm-submit"]', dialog);
    submit.textContent = label;
    return new Promise((resolve) => {
        function click() {
            const text = $('[data-confirm-reason]', dialog).value.trim();
            if (reason && !text) {
                const error = $('[data-confirm-error]', dialog);
                error.textContent = 'Alasan pengembalian wajib diisi.';
                error.hidden = false;
                $('[data-confirm-reason]', dialog).focus();
                return;
            }
            submit.removeEventListener('click', click);
            dialog.close('confirmed');
            resolve(reason ? text : true);
        }
        submit.addEventListener('click', click);
        dialog.addEventListener(
            'close',
            () => {
                submit.removeEventListener('click', click);
                if (dialog.returnValue !== 'confirmed') resolve(false);
            },
            { once: true },
        );
        dialog.returnValue = '';
        open('confirm-dialog');
    });
}
export function initUI() {
    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-dialog-open]');
        if (opener) {
            if (opener.dataset.exportPerson) {
                const select = $('[data-export-scope]');
                if (select) {
                    select.value = `person:${opener.dataset.exportPerson}`;
                    select.dispatchEvent(new Event('change'));
                }
            }
            const parent = opener.closest('dialog');
            if (parent && parent.id !== opener.dataset.dialogOpen)
                parent.close();
            open(opener.dataset.dialogOpen);
        }
        if (event.target.closest('[data-dialog-close]'))
            event.target.closest('dialog')?.close();
        const toggle = event.target.closest('[data-password-toggle]');
        if (toggle) {
            const field = document.getElementById(
                toggle.dataset.passwordToggle,
            );
            field.type = field.type === 'password' ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(field.type === 'text'));
            toggle.setAttribute(
                'aria-label',
                field.type === 'password'
                    ? 'Tampilkan kata sandi'
                    : 'Sembunyikan kata sandi',
            );
        }
        const theme = event.target.closest('[data-theme-choice]');
        if (theme) {
            let choice = theme.dataset.themeChoice;
            // The collapsed desktop rail shows only the current theme: clicking it moves to the next one.
            const cycle =
                document.body.classList.contains('nav-collapsed') &&
                !matchMedia(MOBILE_NAV).matches &&
                theme.classList.contains('active');
            if (cycle) {
                const choices = $$('[data-theme-choice]', theme.parentElement).map((b) => b.dataset.themeChoice);
                choice = choices[(choices.indexOf(choice) + 1) % choices.length];
            }
            try {
                localStorage.setItem(THEME_KEY, choice);
            } catch {}
            applyTheme(choice);
            if (cycle) $(`[data-theme-choice="${choice}"]`, theme.parentElement)?.focus();
        }
        const action = event.target.closest('[data-action]')?.dataset.action;
        if (['sidebar-toggle', 'sidebar-close'].includes(action)) {
            const className = matchMedia(MOBILE_NAV).matches
                ? 'nav-open'
                : 'nav-collapsed';
            if (action === 'sidebar-close')
                document.body.classList.remove(className);
            else document.body.classList.toggle(className);
            // The desktop rail choice survives page loads (applied before first paint in layouts/base).
            if (className === 'nav-collapsed')
                try {
                    localStorage.setItem(
                        SIDEBAR_KEY,
                        document.body.classList.contains('nav-collapsed')
                            ? 'collapsed'
                            : 'expanded',
                    );
                } catch {}
            syncSidebar();
            if (document.body.classList.contains('nav-open'))
                $('#sidebar a').focus();
        }
        if (action === 'logout') {
            $('#logout-form')?.requestSubmit();
        }
        if (action === 'read-all') {
            $$('[data-notification-count]').forEach((e) => (e.hidden = true));
            toast('Notifikasi contoh ditandai sudah dibaca.');
        }
        const period = event.target.closest('[data-period]');
        if (period) {
            const url = new URL(location.href);
            url.searchParams.set('month', period.dataset.period);
            location.assign(url);
        }
    });
    $$('dialog').forEach((dialog) =>
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                const r = dialog.getBoundingClientRect();
                if (
                    event.clientX < r.left ||
                    event.clientX > r.right ||
                    event.clientY < r.top ||
                    event.clientY > r.bottom
                )
                    dialog.close();
            }
        }),
    );
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const dialog =
                document.activeElement?.closest('dialog[open]') ||
                $$('dialog[open]').at(-1);
            if (dialog) {
                event.preventDefault();
                dialog.close();
                return;
            }
        }
        if (
            (event.ctrlKey || event.metaKey) &&
            event.key.toLowerCase() === 'k' &&
            $('#search-dialog')
        ) {
            event.preventDefault();
            open('search-dialog');
        }
        if (
            event.key === 'Escape' &&
            document.body.classList.contains('nav-open')
        ) {
            document.body.classList.remove('nav-open');
            syncSidebar();
            $$('[data-action="sidebar-toggle"]')
                .find((button) => button.getClientRects().length)
                ?.focus();
        }
        if (
            event.key === 'Tab' &&
            document.body.classList.contains('nav-open')
        ) {
            const links = $$('a,button', $('#sidebar'));
            if (event.shiftKey && document.activeElement === links[0]) {
                event.preventDefault();
                links.at(-1).focus();
            } else if (
                !event.shiftKey &&
                document.activeElement === links.at(-1)
            ) {
                event.preventDefault();
                links[0].focus();
            }
        }
    });
    $('[data-global-search]')?.addEventListener('input', (event) => {
        const q = event.target.value.toLowerCase();
        const results = $$('[data-search-result]');
        results.forEach(
            (e) => (e.hidden = !e.textContent.toLowerCase().includes(q)),
        );
        $('[data-search-empty]').hidden = results.some((e) => !e.hidden);
    });
    window.addEventListener('storage-error', () =>
        toast(
            'Penyimpanan browser penuh. Perubahan hanya bertahan selama halaman ini terbuka.',
            true,
        ),
    );
    matchMedia(MOBILE_NAV).addEventListener('change', () => {
        document.body.classList.remove('nav-open');
        syncSidebar();
    });
    matchMedia(DARK_SCHEME).addEventListener('change', () => {
        if (document.documentElement.dataset.themeMode === 'system')
            applyTheme('system');
    });
    syncSidebar();
    applyTheme(document.documentElement.dataset.themeMode);
}
const MOBILE_NAV = '(max-width:900px)';
const THEME_KEY = 'abprove-theme';
const SIDEBAR_KEY = 'abprove-sidebar';
const THEME_MODES = ['system', 'light', 'dark'];
const DARK_SCHEME = '(prefers-color-scheme: dark)';
/** Mirrors the drawer (mobile) or rail (desktop) state onto every toggle. */
function syncSidebar() {
    if (!$('#sidebar')) return;
    const mobile = matchMedia(MOBILE_NAV).matches,
        open = mobile && document.body.classList.contains('nav-open'),
        expanded = mobile
            ? open
            : !document.body.classList.contains('nav-collapsed');
    $('#sidebar-scrim').hidden = !open;
    $('#app-main').inert = open;
    $$('[data-action="sidebar-toggle"]').forEach((button) =>
        button.setAttribute('aria-expanded', String(expanded)),
    );
}
/**
 * Stores the chosen mode (system/light/dark) on data-theme-mode and resolves
 * data-theme to light/dark, which every stylesheet and chart observer reads.
 */
function applyTheme(mode) {
    const root = document.documentElement,
        preference = THEME_MODES.includes(mode) ? mode : 'light',
        resolved =
            preference === 'system'
                ? matchMedia(DARK_SCHEME).matches
                    ? 'dark'
                    : 'light'
                : preference;
    root.dataset.themeMode = preference;
    if (root.dataset.theme !== resolved) root.dataset.theme = resolved;
    $$('[data-theme-choice]').forEach((button) => {
        const selected = button.dataset.themeChoice === preference;
        button.classList.toggle('active', selected);
        button.setAttribute('aria-pressed', String(selected));
    });
}

/* Busy feedback: the button the user just pressed shows a spinner while the requests it started are running. */
let pressed = null,
    pressedAt = 0;
const busyButtons = new Set();
document.addEventListener(
    'click',
    (event) => {
        const button = event.target.closest?.('button, a.btn');
        if (
            button &&
            !button.matches('[data-password-toggle], [data-no-busy]')
        ) {
            pressed = button;
            pressedAt = performance.now();
        }
    },
    true,
);
export function setBusy(button, on = true, label = null) {
    if (!button) return;
    if (on) {
        if (label && !button.dataset.idleLabel) {
            button.dataset.idleLabel = button.textContent;
            button.textContent = label;
        }
        button.dataset.busy = 'true';
        button.setAttribute('aria-busy', 'true');
        busyButtons.add(button);
    } else {
        if (button.dataset.idleLabel) {
            button.textContent = button.dataset.idleLabel;
            delete button.dataset.idleLabel;
        }
        delete button.dataset.busy;
        button.removeAttribute('aria-busy');
        busyButtons.delete(button);
    }
}
/** Marks the button pressed just before a request started (if any) as busy. */
export function busyFromPress() {
    if (pressed?.isConnected && performance.now() - pressedAt < 1500)
        setBusy(pressed);
    pressed = null;
}
export function clearBusy() {
    busyButtons.forEach((button) => setBusy(button, false));
}
// Server-rendered forms (sign-in, forgot and reset password) navigate away: keep the button busy until then.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !form.matches('[data-auth-form]')) return;
    const button =
        event.submitter || form.querySelector('button[type="submit"]');
    if (!button) return;
    setBusy(button, true, button.dataset.busyLabel);
    setTimeout(() => (button.disabled = true));
});
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    busyButtons.forEach((button) => (button.disabled = false));
    clearBusy();
});

/* Password fields: live rule checklist, strength, confirmation match; submit stays disabled until all pass. */
const RULES = {
    length: (value) => value.length >= 12,
    letter: (value) => /\p{L}/u.test(value),
    number: (value) => /\p{N}/u.test(value),
};
function strength(value, ok) {
    if (!value) return 0;
    if (!ok) return 1;
    const extra =
        (value.length >= 16) +
        (/[a-z]/.test(value) && /[A-Z]/.test(value)) +
        /[^\p{L}\p{N}]/u.test(value);
    return extra >= 2 ? 3 : 2;
}
export function refreshPasswordForm(form) {
    if (!form) return;
    let valid = true;
    $$('[data-password-new]', form).forEach((input) => {
        const value = input.value;
        const current = input.dataset.passwordCurrent
            ? document.getElementById(input.dataset.passwordCurrent)?.value
            : null;
        const checks = Object.fromEntries(
            Object.entries(RULES).map(([key, test]) => [key, test(value)]),
        );
        if (current != null) checks.different = !!value && value !== current;
        const ok = Object.values(checks).every(Boolean);
        valid &&= ok;
        const list = $(`[data-password-rules="${input.id}"]`);
        Object.entries(checks).forEach(([key, passed]) => {
            const item = list && $(`[data-rule="${key}"]`, list);
            if (item) item.dataset.ok = String(passed);
        });
        const level = strength(value, ok);
        const meter = $(`[data-password-meter="${input.id}"]`);
        if (meter) {
            meter.style.width = ['0%', '33%', '66%', '100%'][level];
            meter.dataset.level = String(level);
        }
        const label = $(`[data-password-strength="${input.id}"]`);
        if (label)
            label.textContent =
                'Kekuatan: ' + ['-', 'Lemah', 'Cukup', 'Kuat'][level];
    });
    $$('[data-password-confirm]', form).forEach((input) => {
        const target = document.getElementById(input.dataset.passwordConfirm);
        const match = !!input.value && input.value === target?.value;
        valid &&= match;
        const note = $(`[data-password-match="${input.id}"]`);
        if (note) {
            note.hidden = !input.value;
            note.dataset.ok = String(match);
            note.textContent = match
                ? 'Kata sandi baru cocok.'
                : 'Belum sama dengan kata sandi baru.';
        }
        input.setAttribute('aria-invalid', String(!!input.value && !match));
    });
    valid &&= $$('input[required]', form).every((input) => input.value);
    const buttons = [
        ...$$('[data-password-submit]', form),
        ...(form.id ? $$(`[data-password-submit][form="${form.id}"]`) : []),
    ];
    buttons.forEach((button) => (button.disabled = !valid));
}
document.addEventListener('input', (event) =>
    refreshPasswordForm(event.target.closest?.('[data-password-form]')),
);
document.addEventListener('reset', (event) => {
    // A cleared form hides its passwords again.
    $$('[data-password-toggle]', event.target).forEach((toggle) => {
        const input = document.getElementById(toggle.dataset.passwordToggle);
        if (input) input.type = 'password';
        toggle.setAttribute('aria-pressed', 'false');
        toggle.setAttribute('aria-label', 'Tampilkan kata sandi');
    });
    const form = event.target.closest?.('[data-password-form]');
    if (form) setTimeout(() => refreshPasswordForm(form));
});
/** Random password that passes the rules (both letter cases, digits, a symbol), for `[data-password-generate]`. */
function generatePassword(length = 14) {
    const sets = [
        'ABCDEFGHJKLMNPQRSTUVWXYZ',
        'abcdefghijkmnopqrstuvwxyz',
        '23456789',
        '#@!%+=?',
    ];
    const all = sets.join('');
    const random = (n) => crypto.getRandomValues(new Uint32Array(1))[0] % n;
    const chars = sets.map((set) => set[random(set.length)]);
    while (chars.length < length) chars.push(all[random(all.length)]);
    for (let i = chars.length - 1; i > 0; i--) {
        const j = random(i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }
    return chars.join('');
}
document.addEventListener('click', (event) => {
    const generate = event.target.closest('[data-password-generate]');
    if (!generate) return;
    const input = document.getElementById(generate.dataset.passwordGenerate);
    if (!input) return;
    input.value = generatePassword();
    input.type = 'text';
    const toggle = $(`[data-password-toggle="${input.id}"]`);
    toggle?.setAttribute('aria-pressed', 'true');
    toggle?.setAttribute('aria-label', 'Sembunyikan kata sandi');
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.focus();
    input.select();
});
