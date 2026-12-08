<button type="button" x-data @click="window.theme.toggle()" aria-label="{{ __('nav.toggle_theme') }}"
    {{ $attributes->merge(['class' => 'press p-2 rounded-full text-muted hover:text-brand-strong hover:bg-brand-tint transition-colors']) }}>
    <x-ui.icon name="sun" class="w-5 h-5 hidden dark:block" />
    <x-ui.icon name="moon" class="w-5 h-5 block dark:hidden" />
</button>
