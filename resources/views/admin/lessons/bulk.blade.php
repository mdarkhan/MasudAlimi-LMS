@php
    $cfg = [
        'courses' => $courses,
        'selected' => $selected,
        'csrf' => csrf_token(),
        'beginUrl' => route('admin.audio-uploads.store'),
        'completeUrl' => route('admin.audio-uploads.complete', ['media' => '__ID__']),
        'cancelUrl' => route('admin.audio-uploads.destroy', ['media' => '__ID__']),
        'saveUrl' => route('admin.lessons.bulk.store'),
        'youtubeUrl' => route('admin.lessons.bulk.youtube'),
        'types' => $storage['types'],
        'maxBytes' => $storage['max_bytes'],
        'free' => $storage['free_bytes'],
        'corsOk' => $storage['cors_ok'],
        't' => [
            'badType' => __('media.bad_type', ['types' => implode(', ', $storage['types'])]),
            'tooBig' => __('media.too_big', ['max' => $storage['max_label']]),
            'failed' => __('media.upload_failed'),
            'offline' => __('media.offline'),
            'cors' => __('media.upload_failed_cors'),
            'session' => __('lessons.bulk_session'),
            'need' => __('lessons.bulk_w_need'),
            'dup' => __('lessons.bulk_w_dup'),
            'guess' => __('lessons.bulk_w_guess'),
            'exists' => __('lessons.bulk_w_exists'),
            'replaceAudio' => __('lessons.bulk_w_replace_audio'),
            'replaceVideo' => __('lessons.bulk_w_replace_video'),
            'noTitle' => __('lessons.bulk_w_no_title'),
            'skipped' => __('lessons.bulk_skipped'),
            'badLinks' => __('lessons.bulk_links_bad'),
            'manyLinks' => __('lessons.bulk_links_many'),
            'example' => __('lessons.bulk_prefix_hint'),
            'classes' => __('lessons.bulk_n_classes'),
            'free' => __('lessons.bulk_free'),
            'progress' => __('lessons.bulk_progress'),
            'doneN' => __('lessons.bulk_done'),
            'failedN' => __('lessons.bulk_failed_n'),
            'publishAll' => __('lessons.bulk_publish_all'),
        ],
    ];
    $field = 'w-full rounded-xl bg-surface-raised text-ink border border-line px-3 py-2 text-base sm:text-sm outline-none transition-colors focus:border-brand focus:ring-4 focus:ring-brand/15';
@endphp

<x-layout.admin :title="__('lessons.bulk_heading')" :heading="__('lessons.bulk_heading')">
    <x-ui.breadcrumbs :items="[__('nav.lessons') => route('admin.lessons.index'), __('lessons.bulk_button') => null]" class="mb-5" />

    <div x-data="bulkLessons(@js($cfg))" class="space-y-5">
        <x-ui.card>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="block text-sm font-semibold text-ink mb-1.5">{{ __('lessons.bulk_course') }}</span>
                    <select x-model="courseId" @change="chooseCourse()" :disabled="started" class="{{ $field }} py-2.5 disabled:opacity-60">
                        <option value="">{{ __('lessons.bulk_course_pick') }}</option>
                        @foreach ($courses as $c)<option value="{{ $c['id'] }}">{{ $c['title'] }}</option>@endforeach
                    </select>
                </label>
                <label class="block" x-show="course" x-cloak>
                    <span class="block text-sm font-semibold text-ink mb-1.5">{{ __('lessons.bulk_prefix') }}</span>
                    <input type="text" x-model="prefix" @input="open.forEach((r) => settle(r))" :disabled="running" maxlength="120" class="{{ $field }} py-2.5 disabled:opacity-60">
                    <span class="block text-xs text-muted mt-1" x-text="t.example.replace(':example', example())"></span>
                </label>
            </div>
        </x-ui.card>

        {{-- Sources --}}
        <div class="grid gap-5 lg:grid-cols-2" x-show="course && ! running" x-cloak>
            <x-ui.card>
                @if ($storage['configured'])
                    <input type="file" multiple x-ref="files" class="hidden" accept="audio/*,.m4a,.mp3,.aac,.ogg,.oga,.opus,.wav,.webm,.flac" @change="picked($event)">
                    <button type="button" @click="$refs.files.click()" :disabled="reading"
                            @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop($event)"
                            :class="dragging ? 'border-brand bg-brand-tint' : 'border-line hover:border-brand/50 hover:bg-brand-tint/40'"
                            class="press w-full h-full min-h-44 rounded-2xl border-2 border-dashed p-5 text-center transition-colors">
                        <span class="mx-auto grid place-items-center size-12 rounded-full bg-brand text-brand-ink"><x-ui.icon name="import" class="w-5 h-5" /></span>
                        <span class="block mt-3 font-bold text-ink" x-text="reading ? @js(__('lessons.bulk_reading')) : @js(__('lessons.bulk_drop'))"></span>
                        <span class="block text-xs text-muted mt-1">{{ __('lessons.bulk_drop_hint', ['max' => bn($storage['max_label'])]) }}</span>
                        <span class="block text-xs text-muted mt-2">{{ __('lessons.bulk_name_tip') }}</span>
                    </button>
                @else
                    <div class="grid place-items-center h-full min-h-44 text-center text-sm text-muted">
                        <div>
                            <p>{{ __('media.form_not_ready') }}</p>
                            @if (auth()->user()?->hasRole(\App\Models\Role::SUPER_ADMIN))
                                <x-ui.button :href="route('admin.audio-storage.index')" variant="secondary" size="sm" class="mt-3">{{ __('media.form_setup') }}</x-ui.button>
                            @endif
                        </div>
                    </div>
                @endif
            </x-ui.card>
            <x-ui.card>
                <label class="block">
                    <span class="flex items-center gap-1.5 text-sm font-semibold text-ink mb-1.5"><x-ui.icon name="video" class="w-4 h-4 text-brand" /> {{ __('lessons.bulk_links') }}</span>
                    <textarea x-model="links" rows="4" dir="ltr" placeholder="{{ __('lessons.bulk_links_ph') }}" class="{{ $field }} resize-y"></textarea>
                </label>
                <button type="button" @click="addLinks()" :disabled="fetching || ! links.trim()"
                        class="press mt-3 rounded-xl border border-line px-4 py-2 text-sm font-semibold text-ink hover:border-brand hover:text-brand disabled:opacity-50"
                        x-text="fetching ? @js(__('lessons.bulk_links_busy')) : @js(__('lessons.bulk_links_add'))"></button>
            </x-ui.card>
        </div>

        <p x-show="notice" x-cloak x-text="notice" role="status" class="rounded-xl bg-amber-50 dark:bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-200 break-words"></p>

        {{-- The list --}}
        <div x-show="rows.length" x-cloak>
            <div class="flex items-center justify-between gap-3 mb-2">
                <h2 class="font-bold text-ink">{{ __('lessons.bulk_list') }}</h2>
                <button type="button" x-show="! running && open.length" @click="clear()" class="text-sm text-muted hover:text-rose-600">{{ __('lessons.bulk_clear') }}</button>
            </div>
            <div class="rounded-2xl border border-line bg-card divide-y divide-line">
                <template x-for="row in rows" :key="row.key">
                    <div class="p-3 sm:p-4" :class="row.action === 'skip' && row.state !== 'done' && 'opacity-60'">
                        {{-- Editable --}}
                        <template x-if="! running && row.state !== 'done'">
                            <div class="grid grid-cols-[4.5rem_minmax(0,1fr)_2.25rem] md:grid-cols-[4.5rem_minmax(0,1fr)_11.5rem_2.25rem] gap-2 items-center">
                                <input type="text" inputmode="numeric" :value="row.num ? digits(row.num) : ''" @change="setNumber(row, $event.target.value)" aria-label="{{ __('lessons.bulk_number') }}"
                                       class="{{ $field }} text-center font-bold tabular-nums" :class="problem(row) && '!border-rose-500'">
                                <div class="min-w-0">
                                    <input x-show="row.action === 'create'" type="text" maxlength="200" :value="row.title" @change="setTitle(row, $event.target.value)" aria-label="{{ __('lessons.bulk_title') }}" class="{{ $field }}">
                                    <p x-show="row.action !== 'create'" class="truncate px-1 text-sm font-semibold text-ink" x-text="existingById(row)?.title"></p>
                                </div>
                                <button type="button" @click="remove(row)" aria-label="{{ __('lessons.bulk_remove') }}" title="{{ __('lessons.bulk_remove') }}"
                                        class="press grid place-items-center size-9 rounded-full text-muted hover:text-rose-600 hover:bg-rose-500/10 md:order-last"><x-ui.icon name="close" class="w-4 h-4" /></button>
                                <div class="col-span-3 md:col-span-1"><input type="date" x-model="row.date" aria-label="{{ __('lessons.bulk_date') }}" class="{{ $field }}"></div>
                            </div>
                        </template>
                        {{-- Sending / finished --}}
                        <template x-if="running || row.state === 'done'">
                            <div class="flex items-center gap-3">
                                <p class="min-w-0 flex-1 truncate text-sm font-semibold text-ink" x-text="row.action === 'create' || row.state === 'done' ? row.title : existingById(row)?.title"></p>
                                <span class="shrink-0 text-xs text-muted tabular-nums">
                                    <span x-show="row.state === 'waiting'">{{ __('lessons.bulk_waiting') }}</span>
                                    <span x-show="row.state === 'uploading'" class="font-bold text-brand" x-text="digits(row.progress) + '%'"></span>
                                    <span x-show="row.state === 'saving'">{{ __('lessons.bulk_saving') }}</span>
                                    <a x-show="row.state === 'done'" :href="row.url" target="_blank" class="inline-flex items-center gap-1 font-semibold text-brand hover:underline"><x-ui.icon name="check" class="w-3.5 h-3.5" /> {{ __('lessons.bulk_saved') }}</a>
                                </span>
                            </div>
                        </template>

                        <div x-show="row.state === 'uploading'" class="mt-2 h-1.5 rounded-full bg-line/70 overflow-hidden"><div class="h-full rounded-full bg-brand transition-[width] duration-300" :style="`width: ${row.progress}%`"></div></div>

                        <div x-show="row.state !== 'done'" class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-muted">
                            <template x-if="row.audio">
                                <span class="flex items-center gap-1.5 min-w-0 max-w-full"><x-ui.icon name="volume" class="w-3.5 h-3.5 shrink-0 text-brand" /><span class="truncate" x-text="row.audio.name"></span>
                                    <span class="shrink-0 tabular-nums" x-text="[row.audio.seconds ? timeLabel(row.audio.seconds) : '', bytesLabel(row.audio.size)].filter(Boolean).join(' · ')"></span></span>
                            </template>
                            <template x-if="row.video">
                                <a :href="row.video.link" target="_blank" rel="noopener" class="flex items-center gap-1.5 min-w-0 max-w-full hover:text-brand"><x-ui.icon name="video" class="w-3.5 h-3.5 shrink-0 text-brand" /><span class="truncate" x-text="row.video.title || row.video.link"></span></a>
                            </template>
                            <template x-if="existingById(row) && ! running">
                                <select x-model="row.action" @change="settle(row)" class="rounded-lg border border-line bg-surface-raised py-1 ps-2 text-xs font-semibold text-ink" aria-label="{{ __('ui.status') }}">
                                    <option value="attach">{{ __('lessons.bulk_do_attach') }}</option>
                                    <option value="skip">{{ __('lessons.bulk_do_skip') }}</option>
                                    <option value="create">{{ __('lessons.bulk_do_create') }}</option>
                                </select>
                            </template>
                        </div>
                        <p x-show="! running && row.state !== 'done' && notes(row)" x-text="notes(row)" class="mt-1.5 text-xs text-amber-700 dark:text-amber-300"></p>
                        <p x-show="! running && problem(row)" x-text="problem(row)" class="mt-1.5 text-xs font-semibold text-rose-600 dark:text-rose-400"></p>
                        <p x-show="row.state === 'error'" x-text="row.error" class="mt-1.5 text-xs font-semibold text-rose-600 dark:text-rose-400"></p>
                    </div>
                </template>
            </div>
        </div>

        {{-- Start / progress / result --}}
        <x-ui.card x-show="rows.length" x-cloak>
            <template x-if="running">
                <div>
                    <div class="flex items-center justify-between gap-3">
                        <p class="font-bold text-ink tabular-nums" x-text="fill(t.progress, { total: done.length + active.length, done: done.length })"></p>
                        <button type="button" @click="stop()" :disabled="stopping" class="press rounded-xl border border-line px-4 py-2 text-sm font-semibold text-ink hover:border-rose-500 hover:text-rose-600 disabled:opacity-50">{{ __('lessons.bulk_stop') }}</button>
                    </div>
                    <div class="mt-3 h-2.5 rounded-full bg-line/70 overflow-hidden"><div class="h-full rounded-full bg-brand transition-[width] duration-300" :style="`width: ${overall}%`"></div></div>
                    <p class="mt-2 text-xs text-muted">{{ __('media.keep_open') }}</p>
                </div>
            </template>
            <div x-show="! running && done.length" class="flex flex-wrap items-center gap-3">
                <p class="me-auto flex items-center gap-2 font-bold text-ink"><span class="grid place-items-center size-8 rounded-full bg-brand text-brand-ink"><x-ui.icon name="check" class="w-4 h-4" /></span><span x-text="fill(t.doneN, { n: done.length })"></span></p>
                <form method="POST" action="{{ route('admin.lessons.bulk.publish') }}" x-show="drafts.length" data-confirm="{{ __('lessons.bulk_publish_confirm') }}">
                    @csrf
                    <template x-for="id in drafts" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
                    <x-ui.button type="submit"><span x-text="fill(t.publishAll, { n: drafts.length })"></span></x-ui.button>
                </form>
                <a :href="@js(route('admin.lessons.index')) + '?course=' + (course?.slug ?? '')" class="press rounded-xl border border-line px-4 py-2.5 text-sm font-semibold text-ink hover:border-brand">{{ __('lessons.bulk_see') }}</a>
            </div>
            <div x-show="! running && open.length" class="flex flex-wrap items-center gap-x-5 gap-y-3" :class="done.length && 'mt-4 pt-4 border-t border-line'">
                <div class="me-auto">
                    <p class="font-bold text-ink tabular-nums"><span x-text="fill(t.classes, { n: active.length })"></span><span x-show="bytes" x-text="' · ' + bytesLabel(bytes)"></span></p>
                    <p x-show="bytes" class="text-xs text-muted" x-text="t.free.replace(':size', bytesLabel(free))"></p>
                    <p x-show="noSpace" class="text-xs font-semibold text-rose-600 dark:text-rose-400">{{ __('lessons.bulk_no_space') }}</p>
                    <p x-show="blocked" class="text-xs font-semibold text-rose-600 dark:text-rose-400">{{ __('lessons.bulk_fix') }}</p>
                    <p x-show="failed.length" class="text-xs font-semibold text-rose-600 dark:text-rose-400" x-text="fill(t.failedN, { n: failed.length })"></p>
                </div>
                <label class="flex items-start gap-2 text-sm text-ink cursor-pointer">
                    <input type="checkbox" x-model="publish" class="mt-0.5 rounded border-line text-brand">
                    <span>{{ __('lessons.bulk_publish_now') }}<span class="block text-xs text-muted">{{ __('lessons.bulk_publish_now_hint') }}</span></span>
                </label>
                <button type="button" @click="start()" :disabled="! canStart" class="press rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-brand-ink disabled:opacity-50"
                        x-text="failed.length ? @js(__('lessons.bulk_retry')) : @js(__('lessons.bulk_start'))"></button>
            </div>
        </x-ui.card>
    </div>
</x-layout.admin>
