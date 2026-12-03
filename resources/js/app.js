import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

async function request(url, { method = 'GET', body, html = false } = {}) {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: html ? 'text/html' : 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    // Session expired (login or CSRF): reload, which lands on the login page.
    if (response.status === 401 || response.status === 419) {
        window.location.reload();
        throw new Error('Session expired');
    }
    const data = html ? await response.text() : await response.json().catch(() => ({}));
    if (!response.ok && response.status !== 409) {
        const message = data?.errors ? Object.values(data.errors).flat()[0] : data?.message;
        throw Object.assign(new Error(message || `Request failed (${response.status})`), { data, status: response.status });
    }
    return data;
}

const ARABIC = /\p{Script=Arabic}/u;
export const hasArabic = (text) => ARABIC.test(text || '');

// Same normalization as App\Support\TitleName::normalize (used to filter category chips)
export function normalize(text) {
    return (text || '')
        .toLowerCase()
        .replace(/^([a-z0-9]{2,4}(?:-[a-z]{2,5})?)\s*:\s*/, '')
        .replace(/[ً-ٰٟـ]/g, '')
        .replace(/[أإآٱ]/g, 'ا')
        .replace(/ة/g, 'ه')
        .replace(/ى/g, 'ي')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .trim();
}

const escapeHtml = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
// Isolate every path part so Arabic names don't reorder the whole path.
const bidiName = (segment) => segment.split('.').map((p) => `<bdi>${escapeHtml(p)}</bdi>`).join('.');
const bidiPath = (path) => (path || '').split('/').map(bidiName).join('<span class="text-neutral-600">/</span>');

/** Replace `element` with the nodes in an HTML string (Alpine initializes the new nodes). */
function replaceWithHtml(element, html) {
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    element.replaceWith(...template.content.childNodes);
}

// ---------------------------------------------------------------------------
// Components
// ---------------------------------------------------------------------------

/** Header search box: on the search page results update live, elsewhere it navigates there. */
Alpine.data('headerSearch', (initial = '', searchUrl = '/search', onSearchPage = false) => ({
    q: initial,
    timer: null,
    changed() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.go(), onSearchPage ? 250 : 500);
    },
    go() {
        const q = this.q.trim();
        if (onSearchPage) {
            window.dispatchEvent(new CustomEvent('search-query', { detail: q }));
        } else if (q.length >= 2) {
            window.location.href = `${searchUrl}?q=${encodeURIComponent(q)}`;
        }
    },
}));

/** Search page: swaps the results when the header query changes. */
Alpine.data('searchResults', (searchUrl) => ({
    loading: false,
    controller: null,
    async load(q) {
        const url = `${searchUrl}?q=${encodeURIComponent(q)}`;
        history.replaceState(null, '', url);
        this.loading = true;
        try {
            const html = await request(`${url}&partial=1`, { html: true });
            this.$refs.results.innerHTML = html;
        } finally {
            this.loading = false;
        }
    },
}));

/** "Load more" button: replaces itself with the next page (which brings its own button if there is more). */
Alpine.data('loadMore', (url) => ({
    loading: false,
    async more() {
        this.loading = true;
        try {
            replaceWithHtml(this.$root, await request(url, { html: true }));
        } catch (e) {
            this.loading = false;
            alert(e.message);
        }
    },
}));

/** Movies / Series page: filter the category chips and rows. */
Alpine.data('categoryFilter', (baseUrl, initial = '') => ({
    filter: initial,
    loading: false,
    timer: null,
    matches(name) {
        const f = normalize(this.filter);
        return !f || normalize(name).includes(f);
    },
    changed() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.reload(), 300);
    },
    async reload() {
        const params = new URLSearchParams({ filter: this.filter.trim() });
        history.replaceState(null, '', `${baseUrl}${this.filter.trim() ? '?' + params : ''}`);
        params.set('partial', 1);
        this.loading = true;
        try {
            this.$refs.rows.innerHTML = await request(`${baseUrl}?${params}`, { html: true });
        } finally {
            this.loading = false;
        }
    },
}));

/** Refresh catalogue button + progress bar. */
Alpine.data('refresher', (startUrl, statusUrl, initial = {}) => ({
    status: initial,
    poller: null,
    dismissed: false,
    // Show the bar while running, and briefly after a run (age = seconds since its last update).
    get visible() {
        if (this.running) return true;
        if (this.dismissed) return false;
        const age = this.status.age ?? Infinity;
        return (this.status.state === 'done' && age < 30) || (this.status.state === 'failed' && age < 600);
    },
    init() {
        if (this.running) this.poll();
    },
    get running() {
        return this.status.state === 'running';
    },
    get progress() {
        const { step = 0, steps = 0 } = this.status;
        return steps ? Math.round((step / steps) * 100) : 5;
    },
    async start(mode = 'assets') {
        if (this.running) return;
        this.dismissed = false;
        if (mode !== 'index' && !confirm('Download the full movie and series lists from the IPTV provider again? This can take a few minutes.')) return;
        try {
            this.status = await request(startUrl, { method: 'POST', body: { mode } });
            this.poll();
        } catch (e) {
            alert(e.message);
        }
    },
    poll() {
        clearInterval(this.poller);
        this.poller = setInterval(async () => {
            try {
                this.status = await request(statusUrl);
            } catch {
                return;
            }
            if (!this.running) {
                clearInterval(this.poller);
                if (this.status.state === 'done') setTimeout(() => window.location.reload(), 1500);
            }
        }, 2000);
    },
}));

/**
 * The download panel. Open it with:
 *   $dispatch('open-download', { type: 'series', id: 123, scope: 'season', season: 2 })
 * scope: movie | series | season | episode (episode also needs episode_id)
 */
Alpine.data('downloadSheet', (previewUrl, sendUrl) => ({
    open: false,
    step: 'loading', // loading | confirm | sending | sent | error
    target: null,
    preview: null,
    folder: '',
    downloader: '',
    result: null,
    error: '',
    previewing: false,
    timer: null,
    bidiPath,
    bidiName,
    hasArabic,

    async show(target) {
        Object.assign(this, { open: true, step: 'loading', target, preview: null, result: null, error: '', folder: '' });
        try {
            this.preview = await request(previewUrl, { method: 'POST', body: target });
            this.folder = this.preview.folder;
            this.downloader = localStorage.getItem('downloader') || this.preview.downloader;
            if (!this.preview.downloaders.includes(this.downloader)) this.downloader = this.preview.downloader;
            this.step = 'confirm';
            this.$nextTick(() => this.$refs.folder?.focus({ preventScroll: true }));
        } catch (e) {
            this.error = e.message;
            this.step = 'error';
        }
    },
    close() {
        if (this.step !== 'sending') this.open = false;
    },
    folderChanged() {
        clearTimeout(this.timer);
        if (!this.validName) return;
        this.timer = setTimeout(() => this.refreshPreview(), 350);
    },
    pick(name) {
        this.folder = name;
        this.folderChanged();
    },
    async refreshPreview() {
        this.previewing = true;
        try {
            const preview = await request(previewUrl, { method: 'POST', body: { ...this.target, folder_title: this.folder.trim() } });
            this.preview.files = preview.files;
        } catch (e) {
            // Validation errors are shown inline from the client-side checks.
        } finally {
            this.previewing = false;
        }
    },
    get files() {
        return this.preview?.files ?? [];
    },
    get validName() {
        const name = this.folder.trim();
        return name.length >= 2 && !hasArabic(name) && !/[\/\\:*?"<>|]/.test(name);
    },
    get nameProblem() {
        const name = this.folder.trim();
        if (hasArabic(name)) return 'The name has Arabic letters. Type an English name or pick one below.';
        if (/[\/\\:*?"<>|]/.test(name)) return 'The name cannot contain / \\ : * ? " < > |';
        if (name.length < 2) return 'Enter a name.';
        return '';
    },
    folderOf(path) {
        return (path || '').split('/').slice(0, -1).join('/') + '/';
    },
    async send() {
        if (!this.validName || this.step === 'sending') return;
        clearTimeout(this.timer);
        this.step = 'sending';
        localStorage.setItem('downloader', this.downloader);
        try {
            this.result = await request(sendUrl, {
                method: 'POST',
                body: { ...this.target, folder_title: this.folder.trim(), downloader: this.downloader },
            });
            this.step = 'sent';
        } catch (e) {
            this.result = e.data?.results ? e.data : null;
            this.error = e.message;
            this.step = 'error';
        }
    },
}));

// ---------------------------------------------------------------------------
// Installable app (PWA)
// ---------------------------------------------------------------------------

// Chrome fires this (once) when the app can be installed; keep it for the Install button.
let deferredInstall = null;
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstall = event;
    window.dispatchEvent(new Event('install-available'));
});

Alpine.data('installPrompt', () => ({
    canInstall: false,
    init() {
        const standalone = window.matchMedia('(display-mode: standalone)').matches;
        this.canInstall = !!deferredInstall && !standalone;
        window.addEventListener('install-available', () => (this.canInstall = !standalone));
        window.addEventListener('appinstalled', () => {
            deferredInstall = null;
            this.canInstall = false;
        });
    },
    async install() {
        if (!deferredInstall) return;
        deferredInstall.prompt();
        await deferredInstall.userChoice;
        deferredInstall = null;
        this.canInstall = false;
    },
}));

// Only registers on HTTPS/localhost (or an origin marked secure in chrome://flags); fails quietly elsewhere.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

window.Alpine = Alpine;
Alpine.plugin(collapse);
Alpine.start();
