{{-- Mail templates (owner 2026-12-21, super admin): each mail with when it goes out, a live preview (sample data, an
     iframe from srcdoc — nothing is sent), and its editable subject / headline / body / button. The preview and the
     editor stay folded; a saved template opens its preview again (#anchor), a refused one its editor. --}}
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
            @php $cur = $item['current']; $def = $item['default']; $anchor = str_replace('.', '-', $key); $mine = old('template') === $key; @endphp
            <x-ui.card id="{{ $anchor }}" class="scroll-mt-24 !p-0 overflow-hidden"
                       x-data="{ open: {{ $mine ? 'true' : 'false' }}, preview: location.hash === '#{{ $anchor }}' }">
                <div class="flex flex-wrap items-start justify-between gap-3 p-5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                            <h3 class="font-bold text-ink text-lg">{{ $def['label'] }}</h3>
                            <x-ui.badge :color="$cur['custom'] ? 'info' : 'neutral'">{{ $cur['custom'] ? __('admin.mt_custom') : __('admin.mt_default') }}</x-ui.badge>
                        </div>
                        <p class="text-sm text-muted">{{ __('admin.mt_when') }}: {{ $def['when'] }}</p>
                        <p class="mt-1 text-sm text-ink"><span class="text-muted">{{ __('admin.mt_subject') }}:</span> {{ $cur['subject'] }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.button type="button" size="sm" variant="secondary" @click="preview = ! preview" x-bind:aria-expanded="preview.toString()" aria-controls="{{ $anchor }}-preview">
                            <x-ui.icon name="mail" class="w-4 h-4" /> <span x-text="preview ? @js(__('admin.mt_preview_hide')) : @js(__('admin.mt_preview_show'))">{{ __('admin.mt_preview_show') }}</span>
                        </x-ui.button>
                        <x-ui.button type="button" size="sm" variant="secondary" @click="open = ! open" x-bind:aria-expanded="open.toString()" aria-controls="{{ $anchor }}-editor">
                            <x-ui.icon name="edit" class="w-4 h-4" /> <span x-text="open ? @js(__('admin.mt_close')) : @js(__('admin.mt_edit'))">{{ __('admin.mt_edit') }}</span>
                        </x-ui.button>
                    </div>
                </div>

                <div x-show="preview || open" x-cloak class="grid gap-0 border-t border-line" :class="preview && open && 'lg:grid-cols-2'">
                    {{-- Preview --}}
                    <div x-show="preview" id="{{ $anchor }}-preview" class="min-w-0 bg-surface-raised/60 p-4">
                        <p class="text-xs font-semibold text-muted mb-2">{{ __('admin.mt_preview') }}</p>
                        <iframe srcdoc="{{ $item['preview'] }}" title="{{ $def['label'] }}" loading="lazy"
                                class="w-full h-[34rem] rounded-xl border border-line bg-white"></iframe>
                    </div>

                    {{-- Editor --}}
                    <div x-show="open" id="{{ $anchor }}-editor" class="min-w-0 p-5" :class="preview && 'border-t lg:border-t-0 lg:border-l border-line'">
                        @php $fid = str_replace('.', '-', $key).'-'; @endphp
                        <form method="POST" action="{{ route('admin.mail-templates.update', $key) }}" class="space-y-3">
                            @csrf @method('PUT')
                            <input type="hidden" name="template" value="{{ $key }}">
                            <x-ui.field :label="__('admin.mt_subject')" name="subject" :for="$fid.'subject'">
                                <x-ui.input name="subject" :id="$fid.'subject'" maxlength="200" required :value="$mine ? old('subject') : $cur['subject']" />
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_headline')" name="headline" :for="$fid.'headline'">
                                <x-ui.input name="headline" :id="$fid.'headline'" maxlength="200" required :value="$mine ? old('headline') : $cur['headline']" />
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_body')" name="body" :for="$fid.'body'" :hint="__('admin.mt_body_hint')">
                                <x-ui.textarea name="body" :id="$fid.'body'" rows="7" maxlength="5000" required>{{ $mine ? old('body') : $cur['body'] }}</x-ui.textarea>
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_button')" name="button" :for="$fid.'button'">
                                <x-ui.input name="button" :id="$fid.'button'" maxlength="60" :value="$mine ? old('button') : $cur['button']" />
                            </x-ui.field>
                            <x-ui.field :label="__('admin.mt_footnote')" name="footnote" :for="$fid.'footnote'" :hint="__('admin.mt_footnote_hint')">
                                <x-ui.textarea name="footnote" :id="$fid.'footnote'" rows="2" maxlength="1000">{{ $mine ? old('footnote') : $cur['footnote'] }}</x-ui.textarea>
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
                            <form method="POST" action="{{ route('admin.mail-templates.reset', $key) }}" class="mt-3"
                                  onsubmit="return confirm(@js(__('admin.mt_reset_confirm')))">
                                @csrf @method('DELETE')
                                <button type="submit" class="tap text-sm font-semibold text-danger hover:underline">{{ __('admin.mt_reset') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </x-ui.card>
        @endforeach
    </div>
</x-layout.admin>
