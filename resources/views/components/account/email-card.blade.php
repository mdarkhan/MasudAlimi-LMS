@props(['user', 'prompt' => false])
{{-- Add / change email with a code check (owner 2026-12-08). $prompt = the dashboard nudge (only when there is no
     email yet; "later" hides it for 7 days on this browser). On the profile it is the email row itself. --}}
@php
    $pending = session('email_verify');
    $show = ! $prompt || (blank($user->email) && \App\Support\Features::on('email_prompt'));
@endphp
@if ($show)
    <div id="email-card" {{ $attributes->merge(['class' => 'scroll-mt-24']) }} x-data="{ open: @js((bool) $pending || $errors->hasAny(['email', 'code'])), hidden: false,
            init() { if (@js($prompt) && ! this.open) { try { this.hidden = Number(localStorage.getItem('email-prompt-later') || 0) > Date.now() } catch (e) {} } },
            later() { this.hidden = true; try { localStorage.setItem('email-prompt-later', String(Date.now() + 7 * 864e5)) } catch (e) {} } }"
         x-show="! hidden">
        <div @class(['rounded-2xl border p-4', 'border-brand/30 bg-gradient-to-br from-brand-tint/60 to-card' => $prompt, 'border-line bg-card' => ! $prompt])>
            <div class="flex items-start gap-3">
                <span class="w-11 h-11 rounded-xl bg-brand-tint text-brand grid place-items-center shrink-0"><x-ui.icon name="mail" class="w-5 h-5" /></span>
                <div class="flex-1 min-w-0">
                    @if ($prompt)
                        <p class="font-bold text-ink">{{ __('email_verify.card_title') }}</p>
                        <p class="text-xs text-muted mt-0.5">{{ __('email_verify.card_body') }}</p>
                    @else
                        <p class="font-bold text-ink flex flex-wrap items-center gap-2">{{ __('email_verify.change_title') }}
                            @if ($user->email && $user->email_verified_at)<x-ui.badge color="success">{{ __('email_verify.verified') }}</x-ui.badge>@endif
                        </p>
                        <p class="text-sm mt-0.5 break-all {{ $user->email ? 'text-ink' : 'text-muted' }}" dir="ltr">{{ $user->email ?: __('email_verify.none') }}</p>
                    @endif
                </div>
                @unless ($prompt)
                    <button type="button" x-show="! open" class="tap text-sm font-semibold text-brand shrink-0" @click="open = true">{{ $user->email ? __('email_verify.change') : __('email_verify.add') }}</button>
                @endunless
            </div>

            <div x-show="open" x-cloak class="mt-4">
                @if (! $pending)
                    <form method="POST" action="{{ route('student.email.send') }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <x-ui.field :label="__('email_verify.email')" name="email" class="flex-1 min-w-[14rem]">
                            <x-ui.input name="email" type="email" :value="old('email')" autocomplete="email" placeholder="you@example.com" dir="ltr" required />
                        </x-ui.field>
                        <x-ui.button type="submit">{{ __('email_verify.send') }}</x-ui.button>
                    </form>
                @else
                    <p class="text-xs text-muted mb-2">{{ __('email_verify.sent', ['email' => $pending]) }}</p>
                    <form method="POST" action="{{ route('student.email.verify') }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <x-ui.field :label="__('email_verify.code')" name="code" class="w-44">
                            <x-ui.input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" class="text-center tracking-[.3em] tabular-nums" required />
                        </x-ui.field>
                        <x-ui.button type="submit">{{ __('email_verify.verify') }}</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('student.email.cancel') }}" class="mt-2">@csrf<button type="submit" class="tap text-xs text-muted underline">{{ __('email_verify.resend') }}</button></form>
                @endif
            </div>
            @if ($prompt)
                {{-- Both choices side by side under the text, like the "install the app" card. --}}
                <div x-show="! open" class="mt-3 flex items-center gap-3">
                    <x-ui.button type="button" size="sm" @click="open = true">{{ __('email_verify.add') }}</x-ui.button>
                    <button type="button" class="tap px-2 text-xs text-muted" @click="later()">{{ __('email_verify.later') }}</button>
                </div>
            @endif
        </div>
    </div>
@endif
