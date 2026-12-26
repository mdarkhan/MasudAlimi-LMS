@php
    $section = 'grid gap-4 lg:grid-cols-[15rem_1fr] lg:gap-8 py-6 first:pt-0 last:pb-0';
    $v = fn ($k) => old($k, $values[$k]);
    $on = (bool) $values['tracking_enabled'];
    $hasCode = trim($values['tracking_code_head'].$values['tracking_code_body'].$values['tracking_code_footer']) !== '';
    $places = [
        'head' => '<!-- Google Tag Manager --> …',
        'body' => '<noscript> … </noscript>',
        'footer' => '<script> … </script>',
    ];
@endphp

<x-layout.admin :title="__('developer.heading')" :heading="__('developer.heading')">
    <div class="max-w-5xl space-y-6">
        @if ($disabledHere)
            <x-ui.alert type="warning">{{ __('developer.disabled_here') }}</x-ui.alert>
        @endif
        @if ($detected['gtm'] && ($detected['ga4'] || $detected['meta']))
            <x-ui.alert type="warning">{{ __('developer.double') }}</x-ui.alert>
        @endif

        <x-ui.card>
            <form method="POST" action="{{ route('admin.developer.update') }}" class="divide-y divide-line" autocomplete="off">
                @csrf @method('PUT')

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('developer.status_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('developer.status_hint') }}</p>
                    </div>
                    <div class="space-y-3">
                        <label class="inline-flex items-center gap-2.5 font-semibold text-ink cursor-pointer">
                            <input type="checkbox" name="tracking_enabled" value="1" class="w-5 h-5 accent-[var(--color-brand)]" @checked(old('_token') ? old('tracking_enabled') : $on)>
                            {{ __('developer.enabled') }}
                        </label>
                        <div class="flex flex-wrap gap-2">
                            @foreach (['gtm' => 'Google Tag Manager', 'ga4' => 'GA4', 'meta' => 'Meta Pixel'] as $tool => $label)
                                <x-ui.badge :color="$detected[$tool] ? 'success' : 'neutral'">{{ $label }}: {{ $detected[$tool] ? __('developer.found') : __('developer.not_found') }}</x-ui.badge>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('developer.code_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('developer.code_hint') }}</p>
                    </div>
                    <div class="space-y-5 min-w-0">
                        @foreach ($places as $place => $example)
                            <x-ui.field :label="__('developer.'.$place)" :name="'tracking_code_'.$place" :hint="__('developer.'.$place.'_hint')">
                                <x-ui.textarea :name="'tracking_code_'.$place" rows="7" dir="ltr" spellcheck="false" autocapitalize="off" wrap="off" class="font-mono" :placeholder="$example">{{ $v('tracking_code_'.$place) }}</x-ui.textarea>
                            </x-ui.field>
                        @endforeach
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('developer.domains_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('developer.domains_hint') }}</p>
                    </div>
                    <x-ui.field :label="__('developer.domains')" name="tracking_domains" :hint="__('developer.domains_example')">
                        <x-ui.textarea name="tracking_domains" rows="3" dir="ltr" spellcheck="false" autocapitalize="off" class="font-mono" placeholder="*.hotjar.com">{{ $v('tracking_domains') }}</x-ui.textarea>
                    </x-ui.field>
                </div>

                <div class="flex justify-end pt-5">
                    <x-ui.button type="submit">{{ __('developer.save') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Quran.com word by word (owner 2026-12-25): the Quran Foundation Content API keys, used by the server only. --}}
        <x-ui.card id="quran-api">
            <form method="POST" action="{{ route('admin.developer.quran-api') }}" class="{{ $section }}" autocomplete="off">
                @csrf @method('PUT')
                <div>
                    <h2 class="font-bold text-ink">{{ __('developer.quran_heading') }}</h2>
                    <p class="text-sm text-muted mt-1">{{ __('developer.quran_hint') }}</p>
                    <p class="text-sm mt-2"><a href="https://dev-console.quran.foundation/" target="_blank" rel="noopener" class="tap text-brand font-semibold hover:underline">{{ __('developer.quran_console') }}</a></p>
                </div>
                <div class="space-y-4 min-w-0">
                    <x-ui.badge :color="$quranSecretSet && $quranClientId !== '' ? 'success' : 'neutral'">
                        {{ $quranSecretSet && $quranClientId !== '' ? __('developer.quran_on') : __('developer.quran_off') }}
                    </x-ui.badge>
                    <x-ui.field :label="__('developer.quran_client_id')" name="quran_api_client_id">
                        <x-ui.input name="quran_api_client_id" dir="ltr" spellcheck="false" autocapitalize="off" class="font-mono" :value="old('quran_api_client_id', $quranClientId)" />
                    </x-ui.field>
                    <x-ui.field :label="__('developer.quran_client_secret')" name="quran_api_client_secret" :hint="$quranSecretSet ? __('developer.quran_secret_kept') : null">
                        <x-ui.input type="password" name="quran_api_client_secret" dir="ltr" autocomplete="new-password" class="font-mono" :placeholder="$quranSecretSet ? '••••••••' : ''" />
                    </x-ui.field>
                    <div class="flex flex-wrap justify-end gap-2">
                        @if ($quranSecretSet || $quranClientId !== '')
                            <x-ui.button type="submit" name="remove" value="1" variant="danger-outline" formnovalidate><x-ui.icon name="trash" class="w-4 h-4" /> {{ __('developer.quran_remove') }}</x-ui.button>
                        @endif
                        <x-ui.button type="submit">{{ __('developer.quran_save') }}</x-ui.button>
                    </div>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card>
            <h2 class="font-bold text-ink">{{ __('developer.events_heading') }}</h2>
            <p class="text-sm text-muted mt-1">{{ __('developer.events_hint') }}</p>
            <div class="overflow-x-auto mt-4">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-line text-start text-muted">
                            <th class="py-2 pe-4 text-start font-semibold">{{ __('developer.col_when') }}</th>
                            <th class="py-2 pe-4 text-start font-semibold">GA4 / GTM</th>
                            <th class="py-2 text-start font-semibold">Meta</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach (__('developer.events') as [$when, $ga, $meta])
                            <tr>
                                <td class="py-2 pe-4 text-ink">{{ $when }}</td>
                                <td class="py-2 pe-4"><code class="font-mono text-xs">{{ $ga }}</code></td>
                                <td class="py-2"><code class="font-mono text-xs">{{ $meta }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>
</x-layout.admin>
