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
const pad2 = (n) => String(n).padStart(2, '0');

// Jellyfin's folder for this title ({folder, title, root, season_dirs, ...}). The download panel locks new files to it.
const jellyfinFolder = (folder) => (folder ? { jellyfin: folder } : {});

// Asks the server which episodes Jellyfin already has. Always resolves; problems come back in `error`.
async function jellyfinCheck(url, type, id) {
    try {
        return await request(url, { method: 'POST', body: { type, id } });
    } catch (e) {
        return { found: false, in_library: [], error: e.message };
    }
}

// Series page: tick seasons/episodes (tap, long-press or Shift+click for a range), then one Download button.
Alpine.data('seriesPicker', (seasons, id, checkUrl) => ({
    seasons, // [{n, eps: [{id, n}]}]
    sel: {},
    lib: {},
    jf: { state: 'idle' },
    jfRun: 0,
    anchor: null,
    lastTap: null,
    pressTimer: null,
    longPressed: false,

    // Check Jellyfin as soon as the page opens, so the selection and the download folder are right from the start.
    init() {
        if (checkUrl && this.allIds().length) this.checkJellyfin();
    },
    allIds() {
        return this.seasons.flatMap((s) => s.eps.map((e) => e.id));
    },
    seasonIds(n) {
        return (this.seasons.find((s) => s.n === n)?.eps ?? []).map((e) => e.id);
    },
    // 'none' | 'some' | 'all' for one season, or for everything when n is undefined
    state(n) {
        const ids = n === undefined ? this.allIds() : this.seasonIds(n);
        const picked = ids.filter((i) => this.sel[i]).length;
        return picked === 0 ? 'none' : picked === ids.length ? 'all' : 'some';
    },
    setMany(ids, on) {
        const sel = { ...this.sel };
        for (const i of ids) on ? (sel[i] = true) : delete sel[i];
        this.sel = sel;
        this.anchor = null;
    },
    clear() {
        this.sel = {};
        this.anchor = null;
    },
    get count() {
        return Object.keys(this.sel).length;
    },
    seasonNote(n) {
        const ids = this.seasonIds(n);
        const picked = ids.filter((i) => this.sel[i]).length;
        return picked ? `${picked} of ${ids.length} selected` : `${ids.length} ${ids.length === 1 ? 'episode' : 'episodes'}`;
    },
    seasonInLibrary(n) {
        const ids = this.seasonIds(n);
        return ids.length > 0 && ids.every((i) => this.lib[i]);
    },
    // "S01 E05–E09 · S02 all"
    get summary() {
        return this.seasons.map((s) => {
            const picked = s.eps.filter((e) => this.sel[e.id]);
            if (!picked.length) return null;
            if (picked.length === s.eps.length) return `S${pad2(s.n)} all`;
            const runs = [];
            for (const e of picked) {
                const last = runs[runs.length - 1];
                if (last && last[1] === e.n - 1) last[1] = e.n;
                else runs.push([e.n, e.n]);
            }
            return `S${pad2(s.n)} ` + runs.map(([a, b]) => (a === b ? `E${pad2(a)}` : `E${pad2(a)}–E${pad2(b)}`)).join(', ');
        }).filter(Boolean).join(' · ');
    },

    // Long-press marks the start of a range; the next tap selects everything in between.
    pressStart(epId) {
        this.longPressed = false;
        clearTimeout(this.pressTimer);
        this.pressTimer = setTimeout(() => {
            this.longPressed = true;
            this.anchor = epId;
            navigator.vibrate?.(20);
        }, 450);
    },
    pressEnd() {
        clearTimeout(this.pressTimer);
    },
    tap(epId, event) {
        if (this.longPressed) {
            this.longPressed = false;
            return;
        }
        if (event?.shiftKey && !this.anchor && this.lastTap) this.anchor = this.lastTap;
        if (this.anchor === epId) {
            this.anchor = null;
            return;
        }
        if (this.anchor) {
            const all = this.allIds();
            const [a, b] = [all.indexOf(this.anchor), all.indexOf(epId)].sort((x, y) => x - y);
            this.setMany(all.slice(a, b + 1), true);
            this.lastTap = epId;
            return;
        }
        const sel = { ...this.sel };
        sel[epId] ? delete sel[epId] : (sel[epId] = true);
        this.sel = sel;
        this.lastTap = epId;
    },

    // Replace the selection with what Jellyfin is missing.
    async checkJellyfin() {
        this.jf = { state: 'checking' };
        const answer = await jellyfinCheck(checkUrl, 'series', id);
        const have = new Set(answer.in_library ?? []);
        this.lib = Object.fromEntries([...have].map((i) => [i, true]));
        let message;
        if (answer.error) {
            message = `${answer.error} Nothing was selected.`;
        } else if (!answer.found) {
            message = 'Not in Jellyfin yet. Nothing was selected.';
        } else {
            const missing = this.allIds().filter((i) => !have.has(i));
            this.sel = Object.fromEntries(missing.map((i) => [i, true]));
            this.anchor = null;
            const total = this.allIds().length;
            message = missing.length
                ? `Jellyfin has ${total - missing.length} of ${total}. The ${missing.length} missing ${missing.length === 1 ? 'is' : 'are'} selected.`
                : `Jellyfin has all ${total} episodes.`;
        }
        this.jf = { state: 'done', found: !!answer.found, error: answer.error, folder: answer.folder, message };
        this.jfRun++;
    },

    download() {
        if (!this.count || this.jf.state === 'checking') return;
        // Keep the page order so files are sent S01E01, S01E02, ...
        const ids = this.allIds().filter((i) => this.sel[i]);
        this.$dispatch('open-download', { type: 'series', id, scope: 'selection', episode_ids: ids, ...jellyfinFolder(this.jf.folder) });
    },
}));

// Movie page: "Check Jellyfin" shows whether the movie is already in the library.
Alpine.data('jellyfinMovie', (checkUrl, id) => ({
    jf: { state: 'idle', found: false },
    init() {
        this.check(); // runs when the page opens
    },
    async check() {
        this.jf = { state: 'checking', found: false };
        const answer = await jellyfinCheck(checkUrl, 'movie', id);
        const message = answer.error ? `⚠ ${answer.error}` : answer.found ? '✓ Already in Jellyfin' : 'Not in Jellyfin yet';
        this.jf = { state: 'done', found: !answer.error && !!answer.found, folder: answer.folder, message };
    },
    download() {
        this.$dispatch('open-download', { type: 'movie', id, scope: 'movie', ...jellyfinFolder(this.jf.folder) });
    },
}));

Alpine.data('downloadSheet', (previewUrl, sendUrl) => ({
    open: false,
    step: 'loading', // loading | confirm | sending | sent | error
    target: null,
    preview: null,
    folder: '',
    downloader: '',
    root: '', // '' = movies/ or series/; else one of preview.folders (DOWNLOAD_FOLDERS)
    result: null,
    error: '',
    previewing: false,
    timer: null,
    bidiPath,
    bidiName,
    hasArabic,

    async show(target) {
        Object.assign(this, { open: true, step: 'loading', target, preview: null, result: null, error: '', folder: '', root: '' });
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
    pickRoot(root) {
        this.root = root;
        clearTimeout(this.timer);
        if (this.validName) this.refreshPreview();
    },
    async refreshPreview() {
        this.previewing = true;
        try {
            const preview = await request(previewUrl, { method: 'POST', body: { ...this.target, folder_title: this.folder.trim(), root: this.root || null } });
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
        if (this.preview?.locked) return true; // Jellyfin's own folder; the server checks it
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
    // "S01 → Season 1 · S02 → new mais.s02" for the seasons being downloaded
    get seasonFolders() {
        const dirs = this.preview?.locked?.season_dirs ?? {};
        const seasons = [...new Set(this.files.map((f) => f.split('/').slice(0, -1).join('/')))];
        if (!Object.keys(dirs).length && seasons.length < 2) return '';
        return seasons.map((s) => s.split('/').slice(2).join('/') || '(show folder)').join(' · ');
    },
    folderOf(path) {
        return (path || '').split('/').slice(0, -1).join('/') + '/';
    },
    // The folder all files share (shown once), and each file relative to it (e.g. "the.ark.s02/the.ark.S02E01.mp4").
    get commonFolder() {
        const dirs = this.files.map((f) => f.split('/').slice(0, -1));
        if (!dirs.length) return '/';
        let n = dirs[0].length;
        for (const d of dirs) while (n && d.slice(0, n).join('/') !== dirs[0].slice(0, n).join('/')) n--;
        return dirs[0].slice(0, n).join('/') + '/';
    },
    relName(f) {
        const common = this.commonFolder;
        return f.startsWith(common) ? f.slice(common.length) : f.split('/').pop();
    },
    async send() {
        if (!this.validName || this.step === 'sending') return;
        clearTimeout(this.timer);
        this.step = 'sending';
        localStorage.setItem('downloader', this.downloader);
        try {
            this.result = await request(sendUrl, {
                method: 'POST',
                body: { ...this.target, folder_title: this.folder.trim(), root: this.root || null, downloader: this.downloader },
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
// Gopeed downloads (only tasks this app sent, labelled app=iptv-exporter)
// ---------------------------------------------------------------------------

// Polls /downloads/data: every 3 s while something is active, 15 s otherwise or after an error; paused in hidden tabs.
Alpine.data('downloadsPage', (dataUrl) => ({
    state: 'loading', // loading | ok | error
    error: '',
    tab: 'active', // active | done | failed
    tasks: [],
    counts: { active: 0, done: 0, failed: 0, downloading: 0 },
    open: {},
    timer: null,

    init() {
        this.load();
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) this.load();
        });
    },
    async load() {
        clearTimeout(this.timer);
        try {
            const data = await request(dataUrl);
            Object.assign(this, { tasks: data.tasks, counts: data.counts, state: 'ok', error: '' });
            window.dispatchEvent(new CustomEvent('gopeed-counts', { detail: data.counts }));
        } catch (e) {
            Object.assign(this, { state: 'error', error: e.message });
        }
        if (!document.hidden) this.timer = setTimeout(() => this.load(), this.state === 'ok' && this.counts.active ? 3000 : 15000);
    },
    get summary() {
        const n = (statuses) => this.tasks.filter((t) => statuses.includes(t.status)).length;
        const speed = this.tasks.filter((t) => t.status === 'running').reduce((a, t) => a + t.speed, 0);
        return `${n(['running'])} downloading · ${n(['wait', 'ready'])} queued · ${n(['pause'])} paused · ${this.bytes(speed)}/s total`;
    },
    // Series episodes grouped under their show folder (newest activity first); each movie is its own group.
    get groups() {
        const groups = new Map();
        for (const t of this.tasks.filter((t) => t.bucket === this.tab)) {
            const key = t.group || t.id;
            if (!groups.has(key)) {
                const all = t.group ? this.tasks.filter((x) => x.group === t.group && x.root === t.root) : [t];
                const seasons = [...new Set(all.map((x) => x.season).filter((s) => s !== null))].sort((a, b) => a - b).map((s) => 'S' + pad2(s));
                groups.set(key, {
                    key,
                    series: !!t.group,
                    root: t.root,
                    items: [],
                    seasons: seasons.length > 2 ? `${seasons[0]}–${seasons.at(-1)}` : seasons.join(', '),
                    doneAll: all.filter((x) => x.status === 'done').length,
                    totalAll: all.length,
                    // The bar covers the whole show, so it agrees with "3 of 8 done"
                    done: all.reduce((n, x) => n + x.downloaded, 0),
                    size: all.reduce((n, x) => n + x.size, 0),
                });
            }
            groups.get(key).items.push(t);
        }
        return [...groups.values()];
    },
    // Series groups start open in Active / Failed and closed in Completed
    expanded(g) {
        return this.open[g.key] ?? this.tab !== 'done';
    },
    toggle(g) {
        this.open[g.key] = !this.expanded(g);
    },
    pct(a, b) {
        return b ? Math.min(100, Math.floor((a / b) * 100)) : 0;
    },
    bytes(n) {
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        while (n >= 1024 && i < 4) (n /= 1024), i++;
        return (i >= 2 ? n.toFixed(1) : Math.round(n)) + ' ' + units[i];
    },
    eta(t) {
        if (!t.speed || !t.size) return '';
        const s = (t.size - t.downloaded) / t.speed;
        return s < 60 ? `${Math.ceil(s)}s` : s < 3600 ? `${Math.round(s / 60)}m` : `${Math.floor(s / 3600)}h ${Math.round((s % 3600) / 60)}m`;
    },
    ago(ms) {
        if (!ms) return '';
        const m = Math.round((Date.now() - ms) / 60000);
        return m < 1 ? 'just now' : m < 60 ? `${m} min ago` : m < 1440 ? `${Math.round(m / 60)} h ago` : `${Math.round(m / 1440)} d ago`;
    },
}));

// Header button badge: files not finished yet (downloading, queued or paused; Gopeed runs one at a time,
// so "downloading" alone would nearly always be 1). The downloads page pushes fresh counts;
// elsewhere it checks every 30 s while the tab is visible.
Alpine.data('gopeedBadge', (dataUrl) => ({
    active: 0,
    init() {
        window.addEventListener('gopeed-counts', (e) => (this.active = e.detail.active));
        if (location.pathname === new URL(dataUrl, location.href).pathname.replace(/\/data$/, '')) return; // the page polls
        const tick = async () => {
            if (!document.hidden) {
                try {
                    this.active = (await request(dataUrl)).counts.active;
                } catch (e) {
                    this.active = 0;
                }
            }
            setTimeout(tick, 30000);
        };
        tick();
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
