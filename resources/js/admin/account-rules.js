import { node } from '../abprove/flow-dom';

/**
 * Account identity rules, the same as App\Http\Requests\Admin\AccountRequest. Each check returns '' when valid,
 * else the message shown under the field.
 */
const RULES = {
    name: (v) =>
        !v
            ? 'Nama lengkap wajib diisi.'
            : v.length < 3
              ? 'Nama lengkap minimal 3 karakter.'
              : /^[\p{L}\p{M}\s.,'’-]+$/u.test(v)
                ? ''
                : 'Nama lengkap hanya boleh berisi huruf, spasi, titik, koma, apostrof atau tanda hubung (tanpa angka dan simbol lain).',
    login_nip: (v) =>
        !v
            ? 'NIP login wajib diisi.'
            : v.length < 3
              ? 'NIP login minimal 3 karakter.'
              : /^[A-Za-z0-9._-]+$/.test(v)
                ? ''
                : 'NIP login hanya boleh berisi huruf, angka, titik, garis bawah atau tanda hubung, tanpa spasi.',
    email: (v) =>
        !v
            ? 'Email wajib diisi.'
            : /^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/.test(v)
              ? ''
              : 'Format email tidak valid. Contoh: nama@rsabotania.co.id',
};

/** Shows `message` under the field (or clears it) and marks the field for assistive technology. */
export function fieldError(form, name, message) {
    const input = form.elements[name];
    if (!input) return;
    // getAttribute: the account form has a hidden input named "id", which shadows form.id.
    const id = `${form.getAttribute('id')}-${name}-error`;
    let hint = form.querySelector(`#${id}`);
    if (!hint) {
        hint = node('span', '', 'mt-1 block text-xs text-danger');
        hint.id = id;
        hint.setAttribute('role', 'alert');
        input.after(hint);
    }
    hint.textContent = message || '';
    hint.hidden = !message;
    input.classList.toggle('border-danger', !!message);
    if (message) {
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', id);
    } else {
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-describedby');
    }
}

/** Checks every identity field; returns true when all are valid and focuses the first invalid one. */
export function validateAccount(form) {
    let first = null;
    for (const [name, rule] of Object.entries(RULES)) {
        const input = form.elements[name];
        if (!input) continue;
        const message = rule(input.value.trim());
        fieldError(form, name, message);
        if (message && !first) first = input;
    }
    first?.focus();
    return !first;
}

/** Live feedback: a field is re-checked when it loses focus, and its message clears while the user corrects it. */
export function watchAccount(form) {
    for (const [name, rule] of Object.entries(RULES)) {
        const input = form.elements[name];
        if (!input) continue;
        input.addEventListener('blur', () => input.value.trim() && fieldError(form, name, rule(input.value.trim())));
        input.addEventListener('input', () => input.hasAttribute('aria-invalid') && fieldError(form, name, rule(input.value.trim())));
    }
}

/** Server validation errors (422) placed under their fields; returns true when at least one field got a message. */
export function serverErrors(form, errors = {}) {
    let shown = false;
    for (const [name, messages] of Object.entries(errors)) {
        if (!form.elements[name] || name === 'password') continue;
        fieldError(form, name, [messages].flat()[0]);
        shown = true;
    }
    return shown;
}

export function clearAccountErrors(form) {
    for (const name of Object.keys(RULES)) fieldError(form, name, '');
}
