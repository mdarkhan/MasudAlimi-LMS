<x-layout.admin :title="__('admin.account_heading')" :heading="__('admin.account_heading')">
    {{-- Two columns on wide screens (identity | password), like the student profile — no half-empty rows. --}}
    <div class="grid gap-6 lg:grid-cols-3 items-start">
        <x-ui.card class="text-center">
            <div class="mx-auto size-16 rounded-2xl bg-brand-tint text-brand grid place-items-center">
                <x-ui.icon name="profile" class="w-8 h-8" />
            </div>
            <p class="mt-3 font-bold text-ink text-lg break-words">{{ $user->display_name }}</p>
            <p class="text-sm text-muted break-all">{{ $user->email }}</p>
            <div class="mt-3">
                <x-ui.badge color="brand">{{ $user->hasRole(\App\Models\Role::SUPER_ADMIN) ? __('nav.context_super_admin') : __('nav.context_admin') }}</x-ui.badge>
            </div>
        </x-ui.card>

        <x-ui.card class="lg:col-span-2">
            <h3 class="font-bold text-ink mb-4">{{ __('profile.change_password') }}</h3>
            <form method="POST" action="{{ route('admin.account.password') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-ui.field :label="__('profile.current_password')" name="current_password" required>
                    <x-ui.input name="current_password" type="password" autocomplete="current-password" />
                </x-ui.field>
                <x-ui.field :label="__('profile.new_password')" name="password" :hint="__('auth.min_chars_admin')" required>
                    <x-ui.input name="password" type="password" autocomplete="new-password" />
                </x-ui.field>
                <x-ui.field :label="__('profile.confirm')" name="password_confirmation" required>
                    <x-ui.input name="password_confirmation" type="password" autocomplete="new-password" />
                </x-ui.field>
                <div class="flex justify-end">
                    <x-ui.button type="submit">{{ __('profile.change_password') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-pwa.prompts :compact="true" class="lg:col-span-3 space-y-3" />

        @if (\App\Support\Features::on('two_factor'))
            {{-- Optional, recommended: two-step login with an authenticator app --}}
            <x-ui.card id="two-factor" class="lg:col-span-3 scroll-mt-24">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span class="w-11 h-11 rounded-xl grid place-items-center shrink-0 {{ $twoFactorOn ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-brand-tint text-brand' }}"><x-ui.icon name="shield" class="w-6 h-6" /></span>
                        <div>
                            <h3 class="font-bold text-ink flex flex-wrap items-center gap-2">{{ __('two_factor.heading') }}
                                @unless ($twoFactorOn)<x-ui.badge color="warning">{{ __('two_factor.recommended') }}</x-ui.badge>@endunless
                                <x-ui.badge :color="$twoFactorOn ? 'success' : 'neutral'">{{ $twoFactorOn ? __('two_factor.status_on') : __('two_factor.status_off') }}</x-ui.badge>
                            </h3>
                            <p class="text-sm text-muted mt-1 max-w-2xl">{{ __('two_factor.intro') }}</p>
                        </div>
                    </div>
                    @if (! $twoFactorOn && ! $setupSecret)
                        <form method="POST" action="{{ route('admin.two-factor.start') }}">@csrf<x-ui.button type="submit">{{ __('two_factor.turn_on') }}</x-ui.button></form>
                    @endif
                </div>

                @if (session('recovery_codes'))
                    <div class="mt-5 rounded-xl border border-amber-300 bg-amber-50 dark:bg-amber-500/10 dark:border-amber-500/40 p-4" x-data="{ copied: false }">
                        <p class="font-bold text-ink">{{ __('two_factor.recovery_title') }}</p>
                        <p class="text-xs text-muted mt-1">{{ __('two_factor.recovery_hint') }}</p>
                        <ul class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-sm tabular-nums" dir="ltr">
                            @foreach (session('recovery_codes') as $c)<li class="rounded-lg bg-card border border-line px-2 py-1.5 text-center text-ink">{{ substr($c, 0, 5) }}-{{ substr($c, 5) }}</li>@endforeach
                        </ul>
                        <button type="button" class="mt-3 text-sm font-semibold text-brand" @click="navigator.clipboard?.writeText(@js(collect(session('recovery_codes'))->map(fn ($c) => substr($c, 0, 5).'-'.substr($c, 5))->implode("
"))); copied = true"
                                x-text="copied ? @js(__('two_factor.copied')) : @js(__('two_factor.copy'))"></button>
                    </div>
                @endif

                @if ($setupSecret)
                    <div class="mt-5 grid gap-5 md:grid-cols-[auto_1fr] items-start">
                        <div>
                            <p class="text-sm font-semibold text-ink mb-2">{{ __('two_factor.step_scan') }}</p>
                            <div class="rounded-2xl bg-white p-3 border border-line inline-block [&_svg]:block">{!! $setupQr !!}</div>
                        </div>
                        <div class="space-y-3">
                            <p class="text-xs text-muted">{{ __('two_factor.apps') }}</p>
                            <p class="text-xs text-muted">{{ __('two_factor.manual') }}<br><code class="text-sm text-ink font-mono break-all select-all" dir="ltr">{{ trim(chunk_split($setupSecret, 4, ' ')) }}</code></p>
                            <form method="POST" action="{{ route('admin.two-factor.confirm') }}" class="space-y-3 max-w-xs">
                                @csrf
                                <x-ui.field :label="__('two_factor.step_code')" name="code" required>
                                    <x-ui.input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" class="text-center text-lg tracking-[.3em] tabular-nums" />
                                </x-ui.field>
                                <div class="flex items-center gap-3">
                                    <x-ui.button type="submit">{{ __('two_factor.confirm') }}</x-ui.button>
                                    <button type="submit" form="two-factor-cancel" class="text-sm text-muted">{{ __('two_factor.cancel') }}</button>
                                </div>
                            </form>
                            <form id="two-factor-cancel" method="POST" action="{{ route('admin.two-factor.cancel') }}" class="hidden">@csrf</form>
                        </div>
                    </div>
                @endif

                @if ($twoFactorOn)
                    <p class="text-sm text-muted mt-4">{{ __('two_factor.recovery_left', ['n' => bn($recoveryLeft)]) }}</p>
                    <form method="POST" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <x-ui.field :label="__('two_factor.password')" name="confirm_password">
                            <x-ui.input name="confirm_password" type="password" autocomplete="current-password" />
                        </x-ui.field>
                        <x-ui.button type="submit" variant="secondary" formaction="{{ route('admin.two-factor.recovery') }}">{{ __('two_factor.new_recovery') }}</x-ui.button>
                        <x-ui.button type="submit" variant="danger" formaction="{{ route('admin.two-factor.disable') }}" name="_method" value="DELETE">{{ __('two_factor.turn_off') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @endif
    </div>
</x-layout.admin>
