{{-- Mail templates (owner 2026-12-21, super admin): each mail with when it goes out, a live preview (sample data, an
     iframe from srcdoc — nothing is sent), and its editable subject / headline / body / button. --}}
<x-layout.admin :title="__('admin.mt_title')" :heading="__('admin.mt_title')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('admin.mt_intro') }}</p>

    {{-- Jump to a group --}}
    <nav class="segmented flex-wrap mb-6">
        @foreach ($groups as $g => $title)
            <a href="#group-{{ $g }}" class="segmented-item">{{ $title }}</a>
        @endforeach
    </nav>

    <div class="space-y-6">
        @php $lastGroup = null; @endphp
        @foreach ($items as $key => $item)
            @if ($item['default']['group'] !== $lastGroup)
                @php $lastGroup = $item['default']['group']; @endphp
                <h2 id="group-{{ $lastGroup }}" class="scroll-mt-24 pt-4 text-xl font-black text-ink flex items-center gap-2">
                    <span class="w-1.5 h-6 rounded-full bg-brand" aria-hidden="true"></span>{{ $groups[$lastGroup] ?? $lastGroup }}
                </h2>
            @endif
            @php $cur = $item['current']; $def = $item['default']; $anchor = str_replace('.', '-', $key); @endphp
            <x-ui.card id="{{ $anchor }}" class="scroll-mt-24 !p-0 overflow-hidden" x-data="{ open: false }">
                <div class="flex flex-wrap items-start justify-between gap-3 p-5">
                    <div class="min-w-0">
                        <h3 class="font-bold text-ink text-lg">{{ $def['label'] }}</h3>
                        <p class="text-sm text-muted">{{ __('admin.mt_when') }}: {{ $def['when'] }}</p>
                        <p class="mt-1 text-sm text-ink"><span class="text-muted">{{ __('admin.mt_subject') }}:</span> {{ $cur['subject'] }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-ui.badge :color="$cur['custom'] ? 'info' : 'neutral'">{{ $cur['custom'] ? __('admin.mt_custom') : __('admin.mt_default') }}</x-ui.badge>
                        <x-ui.button type="button" size="sm" variant="secondary" @click="open = ! open">
                            <x-ui.icon name="edit" class="w-4 h-4" /> <span x-text="open ? @js(__('admin.mt_close')) : @js(__('admin.mt_edit'))">{{ __('admin.mt_edit') }}</span>
                        </x-ui.button>
                    </div>
                </div>

                <div class="grid gap-0 lg:grid-cols-2 border-t border-line">
                    {{-- Preview --}}
                    <div class="bg-surface-raised/60 p-4 border-b lg:border-b-0 lg:border-r border-line">
                        <p class="text-xs font-semibold text-muted mb-2">{{ __('admin.mt_preview') }}</p>
                        <iframe srcdoc="{{ $item['preview'] }}" title="{{ $def['label'] }}" loading="lazy"
                                class="w-full h-[34rem] rounded-xl border border-line bg-white"></iframe>
                    </div>

                    {{-- Editor --}}
                    <div class="p-5">
                        <div x-show="! open" class="text-sm text-muted space-y-3">
                            <p class="font-semibold text-ink">{{ $cur['headline'] }}</p>
                            <div class="whitespace-pre-line leading-relaxed">{{ $cur['body'] }}</div>
                            @if ($cur['button'])<p><span class="text-muted">{{ __('admin.mt_button') }}:</span> <span class="text-ink">{{ $cur['button'] }}</span></p>@endif
                            @if ($cur['footnote'])<p class="text-xs"><span class="text-muted">{{ __('admin.mt_footnote') }}:</span> {{ $cur['footnote'] }}</p>@endif
                        </div>
                        <form x-show="open" x-cloak method="POST" action="{{ route('admin.mail-templates.update', $key) }}" class="space-y-3">
                            @csrf @method('PUT')
                            <x-ui.field :label="__('admin.mt_subject')" name="subject">
                                <x-ui.input name="subject" maxlength="200" required :value="old('subject', $cur['subject'])" />
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_headline')" name="headline">
                                <x-ui.input name="headline" maxlength="200" required :value="old('headline', $cur['headline'])" />
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_body')" name="body" :hint="__('admin.mt_body_hint')">
                                <x-ui.textarea name="body" rows="7" maxlength="5000" required>{{ old('body', $cur['body']) }}</x-ui.textarea>
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_button')" name="button">
                                <x-ui.input name="button" maxlength="60" :value="old('button', $cur['button'])" />
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_footnote')" name="footnote" :hint="__('admin.mt_footnote_hint')">
                                <x-ui.textarea name="footnote" rows="2" maxlength="1000">{{ old('footnote', $cur['footnote']) }}</x-ui.textarea>
                            </x-ui.field>
                            <div>
                                <p class="text-xs font-semibold text-muted mb-1.5">{{ __('admin.mt_placeholders') }}</p>
                                <ul class="flex flex-wrap gap-1.5">
                                    @foreach ($def['placeholders'] as $ph)
                                        <li><span class="inline-flex items-center gap-1 rounded-lg border border-line bg-surface-raised px-2 py-1 text-xs" title="{{ $placeholders[$ph] ?? '' }}">
                                            <code class="font-mono text-brand-strong" dir="ltr">{{ '{'.$ph.'}' }}</code><span class="text-muted">{{ $placeholders[$ph] ?? '' }}</span></span></li>
                                    @endforeach
                                </ul>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                                <x-ui.button type="submit">{{ __('admin.mt_save') }}</x-ui.button>
                            </div>
                        </form>
                        @if ($cur['custom'])
                            <form x-show="open" x-cloak method="POST" action="{{ route('admin.mail-templates.reset', $key) }}" class="mt-3"
                                  onsubmit="return confirm(@js(__('admin.mt_reset_confirm')))">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-sm font-semibold text-rose-600 hover:underline">{{ __('admin.mt_reset') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </x-ui.card>
        @endforeach
    </div>
</x-layout.admin>
