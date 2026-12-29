@php
    $when = fn ($d) => dt_label($d);
@endphp

<x-layout.admin :title="__('announcements.heading')" :heading="__('announcements.heading')">
    <p class="text-sm text-muted mb-4 max-w-3xl">{{ __('announcements.intro') }}</p>

    <x-ui.card class="mb-6">
        <div x-data="{ audience: @js(old('audience', 'all')), course: @js((string) old('course_id', $courses->first()?->id)), counts: @js($counts),
                      get n() { return this.audience === 'all' ? this.counts.all : (this.counts[this.audience + '_' + this.course] ?? 0) },
                      num(n) { return @js(app()->getLocale() !== 'en') ? String(n).replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]) : String(n) } }">
            <form method="POST" action="{{ route('admin.announcements.store') }}" class="space-y-4"
                  :data-confirm="@js(__('announcements.confirm', ['n' => '__N__'])).replace('__N__', num(n))">
                @csrf
                <x-ui.field :label="__('announcements.title')" name="title" :required="true">
                    <x-ui.input name="title" value="{{ old('title') }}" maxlength="200" required />
                </x-ui.field>
                <x-ui.field :label="__('announcements.body')" name="body" :required="true" :hint="__('announcements.body_hint')">
                    <x-ui.rich-editor name="body" :value="\App\Support\RichText::toHtml(old('body'))" :label="__('announcements.body')" :colors="true" min-height="min-h-[9rem]" />
                </x-ui.field>
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-ink">{{ __('announcements.tone') }}</legend>
                    <div class="flex flex-wrap gap-2.5">
                        @foreach (\App\Support\MailLook::ANNOUNCEMENT_TONES as $tone)
                            <label class="cursor-pointer" title="{{ __('ui.color_'.$tone) }}">
                                <input type="radio" name="tone" value="{{ $tone }}" class="peer sr-only" aria-label="{{ __('ui.color_'.$tone) }}" @checked(old('tone', 'green') === $tone)>
                                <span class="grid h-10 w-10 place-items-center rounded-full text-transparent ring-offset-2 ring-offset-card peer-checked:text-white peer-checked:ring-2 peer-checked:ring-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand"
                                      style="background: {{ \App\Support\MailLook::TONES[$tone]['main'] }}"><x-ui.icon name="check" class="w-5 h-5" /></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <x-ui.field :label="__('announcements.link')" name="link" :hint="__('announcements.link_hint')">
                    <x-ui.input name="link" type="url" value="{{ old('link') }}" placeholder="https://" dir="ltr" />
                </x-ui.field>
                <div class="grid sm:grid-cols-2 gap-4">
                    <x-ui.field :label="__('announcements.audience')" name="audience">
                        <x-ui.select name="audience" x-model="audience">
                            <option value="all">{{ __('announcements.audience_all') }}</option>
                            @if ($courses->isNotEmpty())
                                <option value="course">{{ __('announcements.audience_course') }}</option>
                                <option value="except_course">{{ __('announcements.audience_except_course') }}</option>
                            @endif
                        </x-ui.select>
                    </x-ui.field>
                    <div x-show="audience !== 'all'" x-cloak>
                        <x-ui.field :label="__('announcements.course')" name="course_id">
                            <x-ui.select name="course_id" x-model="course">
                                @foreach ($courses as $c)<option value="{{ $c->id }}">{{ $c->title }}</option>@endforeach
                            </x-ui.select>
                        </x-ui.field>
                    </div>
                </div>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="hidden" name="send_email" value="0">
                    <input type="checkbox" name="send_email" value="1" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked(old('send_email', true))>
                    <span>
                        <span class="block font-semibold text-ink text-sm">{{ __('announcements.send_email') }}</span>
                        <span class="block text-xs text-muted mt-0.5">{{ __('announcements.email_note', ['n' => bn($withEmail)]) }}</span>
                    </span>
                </label>
                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <span class="text-sm font-semibold text-brand tabular-nums" x-text="@js(__('announcements.recipients_preview', ['n' => '__N__'])).replace('__N__', num(n))"></span>
                    <x-ui.button type="submit" ::disabled="n === 0"><x-ui.icon name="send" class="w-4 h-4" /> {{ __('announcements.send') }}</x-ui.button>
                </div>
            </form>
        </div>
    </x-ui.card>

    <h2 class="font-bold text-ink mb-3">{{ __('announcements.history') }}</h2>
    @if ($history->isEmpty())
        <x-ui.card><x-ui.empty :title="__('announcements.none')" /></x-ui.card>
    @else
        <div class="space-y-3">
            @foreach ($history as $a)
                @php $ec = $emailCounts[$a->id]; @endphp
                <x-ui.card>
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-bold text-ink">{{ $a->title }}</p>
                            <p class="text-xs text-muted mt-0.5">
                                {{ $when($a->created_at) }}
                                · @if ($a->audience === 'course') {{ $a->course?->title ?? '—' }}
                                @elseif ($a->audience === 'except_course') {{ __('announcements.except_label', ['course' => $a->course?->title ?? '—']) }}
                                @else {{ __('announcements.audience_all') }} @endif
                                @if ($a->author) · {{ $a->author->display_name }} @endif
                            </p>
                        </div>
                        <x-ui.badge color="info">{{ __('announcements.stats_recipients', ['n' => bn($a->recipients_count)]) }}</x-ui.badge>
                    </div>
                    <p class="text-sm text-ink mt-2 whitespace-pre-line wrap-anywhere">{{ \App\Services\Announcements\AnnouncementService::excerpt($a->body, 300) }}</p>
                    <p class="text-xs text-muted mt-2 tabular-nums">
                        {{ $a->send_email ? __('announcements.stats_email', ['sent' => bn($ec['sent']), 'pending' => bn($ec['pending']), 'failed' => bn($ec['failed'])]) : __('announcements.no_email') }}
                    </p>
                </x-ui.card>
            @endforeach
        </div>
        <div class="mt-4">{{ $history->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
