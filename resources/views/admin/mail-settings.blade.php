@php
    $section = 'grid gap-4 lg:grid-cols-[15rem_1fr] lg:gap-8 py-6 first:pt-0 last:pb-0';
    $v = fn ($k) => old($k, $values[$k]);
@endphp

<x-layout.admin :title="__('mail_settings.heading')" :heading="__('mail_settings.heading')">
    <div class="max-w-5xl space-y-6">
        @if ($sendingDisabled)
            <x-ui.alert type="warning">{{ __('mail_settings.disabled_here') }}</x-ui.alert>
        @elseif (! $configured)
            <x-ui.alert type="warning">{{ __('mail_settings.not_configured') }}</x-ui.alert>
        @endif

        <x-ui.card>
            <form method="POST" action="{{ route('admin.mail-settings.update') }}" class="divide-y divide-line" autocomplete="off">
                @csrf @method('PUT')

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('mail_settings.sender_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('mail_settings.sender_hint') }}</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-ui.field :label="__('mail_settings.from_address')" name="mail_from_address">
                            <x-ui.input name="mail_from_address" type="email" autocomplete="off" :value="$v('mail_from_address')" placeholder="hello@masudalimi.com" />
                        </x-ui.field>
                        <x-ui.field :label="__('mail_settings.from_name')" name="mail_from_name">
                            <x-ui.input name="mail_from_name" :value="$v('mail_from_name')" />
                        </x-ui.field>
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('mail_settings.server_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('mail_settings.server_hint') }}</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-ui.field :label="__('mail_settings.host')" name="mail_host" class="sm:col-span-2">
                            <x-ui.input name="mail_host" :value="$v('mail_host')" placeholder="turbo.secureservercompany.com" />
                        </x-ui.field>
                        <x-ui.field :label="__('mail_settings.port')" name="mail_port">
                            <x-ui.input name="mail_port" type="number" min="1" max="65535" :value="$v('mail_port')" />
                        </x-ui.field>
                        <x-ui.field :label="__('mail_settings.encryption')" name="mail_encryption">
                            <x-ui.select name="mail_encryption">
                                @foreach (['ssl' => 'SSL (465)', 'tls' => 'TLS / STARTTLS (587)', 'none' => __('mail_settings.none')] as $key => $label)
                                    <option value="{{ $key }}" @selected($v('mail_encryption') === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                        <x-ui.field :label="__('mail_settings.username')" name="mail_username">
                            <x-ui.input name="mail_username" :value="$v('mail_username')" autocomplete="off" placeholder="hello@masudalimi.com" />
                        </x-ui.field>
                        <x-ui.field :label="__('mail_settings.password')" name="mail_password" :hint="$hasPassword ? __('mail_settings.password_kept') : __('mail_settings.password_none')">
                            <x-ui.input name="mail_password" type="password" autocomplete="new-password" :placeholder="$hasPassword ? '••••••••' : ''" />
                        </x-ui.field>
                        @if ($hasPassword)
                            <label class="sm:col-span-2 flex items-center gap-2 text-sm text-muted">
                                <input type="checkbox" name="clear_password" value="1" class="size-4 rounded border-line text-brand focus:ring-brand">
                                {{ __('mail_settings.clear_password') }}
                            </label>
                        @endif
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('mail_settings.notify_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('mail_settings.notify_hint') }}</p>
                    </div>
                    <x-ui.field :label="__('mail_settings.notify_list')" name="admin_notify_emails" :hint="__('mail_settings.notify_list_hint')">
                        <x-ui.textarea name="admin_notify_emails" rows="2">{{ $v('admin_notify_emails') }}</x-ui.textarea>
                    </x-ui.field>
                </div>

                <div class="flex justify-end pt-5">
                    <x-ui.button type="submit">{{ __('mail_settings.save') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card>
            <form method="POST" action="{{ route('admin.mail-settings.test') }}" class="{{ $section }}">
                @csrf
                <div>
                    <h2 class="font-bold text-ink">{{ __('mail_settings.test_heading') }}</h2>
                    <p class="text-sm text-muted mt-1">{{ __('mail_settings.test_hint') }}</p>
                </div>
                <div class="flex flex-col sm:flex-row gap-3 sm:items-end">
                    <x-ui.field :label="__('mail_settings.test_to')" name="to" class="flex-1">
                        <x-ui.input name="to" type="email" autocomplete="email" :value="old('to', auth()->user()->email)" />
                    </x-ui.field>
                    <x-ui.button type="submit" variant="secondary"><x-ui.icon name="send" class="w-4 h-4" /> {{ __('mail_settings.test_send') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layout.admin>
