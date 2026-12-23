<x-layout.admin :title="$form->title" :heading="__('feedback.edit_heading')">
    <div class="max-w-3xl mx-auto">
        <div class="mb-4">
            <x-ui.button :href="route('admin.feedback.index')" variant="ghost" size="sm">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('feedback.heading') }}
            </x-ui.button>
        </div>

        <x-ui.card class="mb-5">
            <div class="flex flex-wrap items-center gap-3 mb-3">
                @include('admin.feedback._status', ['form' => $form])
                <span class="text-sm text-muted tabular-nums">{{ __('feedback.responses_count', ['n' => bn($form->responses()->count())]) }}</span>
                @if ($form->closes_at)<span class="text-xs text-muted">· {{ __('feedback.closes_on', ['date' => dt_label($form->closes_at)]) }}</span>@endif
            </div>
            @error('status')<x-ui.alert type="error" class="mb-3">{{ $message }}</x-ui.alert>@enderror
            @include('admin.feedback._actions', ['form' => $form, 'showEdit' => false])
            @if ($form->status === 'draft')
                <p class="text-xs text-muted mt-3">{{ __('feedback.draft_hint') }}</p>
            @endif

            {{-- Who receives it --}}
            <p class="mt-3 text-xs text-muted flex flex-wrap items-center gap-1.5">
                <x-ui.icon name="students" class="w-3.5 h-3.5" />
                @if ($form->audience === 'course')
                    {{ __('feedback.audience_summary_course', ['course' => $form->course?->title ?? '—', 'n' => bn($form->audienceQuery()->count())]) }}
                @elseif ($form->audience === 'selected')
                    {{ __('feedback.audience_summary_selected', ['n' => bn($form->audienceQuery()->count())]) }}
                @else
                    {{ __('feedback.audience_summary_all', ['n' => bn($form->audienceQuery()->count())]) }}
                @endif
            </p>

            {{-- THE one share link (/f/{slug}): no login when the form is open to anyone, else students log in first. --}}
            @if ($form->slug)
                <div class="mt-4 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-3.5"
                     x-data="{ copied: false, editing: {{ $errors->has('slug') ? 'true' : 'false' }} }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-ink flex items-center gap-1.5"><x-ui.icon name="share" class="w-4 h-4 text-emerald-600" /> {{ __('feedback.share_link') }}</p>
                        <button type="button" x-show="!editing" @click="editing = true" class="tap text-xs font-semibold text-brand hover:underline gap-1"><x-ui.icon name="edit" class="w-3.5 h-3.5" /> {{ __('feedback.slug_edit') }}</button>
                    </div>
                    <div x-show="!editing" class="mt-2 flex flex-col sm:flex-row gap-2">
                        <input type="text" readonly value="{{ urldecode($form->shareUrl()) }}" x-ref="share" aria-label="{{ __('feedback.share_link_label') }}" @focus="$el.select()"
                               class="flex-1 min-w-0 rounded-lg bg-card border border-line px-3 py-2 text-sm text-ink">
                        <div class="flex gap-2">
                            <x-ui.button type="button" size="sm"
                                         @click="navigator.clipboard.writeText($refs.share.value).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                <x-ui.icon name="document" class="w-4 h-4" /> <span x-text="copied ? @js(__('feedback.copied')) : @js(__('feedback.copy_link'))"></span>
                            </x-ui.button>
                            <x-ui.button :href="'https://wa.me/?text='.rawurlencode($form->title.' — '.urldecode($form->shareUrl()))" target="_blank" rel="noopener" variant="secondary" size="sm">WhatsApp</x-ui.button>
                        </div>
                    </div>
                    <form x-show="editing" x-cloak method="POST" action="{{ route('admin.feedback.slug', $form) }}" class="mt-2">
                        @csrf @method('PUT')
                        <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
                            <div class="flex-1 min-w-0 flex items-center rounded-lg bg-card border border-line focus-within:border-brand overflow-hidden">
                                <span class="ps-3 text-sm text-muted whitespace-nowrap" dir="ltr">{{ preg_replace('#^https?://#', '', url('f')) }}/</span>
                                <input type="text" name="slug" value="{{ old('slug', $form->slug) }}" maxlength="150" dir="ltr"
                                       pattern="[A-Za-z0-9 _\-]*" title="{{ __('feedback.slug_english_only') }}"
                                       autocapitalize="off" autocomplete="off" spellcheck="false" placeholder="ramadan-feedback"
                                       class="flex-1 min-w-0 bg-transparent outline-none px-1 py-2 text-sm text-ink">
                            </div>
                            <div class="flex gap-2">
                                <x-ui.button type="submit" size="sm">{{ __('feedback.slug_save') }}</x-ui.button>
                                <x-ui.button type="button" variant="ghost" size="sm" @click="editing = false">{{ __('feedback.cancel') }}</x-ui.button>
                            </div>
                        </div>
                        @error('slug')<p class="text-xs text-danger mt-1">{{ $message }}</p>@enderror
                        <p class="text-xs text-muted mt-1">
                            {{ __('feedback.slug_hint') }}
                            <button type="submit" name="slug" value="" formnovalidate class="tap font-semibold text-brand hover:underline">{{ __('feedback.slug_auto') }}</button>
                        </p>
                    </form>
                    <p class="mt-2 text-xs text-ink flex items-start gap-1.5">
                        <x-ui.icon :name="$form->is_public ? 'share' : 'students'" class="w-3.5 h-3.5 mt-0.5 shrink-0 text-emerald-600" />
                        <span>{{ $form->is_public ? ($form->is_anonymous ? __('feedback.share_mode_anonymous') : __('feedback.share_mode_public')) : __('feedback.share_mode_students') }}</span>
                    </p>
                    <p class="mt-1 text-xs text-muted">
                        {{ $form->status === 'draft' ? __('feedback.share_link_draft') : __('feedback.share_link_hint') }}
                    </p>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.feedback.save-template', $form) }}" class="mt-3">
                @csrf
                <button type="submit" class="tap text-xs font-semibold text-brand hover:underline gap-1"><x-ui.icon name="document" class="w-3.5 h-3.5" /> {{ __('feedback.save_as_template') }}</button>
            </form>
        </x-ui.card>

        @include('admin.feedback._builder', ['action' => route('admin.feedback.update', $form), 'method' => 'PUT', 'locked' => $locked])
    </div>
</x-layout.admin>
