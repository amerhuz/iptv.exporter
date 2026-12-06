{{-- Download panel: name check -> send -> result. Opened with $dispatch('open-download', {...}). --}}
<div x-data="downloadSheet(@js(route('download.preview')), @js(route('download.store')))"
     @open-download.window="show($event.detail)" @keydown.escape.window="close()" x-cloak>
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-40 bg-black/60" @click="close()"></div>

    <div x-show="open" x-transition:enter="transition duration-200" x-transition:enter-start="translate-y-full sm:translate-y-4 sm:opacity-0"
         role="dialog" aria-modal="true"
         class="fixed z-50 inset-x-0 bottom-0 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:bottom-6 sm:w-[32rem] bg-neutral-900 border border-neutral-800 rounded-t-2xl sm:rounded-2xl shadow-2xl p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] max-h-[90vh] overflow-y-auto">
        <div class="w-10 h-1 rounded bg-neutral-700 mx-auto mb-3 sm:hidden"></div>

        {{-- Header --}}
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-full grid place-items-center shrink-0"
                 :class="{ loading: 'bg-neutral-800', confirm: 'bg-accent-soft text-accent', sending: 'bg-neutral-800', sent: 'bg-emerald-500/15 text-emerald-400', error: 'bg-red-500/15 text-red-400' }[step]">
                <svg x-show="step === 'loading' || step === 'sending'" class="w-5 h-5 animate-spin text-accent" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" stroke-dasharray="40 20"/></svg>
                <svg x-show="step === 'confirm'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                <svg x-show="step === 'sent'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>
                <span x-show="step === 'error'" class="font-bold">!</span>
            </div>
            <div class="min-w-0 flex-1">
                <p class="font-semibold"
                   x-text="{ loading: 'Loading…', confirm: 'Check the name before downloading', sending: 'Sending…', sent: result && result.failed ? `Sent ${result.sent}, ${result.failed} failed` : `Sent to ${result?.downloader ?? downloader}`, error: 'Something went wrong' }[step]"></p>
                <p class="text-sm text-neutral-300 truncate text-left" dir="auto" x-text="preview?.title"></p>
                <p class="text-xs text-neutral-500" x-text="preview?.summary"></p>
            </div>
            <button type="button" @click="close()" x-show="step !== 'sending'" class="text-neutral-500 hover:text-neutral-200 p-1" aria-label="Close">✕</button>
        </div>

        {{-- Error --}}
        <p x-show="step === 'error'" class="mt-3 text-sm text-red-300 bg-red-500/10 border border-red-500/30 rounded-lg p-3" x-text="error"></p>

        {{-- Step 1: name check --}}
        <form x-show="step === 'confirm'" class="mt-4 space-y-4" @submit.prevent="send()">
            {{-- Already in Jellyfin: the folder is Jellyfin's and can't be changed --}}
            <div x-show="preview?.locked" class="rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-3">
                <p class="text-xs text-emerald-300 mb-1.5">✓ Already in Jellyfin: new files go into its folder</p>
                <p class="flex items-center gap-2 font-mono text-sm break-all" dir="ltr">
                    <svg class="w-4 h-4 shrink-0 text-neutral-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>
                    <span><span class="text-neutral-400" x-text="preview?.locked?.root + ' / '"></span><bdi x-text="preview?.locked?.folder"></bdi></span>
                </p>
                <p x-show="seasonFolders" class="mt-1 pl-6 text-xs text-neutral-500 font-mono break-all" x-text="seasonFolders"></p>
            </div>

            <div x-show="!preview?.locked" class="space-y-4">
                <label class="block">
                    <span class="text-xs text-neutral-400">Folder and file name (Jellyfin uses this to match the title)</span>
                    <input x-model="folder" x-ref="folder" @input="folderChanged()" dir="auto" spellcheck="false" autocomplete="off"
                           class="mt-1 w-full bg-neutral-950 border rounded-lg px-3 py-2.5 text-base focus:outline-none"
                           :class="validName ? 'border-neutral-700 focus:border-accent' : 'border-red-500/70 focus:border-red-400'">
                </label>

                <div x-show="!validName" class="flex gap-2 text-sm rounded-lg bg-red-500/10 border border-red-500/30 text-red-300 p-3">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                    <span x-text="nameProblem"></span>
                </div>

                <div x-show="preview?.suggestions?.length">
                    <span class="text-xs text-neutral-400">Suggestions</span>
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        <template x-for="s in preview?.suggestions ?? []" :key="s.label + s.name">
                            <button type="button" @click="pick(s.name)"
                                    class="text-left px-3 py-1.5 rounded-lg text-xs border"
                                    :class="folder.trim() === s.name ? 'border-accent text-accent' : 'border-neutral-700 text-neutral-300 hover:border-neutral-500'">
                                <span class="block text-[10px] uppercase tracking-wide text-neutral-500" x-text="s.label"></span>
                                <bdi x-text="s.name"></bdi>
                                <span x-show="s.arabic" class="text-red-400 ml-1">· Arabic</span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
            <p x-show="preview?.jellyfin_hint" class="text-xs rounded-lg bg-amber-500/10 text-amber-300 px-3 py-2" x-text="preview?.jellyfin_hint"></p>

            <div>
                <span class="text-xs text-neutral-400">Will be saved as <span x-show="previewing" class="text-neutral-600">(updating…)</span></span>
                <div class="mt-1 text-xs font-mono bg-neutral-950 rounded-lg p-2.5 max-h-36 overflow-y-auto" dir="ltr" :class="!validName && 'opacity-40'">
                    <p class="text-neutral-500 mb-1.5 break-all" x-html="'📁 ' + bidiPath(commonFolder)"></p>
                    <ul class="space-y-1">
                        <template x-for="f in files.slice(0, 4)" :key="f">
                            <li class="truncate text-neutral-300" x-html="bidiPath(relName(f))"></li>
                        </template>
                        <li x-show="files.length > 4" class="text-neutral-500" x-text="`+ ${files.length - 4} more`"></li>
                    </ul>
                </div>
            </div>

            <div x-show="preview?.folders?.length && !preview?.locked">
                <span class="text-xs text-neutral-400">Save to</span>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    <template x-for="r in ['', ...(preview?.folders ?? [])]" :key="r">
                        <button type="button" @click="pickRoot(r)" class="px-3 py-1.5 rounded-full text-xs border"
                                :class="root === r ? 'bg-accent text-neutral-950 border-accent' : 'border-neutral-700 text-neutral-300'"
                                x-text="r || preview?.default_root"></button>
                    </template>
                </div>
            </div>

            <div>
                <span class="text-xs text-neutral-400">Downloader</span>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    <template x-for="d in preview?.downloaders ?? []" :key="d">
                        <button type="button" @click="downloader = d" class="px-3 py-1.5 rounded-full text-xs border"
                                :class="downloader === d ? 'bg-accent text-neutral-950 border-accent' : 'border-neutral-700 text-neutral-300'" x-text="d"></button>
                    </template>
                </div>
            </div>

            <button type="submit" :disabled="!validName || !files.length"
                    class="w-full flex items-center justify-center gap-2 py-3 rounded-xl bg-accent text-neutral-950 font-semibold active:scale-[.98] disabled:bg-neutral-700 disabled:text-neutral-400 disabled:cursor-not-allowed">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                <span x-text="validName ? `Send ${files.length > 1 ? files.length + ' files ' : ''}to ${downloader}` : (hasArabic(folder) ? 'Use an English name to continue' : 'Enter a valid name')"></span>
            </button>
        </form>

        {{-- Step 2/3: sending + result --}}
        <div x-show="(step === 'sending' || step === 'sent' || (step === 'error' && result)) && files.length"
             class="mt-3 text-xs font-mono bg-neutral-950 rounded-lg p-2.5 max-h-52 overflow-y-auto" dir="ltr">
            <p class="text-neutral-500 mb-1.5 break-all" x-html="'📁 ' + bidiPath(commonFolder)"></p>
            <ul class="space-y-1">
                <template x-for="(f, i) in (result?.results?.map(r => r.file) ?? files).slice(0, 8)" :key="f">
                    <li class="truncate text-neutral-300">
                        <span x-show="result?.results?.[i]?.ok === true" class="text-emerald-400">✓</span>
                        <span x-show="result?.results?.[i]?.ok === false" class="text-red-400" :title="result?.results?.[i]?.error">✗</span>
                        <span x-html="bidiPath(relName(f))"></span>
                    </li>
                </template>
                <li x-show="files.length > 8" class="text-neutral-500" x-text="`+ ${files.length - 8} more`"></li>
            </ul>
        </div>
        <div x-show="step === 'sent' || (step === 'error' && preview)" class="mt-3 flex gap-3 text-sm">
            <button type="button" @click="step = 'confirm'" class="text-accent">← Change the name or downloader and send again</button>
        </div>
    </div>
</div>
