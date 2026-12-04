@extends('layouts.app', ['pageTitle' => 'Downloads'])

@section('content')
    <div x-data="downloadsPage(@js(route('downloads.data')))">
        <div class="flex items-center gap-3 mb-4">
            <img src="/icons/gopeed.svg" alt="" class="w-10 h-10 shrink-0">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold">Downloads</h1>
                <p class="text-xs text-neutral-500 truncate">Sent to Gopeed from IPTV Exporter<span class="hidden sm:inline"> · updates every few seconds</span></p>
            </div>
            <a href="{{ config('services.gopeed.base_url') }}" target="_blank" rel="noopener" class="ml-auto shrink-0 text-sm text-accent whitespace-nowrap">Gopeed ↗</a>
        </div>

        {{-- First load --}}
        <p x-show="state === 'loading'" class="text-neutral-500 text-sm py-16 text-center">Loading downloads…</p>

        {{-- Gopeed unreachable --}}
        <div x-show="state === 'error'" x-cloak class="rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-sm">
            <p class="font-semibold text-red-300">Can't reach Gopeed</p>
            <p class="text-red-200/80 mt-1"><span x-text="error"></span> Check that Gopeed is running and <code class="text-xs">GOPEED_BASE_URL</code> is right. Retrying every 15 seconds…</p>
        </div>

        <div x-show="state === 'ok'" x-cloak>
            {{-- Tabs --}}
            <div class="flex gap-1.5 mb-4 overflow-x-auto no-scrollbar">
                <template x-for="t in [['active', 'Active'], ['done', 'Completed'], ['failed', 'Failed']]" :key="t[0]">
                    <button type="button" @click="tab = t[0]" class="shrink-0 px-3 sm:px-3.5 py-2 rounded-full text-sm font-medium border flex items-center gap-2"
                            :class="tab === t[0] ? 'bg-accent text-neutral-950 border-accent' : 'border-neutral-700 text-neutral-300 hover:border-neutral-500'">
                        <span x-text="t[1]"></span>
                        <span class="text-xs px-1.5 rounded-full"
                              :class="tab === t[0] ? 'bg-neutral-950/15' : (t[0] === 'failed' && counts.failed ? 'bg-red-500/20 text-red-300' : 'bg-neutral-800 text-neutral-400')"
                              x-text="counts[t[0]]"></span>
                    </button>
                </template>
            </div>

            <p x-show="tab === 'active' && counts.active" class="text-xs text-neutral-500 mb-3" x-text="summary"></p>

            {{-- Empty --}}
            <div x-show="!counts[tab]" class="text-center py-16 text-neutral-500">
                <img src="/icons/gopeed.svg" alt="" class="w-12 h-12 mx-auto mb-3 opacity-30 grayscale">
                <p x-text="{ active: 'Nothing downloading right now.', done: 'No finished downloads yet.', failed: 'No failed downloads. 🎉' }[tab]"></p>
                <p class="text-xs mt-1">Only files sent from IPTV Exporter appear here.</p>
            </div>

            {{-- Groups: a series show folder, or one movie --}}
            <div class="space-y-2">
                <template x-for="g in groups" :key="tab + g.key">
                    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden" :class="tab === 'failed' && 'border-red-500/30'">
                        <button type="button" x-show="g.series" @click="toggle(g)" class="w-full flex items-center gap-3 p-3 text-left hover:bg-neutral-800/50">
                            <svg class="w-4 h-4 shrink-0 text-neutral-500 transition" :class="expanded(g) && 'rotate-90'" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg>
                            <div class="min-w-0 flex-1">
                                <p class="font-medium truncate font-mono text-sm" x-text="g.key"></p>
                                <p class="text-xs text-neutral-500 truncate">
                                    <span class="text-neutral-400" x-text="g.root + '/'"></span>
                                    <span x-show="g.seasons" x-text="'· ' + g.seasons"></span>
                                    · <span x-text="`${g.doneAll} of ${g.totalAll} done`"></span>
                                    <span x-show="tab === 'active'" x-text="`· ${g.items.length} active`"></span>
                                    <span x-show="tab === 'failed'" class="text-red-400" x-text="`· ${g.items.length} failed`"></span>
                                </p>
                            </div>
                            <span x-show="tab === 'active'" class="text-xs tabular-nums text-neutral-300" x-text="pct(g.done, g.size) + '%'"></span>
                        </button>
                        <div x-show="g.series && tab === 'active'" class="h-1 bg-neutral-800 mx-3 mb-2 -mt-1 rounded overflow-hidden">
                            <div class="h-full bg-[#5dc76c] transition-all duration-700" :style="`width:${pct(g.done, g.size)}%`"></div>
                        </div>

                        <div x-show="!g.series || expanded(g)" :class="g.series && 'border-t border-neutral-800'">
                            <template x-for="t in g.items" :key="t.id">
                                <div class="px-3 py-2.5 border-b border-neutral-800/60 last:border-0" :class="g.series && 'pl-10'">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <p class="truncate text-sm font-mono" :class="t.status === 'error' ? 'text-red-300' : 'text-neutral-200'" x-text="t.name"></p>
                                        <span x-show="t.status === 'pause'" class="shrink-0 text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded bg-neutral-800 text-neutral-400">Paused</span>
                                        <span x-show="['wait', 'ready'].includes(t.status)" class="shrink-0 text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded bg-neutral-800 text-neutral-400">Queued</span>
                                        <span x-show="t.status === 'error'" class="shrink-0 text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded bg-red-500/15 text-red-300">Failed</span>
                                        <span x-show="t.status === 'running'" class="ml-auto shrink-0 text-xs tabular-nums text-neutral-400" x-text="pct(t.downloaded, t.size) + '%'"></span>
                                    </div>
                                    <p x-show="!g.series" class="text-xs text-neutral-500 truncate font-mono" x-text="'📁 ' + t.folder + '/'"></p>

                                    <div x-show="tab === 'active'">
                                        <div class="mt-1.5 h-1.5 rounded bg-neutral-800 overflow-hidden">
                                            <div class="h-full transition-all duration-700" :class="t.status === 'running' ? 'bg-[#5dc76c]' : 'bg-neutral-600'" :style="`width:${pct(t.downloaded, t.size)}%`"></div>
                                        </div>
                                        <p class="mt-1 text-xs text-neutral-500 tabular-nums flex gap-3">
                                            <span x-text="t.size ? `${bytes(t.downloaded)} / ${bytes(t.size)}` : bytes(t.downloaded)"></span>
                                            <span x-show="t.status === 'running'" x-text="`${bytes(t.speed)}/s`"></span>
                                            <span x-show="t.status === 'running' && eta(t)" class="ml-auto" x-text="eta(t) + ' left'"></span>
                                        </p>
                                    </div>
                                    <p x-show="tab === 'done'" class="mt-0.5 text-xs text-neutral-500 tabular-nums" x-text="`✓ ${bytes(t.size)} · finished ${ago(t.done_at || t.updated_at)}`"></p>
                                    <p x-show="tab === 'failed'" class="mt-0.5 text-xs text-neutral-500" x-text="`Stopped at ${pct(t.downloaded, t.size)}% · ${ago(t.updated_at)} · retry it in Gopeed`"></p>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
        <p class="text-xs text-neutral-600 mt-6">View only: pause, retry and delete in Gopeed. Downloads sent before this page existed aren't tagged and don't appear.</p>
    </div>
@endsection
