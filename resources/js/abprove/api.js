import { busyFromPress, clearBusy, toast } from './ui';

export function createApi(c) {
    const prefix = { ku: '/unit', kd: '/division', hc: '/hc', adm: '/admin' }[c.role];
    let pending = 0,
        writing = false;
    let workspaceUpdates = [],
        refreshRequired = false;
    /** GET responses requested ahead of the code that needs them (path => {promise, at}); see prefetch(). */
    const prefetched = new Map(),
        PREFETCH_TTL = 30000;
    /**
     * Starts a GET now so a page's second request runs in parallel with the workspace instead of after it. The next
     * request() of exactly the same path takes the result; nothing else changes for the caller.
     */
    function prefetch(path) {
        if (prefetched.has(path)) return;
        const promise = request(path, 'GET', null, { quiet: true });
        promise.catch(() => {});
        prefetched.set(path, { promise, at: Date.now() });
    }
    function reportRequested() {
        const query = new URLSearchParams(location.search);
        return (
            !!document.querySelector('[data-insights-root]') &&
            !query.has('unit') &&
            !query.has('division') &&
            ![...document.querySelectorAll('[data-filter]')].some(
                (field) => field.value,
            )
        );
    }
    function takeWorkspaceUpdates() {
        const updates = refreshRequired ? null : workspaceUpdates;
        workspaceUpdates = [];
        refreshRequired = false;
        return updates;
    }
    const status = document.createElement('div');
    status.className = 'notice request-status';
    status.setAttribute('role', 'status');
    status.hidden = true;
    const spinner = document.createElement('span'),
        statusText = document.createElement('span');
    spinner.className = 'spinner';
    spinner.setAttribute('aria-hidden', 'true');
    status.append(spinner, statusText);
    const progress = document.createElement('div');
    progress.className = 'request-progress';
    progress.setAttribute('aria-hidden', 'true');
    document.body.append(status, progress);
    /**
     * `options.quiet`: background save (drafts) without the loading notice, busy state or workspace update.
     * `options.keepalive`: lets the request finish while the page unloads.
     */
    async function request(path, method = 'GET', data = null, options = {}) {
        const early = method === 'GET' ? prefetched.get(path) : null;
        if (early) {
            // Started during page load (prefetch); used once, and a failed prefetch is simply requested again.
            prefetched.delete(path);
            if (Date.now() - early.at < PREFETCH_TTL)
                return early.promise.catch(() => request(path, method, data, options));
        }
        const form = data instanceof FormData,
            quiet = !!options.quiet;
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')
                .content,
        };
        if (method !== 'GET' && !quiet) {
            headers['X-KPI-Workspace'] = c.workspaceProfile;
            if (c.selectedCycle) headers['X-KPI-Cycle'] = c.selectedCycle;
            if (reportRequested()) headers['X-KPI-Insights'] = '1';
        }
        if (method !== 'GET') {
            if (form) {
                if (!data.has('request_id'))
                    data.append('request_id', crypto.randomUUID());
            } else data = { request_id: crypto.randomUUID(), ...data };
        }
        if (!form && data) headers['Content-Type'] = 'application/json';
        if (!quiet) {
            pending++;
            busyFromPress();
            statusText.textContent =
                options.label ||
                (method === 'GET'
                    ? 'Memuat data…'
                    : data instanceof FormData
                      ? 'Mengunggah dan memproses…'
                      : 'Menyimpan perubahan…');
            status.hidden = false;
            document.documentElement.dataset.loading = 'true';
            document.body.setAttribute('aria-busy', 'true');
        }
        try {
            const r = await fetch(
                path.startsWith('/hc/') ? path : prefix + path,
                {
                    method,
                    headers,
                    credentials: 'same-origin',
                    signal: options.signal,
                    keepalive: !!options.keepalive,
                    body: data
                        ? form
                            ? data
                            : JSON.stringify(data)
                        : undefined,
                },
            );
            const result = await r.json().catch(() => ({
                message: 'Respons server tidak dapat dibaca.',
            }));
            if (!r.ok) {
                if (r.status === 401) {
                    const reason = {
                        SESSION_REPLACED: 'perangkat-lain',
                        SESSION_EXPIRED: 'berakhir',
                    }[result.code];
                    location.assign(
                        reason ? `/login?sesi=${reason}` : '/login',
                    );
                    throw new Error(result.message || 'Sesi berakhir.');
                }
                const details = Object.values(result.errors || {})
                    .flat()
                    .join('\n');
                const error = new Error(
                    details ||
                        result.message ||
                        `Permintaan gagal (${r.status}).`,
                );
                error.status = r.status;
                error.details = result;
                throw error;
            }
            if (method !== 'GET' && !quiet) {
                if (result.workspace) workspaceUpdates.push(result.workspace);
                else if (
                    Object.hasOwn(result, 'replayed') ||
                    result.workspaceRefreshRequired
                )
                    refreshRequired = true;
            }
            return result;
        } catch (e) {
            if (e instanceof TypeError)
                throw new Error(
                    'Koneksi terputus. Status penyimpanan belum dapat dipastikan. Muat ulang untuk memeriksa data.',
                );
            throw e;
        } finally {
            if (!quiet && !--pending) {
                status.hidden = true;
                clearBusy();
                delete document.documentElement.dataset.loading;
                document.body.removeAttribute('aria-busy');
            }
        }
    }
    async function perform(form, operation) {
        if (writing || form?.dataset.saving) return false;
        writing = true;
        const locked = [
            ...document.querySelectorAll('#app-main, dialog[open]'),
        ].filter((element) => !element.inert);
        locked.forEach((element) => {
            element.inert = true;
        });
        const buttons = [
            ...(form?.querySelectorAll('button[type="submit"]') || []),
            ...document.querySelectorAll(
                'button[form="' + (form?.id || '__none') + '"]',
            ),
        ];
        if (form) form.dataset.saving = 'true';
        buttons.forEach((b) => (b.disabled = true));
        try {
            await operation();
            return true;
        } catch (e) {
            let target = form?.querySelector(
                '[data-form-error],[data-score-error],[data-kpi-error]',
            );
            if (target) {
                target.textContent = e.message;
                target.hidden = false;
            } else toast(e.message, true);
            return false;
        } finally {
            writing = false;
            locked.forEach((element) => {
                element.inert = false;
            });
            if (form) delete form.dataset.saving;
            buttons.forEach((b) => (b.disabled = false));
        }
    }
    return { request, prefetch, perform, prefix, reportRequested, takeWorkspaceUpdates };
}
