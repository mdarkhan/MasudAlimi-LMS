<x-layout.admin :title="__('features.heading')" :heading="__('features.heading')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('features.intro') }}</p>

    <form method="POST" action="{{ route('admin.features.update') }}" class="max-w-3xl">
        @csrf @method('PUT')
        <x-ui.card class="p-0! overflow-hidden">
            <ul class="divide-y divide-line">
                @foreach ($features as $key => $icon)
                    <li x-data="{ on: @js($states[$key]) }">
                        <label class="flex items-center gap-4 px-5 py-4 cursor-pointer">
                            <span class="w-10 h-10 rounded-xl grid place-items-center shrink-0 transition-colors" :class="on ? 'bg-brand-tint text-brand' : 'bg-line/50 text-muted'">
                                <x-ui.icon :name="$icon" class="w-5 h-5" />
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="block font-semibold text-ink">{{ __('features.'.$key) }}</span>
                                <span class="block text-xs text-muted mt-0.5">{{ __('features.'.$key.'_hint') }}</span>
                            </span>
                            <span class="text-xs font-semibold w-10 text-end" :class="on ? 'text-brand' : 'text-muted'" x-text="on ? @js(__('features.on')) : @js(__('features.off'))"></span>
                            <input type="checkbox" name="features[{{ $key }}]" value="1" x-model="on" class="w-5 h-5 accent-[var(--color-brand)]" @checked($states[$key])>
                        </label>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
        <div class="mt-4"><x-ui.button type="submit">{{ __('features.save') }}</x-ui.button></div>
    </form>
</x-layout.admin>
