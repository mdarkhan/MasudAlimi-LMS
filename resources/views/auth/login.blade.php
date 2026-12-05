<x-layout.guest :title="__('auth.enter')">
    <x-ui.card>
        <x-flash inline />
        @php $invite = session(\App\Http\Controllers\FeedbackShareController::SESSION_KEY); @endphp
        @if (is_array($invite))
            {{-- Arrived from a shared feedback link: say which form waits after login. --}}
            <div class="mb-5 rounded-xl border border-brand/30 bg-brand-tint/40 p-3.5 text-sm">
                <p class="font-semibold text-ink flex items-center gap-1.5"><x-ui.icon name="checklist" class="w-4 h-4 text-brand shrink-0" /> {{ $invite['title'] }}</p>
                <p class="text-muted mt-1">{{ __('feedback.share_login_hint') }}</p>
                @if (! empty($invite['guest_url']))
                    <a href="{{ $invite['guest_url'] }}" class="inline-block mt-2 text-xs font-semibold text-brand hover:underline">{{ __('feedback.share_guest_link') }}</a>
                @endif
            </div>
        @endif
        <div class="text-center mb-6">
            <p class="font-arabic text-xl text-brand mb-3">بِسْمِ ٱللَّٰهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ</p>
            <h1 class="text-xl font-bold text-ink">{{ __('auth.sign_in') }}</h1>
            <p class="text-sm text-muted mt-1">{{ __('auth.sign_in_hint') }}</p>
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="space-y-4" data-loading="{{ __('ui.loading_signin') }}" data-loading-enter>
            @csrf

            <x-ui.field :label="__('auth.identifier')" name="identifier" required>
                <x-ui.input name="identifier" type="text" :value="old('identifier')"
                            autofocus autocomplete="username" inputmode="text"
                            :placeholder="__('auth.identifier_placeholder')" />
            </x-ui.field>

            <x-ui.field :label="__('auth.password')" name="password" required>
                <x-ui.input name="password" type="password" autocomplete="current-password" :placeholder="__('auth.password_placeholder')" />
            </x-ui.field>

            <label class="flex items-center gap-2 text-sm text-muted select-none">
                <input type="checkbox" name="remember" class="size-5 rounded border-line text-brand focus:ring-brand">
                {{ __('auth.remember') }}
            </label>

            <x-ui.button type="submit" class="w-full" size="lg">{{ __('auth.enter') }}</x-ui.button>

            <p class="text-sm text-center"><a href="{{ route('password.request') }}" class="text-brand font-semibold hover:underline">{{ __('auth.forgot_link') }}</a></p>
        </form>

        @if (\App\Http\Controllers\Auth\GoogleAuthController::enabled())
            <div class="flex items-center gap-3 my-5 text-xs text-muted">
                <span class="h-px flex-1 bg-line"></span>{{ __('auth.or') }}<span class="h-px flex-1 bg-line"></span>
            </div>
            @include('auth.partials.google-button')
        @endif

        <div class="mt-6 rounded-xl border border-line bg-surface-sunken/60 p-3.5 text-center text-sm">
            <span class="text-muted">{{ __('auth.no_account') }}</span>
            <a href="{{ route('register') }}" class="ml-1 font-semibold text-brand hover:underline">{{ __('auth.create_account') }}</a>
        </div>

        <p class="text-xs text-muted text-center mt-4">
            {{ __('auth.help') }}
        </p>
    </x-ui.card>
</x-layout.guest>
