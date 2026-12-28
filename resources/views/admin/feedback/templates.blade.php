<x-layout.admin :title="__('feedback.create_heading')" :heading="__('feedback.create_heading')">
    <div class="max-w-5xl">
        <div class="mb-4">
            <x-ui.button :href="route('admin.feedback.index')" variant="ghost" size="sm">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('feedback.heading') }}
            </x-ui.button>
        </div>
        <p class="text-sm text-muted mb-5">{{ __('feedback.gallery_hint') }}</p>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {{-- Blank --}}
            <a href="{{ route('admin.feedback.create', ['template' => 'blank']) }}"
               class="group flex flex-col items-center justify-center text-center gap-3 rounded-(--radius-card) border-2 border-dashed border-line hover:border-brand hover:bg-brand-tint/30 p-6 min-h-44 transition">
                <span class="grid place-items-center w-14 h-14 rounded-2xl bg-brand-tint text-brand group-hover:bg-brand group-hover:text-brand-ink transition-colors">
                    <x-ui.icon name="plus" class="w-7 h-7" />
                </span>
                <span class="font-bold text-ink">{{ __('feedback.blank_form') }}</span>
                <span class="text-xs text-muted">{{ __('feedback.blank_form_hint') }}</span>
            </a>

            {{-- Built-in --}}
            @foreach ($builtIn as $key => $t)
                <a href="{{ route('admin.feedback.create', ['template' => $key]) }}"
                   class="group flex flex-col rounded-(--radius-card) border border-line bg-card shadow-(--shadow-soft) hover:border-brand/60 hover:shadow-md p-5 min-h-44 transition">
                    <div class="flex items-center gap-3">
                        <span class="shrink-0 grid place-items-center w-11 h-11 rounded-xl bg-brand-tint text-brand group-hover:bg-brand group-hover:text-brand-ink transition-colors">
                            <x-ui.icon :name="$t['icon']" class="w-5 h-5" />
                        </span>
                        <span class="font-bold text-ink group-hover:text-brand leading-snug">{{ $t['title'] }}</span>
                    </div>
                    <p class="text-xs text-muted mt-3 line-clamp-3 flex-1">{{ $t['description'] }}</p>
                    <div class="mt-3 flex items-center justify-between text-xs">
                        <span class="text-muted tabular-nums">{{ __('feedback.question_count') }}: {{ bn(count($t['questions'])) }}</span>
                        <span class="font-semibold text-brand inline-flex items-center gap-1">{{ __('feedback.use_template') }} <x-ui.icon name="chevron" class="w-3.5 h-3.5" /></span>
                    </div>
                </a>
            @endforeach
        </div>

        {{-- Saved by staff --}}
        <h2 class="font-bold text-ink mt-8 mb-1">{{ __('feedback.saved_templates') }}</h2>
        <p class="text-xs text-muted mb-3">{{ __('feedback.saved_templates_hint') }}</p>
        @if ($saved->isEmpty())
            <x-ui.card><p class="text-sm text-muted text-center py-4">{{ __('feedback.saved_templates_empty') }}</p></x-ui.card>
        @else
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($saved as $t)
                    <div class="flex flex-col rounded-(--radius-card) border border-line bg-card p-4">
                        <a href="{{ route('admin.feedback.create', ['template' => 'saved-'.$t->id]) }}" class="tap-title font-semibold text-ink hover:text-brand leading-snug">{{ $t->title }}</a>
                        <p class="text-xs text-muted mt-1 tabular-nums">{{ __('feedback.question_count') }}: {{ bn(count($t->questions ?? [])) }} · {{ date_label($t->created_at) }}</p>
                        <div class="mt-3 flex items-center justify-between gap-2">
                            <x-ui.button :href="route('admin.feedback.create', ['template' => 'saved-'.$t->id])" variant="subtle" size="sm">{{ __('feedback.use_template') }}</x-ui.button>
                            <form method="POST" action="{{ route('admin.feedback.templates.destroy', $t) }}" data-confirm="{{ __('feedback.template_delete_confirm') }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 rounded-lg text-muted hover:text-danger hover:bg-rose-500/10" title="{{ __('feedback.delete') }}"><x-ui.icon name="trash" class="w-4 h-4" /></button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layout.admin>
