@php
    $section = 'grid gap-4 lg:grid-cols-[15rem_1fr] lg:gap-8 py-6 first:pt-0 last:pb-0';
    $v = fn ($k) => old($k, $values[$k]);
    $s = $stats;
    $pct = $s['percent'];
    // Gauge colour follows the alert levels: brand → amber at 80% → rose at 95%.
    $tone = $pct >= 95 ? 'text-danger' : ($pct >= 80 ? 'text-amber-700 dark:text-amber-400' : 'text-brand');
    $r = 52; $circ = 2 * M_PI * $r;
    $dash = $circ * min(100, $pct) / 100;
    $maxMonth = max(1, $s['months']->max('bytes'));
    $maxCourse = max(1, (int) $s['by_course']->max('bytes'));
    $hours = fn (int|float $sec) => bn((string) round($sec / 3600, $sec >= 36000 ? 0 : 1));
    $courseColors = ['bg-brand', 'bg-sky-500', 'bg-amber-500', 'bg-violet-500', 'bg-rose-500', 'bg-teal-500', 'bg-orange-500'];
@endphp

<x-layout.admin :title="__('media.heading')" :heading="__('media.heading')">
    <div class="max-w-6xl space-y-6">
        @if (! $configured)
            <x-ui.alert type="info">{{ __('media.intro') }}</x-ui.alert>
        @elseif (! $corsOk)
            <x-ui.alert type="warning">
                <p>{{ __('media.cors_needed') }}</p>
                <pre class="mt-2 text-xs bg-surface-raised border border-line rounded-xl p-3 overflow-x-auto" dir="ltr">{{ json_encode([['AllowedOrigins' => $origins, 'AllowedMethods' => ['PUT', 'GET', 'HEAD'], 'AllowedHeaders' => ['content-type'], 'ExposeHeaders' => ['ETag'], 'MaxAgeSeconds' => 3600]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </x-ui.alert>
        @endif

        {{-- ── Overview ─────────────────────────────────────────────── --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
            <x-ui.card>
                <div class="flex flex-col items-center text-center">
                    <div class="relative size-52">
                        <svg viewBox="0 0 120 120" class="size-full -rotate-90" aria-hidden="true">
                            <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="currentColor" stroke-width="12" class="text-line/70" />
                            <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="currentColor" stroke-width="12" stroke-linecap="round"
                                    class="{{ $tone }} storage-ring" style="--dash: {{ round($dash, 2) }}; --circ: {{ round($circ, 2) }}"
                                    stroke-dasharray="{{ round($dash, 2) }} {{ round($circ, 2) }}" />
                        </svg>
                        <div class="absolute inset-0 grid place-content-center">
                            <span class="text-4xl font-black tabular-nums {{ $tone }}">{{ bn((string) $pct) }}%</span>
                            <span class="text-xs text-muted mt-1">{{ __('media.used_label') }}</span>
                        </div>
                    </div>
                    <p class="mt-4 text-lg font-bold text-ink tabular-nums">{{ \App\Models\MediaFile::formatBytes($s['used']) }} <span class="text-muted font-normal">/ {{ \App\Models\MediaFile::formatBytes($s['quota']) }}</span></p>
                    <p class="text-sm text-muted mt-1">{{ __('media.free_left', ['free' => \App\Models\MediaFile::formatBytes($s['free'])]) }}</p>
                    <div class="mt-4 w-full rounded-2xl bg-brand-tint px-4 py-3 text-sm text-brand-strong">
                        {{ __('media.hours_left', ['hours' => $hours($s['hours_left'] * 3600)]) }}
                    </div>
                </div>
            </x-ui.card>

            <div class="space-y-6">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach ([
                        ['icon' => 'volume', 'label' => __('media.stat_files'), 'value' => bn($s['files']), 'tint' => 'from-orange-400 to-amber-600'],
                        ['icon' => 'clock', 'label' => __('media.stat_hours'), 'value' => $hours($s['seconds']), 'tint' => 'from-sky-400 to-blue-600'],
                        ['icon' => 'courses', 'label' => __('media.stat_courses'), 'value' => bn($s['by_course']->count()), 'tint' => 'from-emerald-500 to-emerald-700'],
                        ['icon' => 'archive', 'label' => __('media.stat_unused'), 'value' => \App\Models\MediaFile::formatBytes($s['unattached_bytes']), 'tint' => 'from-slate-400 to-slate-600'],
                    ] as $tile)
                        <x-ui.card :padded="false" class="p-4">
                            <span class="inline-grid place-items-center size-9 rounded-xl bg-gradient-to-br {{ $tile['tint'] }} text-white shadow-sm"><x-ui.icon :name="$tile['icon']" class="w-5 h-5" /></span>
                            <p class="mt-3 text-2xl font-black text-ink tabular-nums">{{ $tile['value'] }}</p>
                            <p class="text-xs text-muted">{{ $tile['label'] }}</p>
                        </x-ui.card>
                    @endforeach
                </div>

                <x-ui.card>
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="font-bold text-ink">{{ __('media.by_month') }}</h2>
                        <span class="text-xs text-muted">{{ __('media.last_six_months') }}</span>
                    </div>
                    <div class="flex items-end gap-3 h-40">
                        @foreach ($s['months'] as $m)
                            @php $h = $m['bytes'] > 0 ? max(4, round($m['bytes'] / $maxMonth * 100)) : 0; @endphp
                            <div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end" title="{{ bn($m['files']) }} · {{ \App\Models\MediaFile::formatBytes($m['bytes']) }}">
                                <span class="text-xs text-muted tabular-nums">{{ $m['bytes'] ? \App\Models\MediaFile::formatBytes($m['bytes']) : '' }}</span>
                                <div class="w-full max-w-12 rounded-t-xl bg-gradient-to-t from-brand to-brand/60 storage-bar" style="height: {{ $h }}%"></div>
                                <span class="text-xs text-ink">{{ $m['label']->locale(app()->getLocale())->translatedFormat('M') }}</span>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Per course --}}
            <x-ui.card>
                <h2 class="font-bold text-ink mb-4">{{ __('media.by_course') }}</h2>
                @forelse ($s['by_course'] as $i => $c)
                    <div class="mb-4 last:mb-0">
                        <div class="flex items-center justify-between text-sm mb-1.5">
                            <span class="font-semibold text-ink truncate">{{ $c->title }}</span>
                            <span class="text-muted tabular-nums shrink-0 ms-3">{{ bn($c->files) }} · {{ \App\Models\MediaFile::formatBytes((int) $c->bytes) }}@if ($c->seconds >= 360) · {{ __('media.hours_short', ['h' => $hours((int) $c->seconds)]) }}@endif</span>
                        </div>
                        <div class="h-2.5 rounded-full bg-line/60 overflow-hidden">
                            <div class="h-full rounded-full {{ $courseColors[$i % count($courseColors)] }} storage-bar-x" style="width: {{ max(2, round($c->bytes / $maxCourse * 100)) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('media.nothing_yet') }}</p>
                @endforelse
            </x-ui.card>

            {{-- Recent uploads --}}
            <x-ui.card>
                <h2 class="font-bold text-ink mb-4">{{ __('media.recent') }}</h2>
                <ul class="divide-y divide-line">
                    @forelse ($s['recent'] as $f)
                        <li class="py-2.5 first:pt-0 last:pb-0 flex items-center gap-3">
                            <span class="grid place-items-center size-9 rounded-xl bg-brand-tint text-brand shrink-0"><x-ui.icon name="volume" class="w-4 h-4" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-ink truncate">{{ $f->lessons->first()?->title ?? $f->original_name }}</p>
                                <p class="text-xs text-muted truncate">{{ $f->lessons->first()?->course?->title ?? __('media.unattached') }} · {{ bn($f->completed_at?->diffForHumans()) }}</p>
                            </div>
                            <span class="text-xs text-muted tabular-nums shrink-0">{{ $f->sizeLabel() }}@if ($f->durationLabel())<br>{{ $f->durationLabel() }}@endif</span>
                        </li>
                    @empty
                        <li class="text-sm text-muted">{{ __('media.nothing_yet') }}</li>
                    @endforelse
                </ul>
            </x-ui.card>
        </div>

        {{-- Unused files --}}
        @if ($s['unattached']->isNotEmpty())
            <x-ui.card>
                <h2 class="font-bold text-ink">{{ __('media.unused_heading') }}</h2>
                <p class="text-sm text-muted mt-1 mb-4">{{ __('media.unused_hint') }}</p>
                <ul class="divide-y divide-line">
                    @foreach ($s['unattached'] as $f)
                        <li class="py-2.5 flex items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm text-ink truncate">{{ $f->original_name }}</p>
                                <p class="text-xs text-muted">{{ $f->sizeLabel() }} · {{ bn($f->completed_at?->diffForHumans()) }}@if ($f->live_class_id) · {{ __('live.rec_unpublished') }}@endif</p>
                            </div>
                            <form method="POST" action="{{ route('admin.audio-storage.files.destroy', $f) }}" data-confirm="{{ __('media.delete_confirm', ['name' => $f->original_name]) }}">
                                @csrf @method('DELETE')
                                <x-ui.button type="submit" variant="ghost" size="sm"><x-ui.icon name="trash" class="w-4 h-4" /> {{ __('media.delete') }}</x-ui.button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif

        {{-- ── Connection ───────────────────────────────────────────── --}}
        <x-ui.card>
            <form method="POST" action="{{ route('admin.audio-storage.update') }}" class="divide-y divide-line" autocomplete="off">
                @csrf @method('PUT')

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink flex items-center gap-2">{{ __('media.connection_heading') }}
                            @if ($configured)
                                <x-ui.badge :color="$corsOk ? 'success' : 'warning'">{{ $corsOk ? __('media.status_ready') : __('media.status_partial') }}</x-ui.badge>
                            @else
                                <x-ui.badge color="neutral">{{ __('media.status_off') }}</x-ui.badge>
                            @endif
                        </h2>
                        <p class="text-sm text-muted mt-1">{{ __('media.connection_hint') }}</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-ui.field :label="__('media.account_id')" name="r2_account_id" class="sm:col-span-2" :hint="__('media.account_id_hint')">
                            <x-ui.input name="r2_account_id" :value="$v('r2_account_id')" dir="ltr" spellcheck="false" placeholder="0123456789abcdef0123456789abcdef" />
                        </x-ui.field>
                        <x-ui.field :label="__('media.access_key_id')" name="r2_access_key_id">
                            <x-ui.input name="r2_access_key_id" :value="$v('r2_access_key_id')" dir="ltr" spellcheck="false" />
                        </x-ui.field>
                        <x-ui.field :label="__('media.secret')" name="r2_secret_access_key" :hint="$hasSecret ? __('media.secret_kept') : __('media.secret_none')">
                            <x-ui.input name="r2_secret_access_key" type="password" autocomplete="new-password" dir="ltr" :placeholder="$hasSecret ? '••••••••' : ''" />
                        </x-ui.field>
                        <x-ui.field :label="__('media.bucket')" name="r2_bucket">
                            <x-ui.input name="r2_bucket" :value="$v('r2_bucket')" dir="ltr" spellcheck="false" placeholder="masudalimi-audio" />
                        </x-ui.field>
                        <x-ui.field :label="__('media.public_url')" name="r2_public_url" :hint="__('media.public_url_hint')">
                            <x-ui.input name="r2_public_url" :value="$v('r2_public_url')" dir="ltr" placeholder="https://audio.masudalimi.com" />
                        </x-ui.field>
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('media.limits_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('media.limits_hint') }}</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-ui.field :label="__('media.quota_gb')" name="r2_quota_gb">
                            <x-ui.input name="r2_quota_gb" type="number" min="1" :value="$v('r2_quota_gb')" />
                        </x-ui.field>
                        <x-ui.field :label="__('media.max_file_mb')" name="r2_max_file_mb">
                            <x-ui.input name="r2_max_file_mb" type="number" min="1" :value="$v('r2_max_file_mb')" />
                        </x-ui.field>
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-3 pt-5">
                    <x-ui.button type="submit">{{ __('media.save_connect') }}</x-ui.button>
                </div>
            </form>

            @if ($configured)
                <div class="flex flex-wrap gap-3 border-t border-line pt-5 mt-5">
                    <form method="POST" action="{{ route('admin.audio-storage.test') }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('media.test') }}</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('admin.audio-storage.recount') }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary"><x-ui.icon name="gauge" class="w-4 h-4" /> {{ __('media.recount') }}</x-ui.button>
                    </form>
                    @if ($s['bucket_bytes'] !== null)
                        <p class="text-xs text-muted self-center">{{ __('media.bucket_count', [
                            'files' => bn((int) $s['bucket_objects']),
                            'size' => \App\Models\MediaFile::formatBytes((int) $s['bucket_bytes']),
                            'when' => bn($s['bucket_counted_at']?->diffForHumans()),
                        ]) }}</p>
                    @endif
                </div>
            @endif
        </x-ui.card>

        {{-- Setup guide --}}
        <x-ui.card>
            <details @if (! $configured) open @endif>
                <summary class="font-bold text-ink cursor-pointer">{{ __('media.guide_heading') }}</summary>
                <ol class="mt-4 space-y-3 text-sm text-ink list-decimal ps-5 leading-relaxed">
                    @foreach (__('media.guide_steps') as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
            </details>
        </x-ui.card>

        {{-- ── Live audio (Cloudflare Realtime) and recording ──────── --}}
        @include('admin._live-audio', $live)
    </div>
</x-layout.admin>
