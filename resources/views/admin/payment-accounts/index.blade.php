{{-- Payment setup (owner 2026-12-21, super admin only): where course fees are paid — Bangla QR merchant, bKash number,
     … Each account shows as the student will see it on the registration form. --}}
<x-layout.admin :title="__('payments.setup_title')" :heading="__('payments.setup_title')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('payments.setup_intro') }}</p>

    <div class="grid gap-6 xl:grid-cols-[1fr_24rem] items-start">
        <div class="space-y-4">
            @forelse ($accounts as $a)
                <x-ui.card class="!p-0 overflow-hidden">
                    <div class="grid gap-4 p-4 md:grid-cols-[1fr_auto] items-start">
                        <x-payment.account-card :account="$a" />
                        <div class="flex md:flex-col gap-2 md:w-40">
                            <x-ui.badge :color="$a->is_active ? 'success' : 'neutral'">{{ $a->is_active ? __('payments.active') : __('payments.inactive') }}</x-ui.badge>
                            <p class="text-xs text-muted">{{ __('payments.used_count', ['n' => bn($used[$a->id] ?? 0)]) }}</p>
                        </div>
                    </div>
                    <details class="border-t border-line group">
                        <summary class="cursor-pointer list-none px-4 py-3 text-sm font-semibold text-brand flex items-center gap-2 hover:bg-surface-raised">
                            <x-ui.icon name="edit" class="w-4 h-4" /> {{ __('payments.edit') }}
                        </summary>
                        <div class="px-4 pb-4">
                            <form method="POST" action="{{ route('admin.payment-accounts.update', $a) }}" enctype="multipart/form-data" class="space-y-4">
                                @csrf @method('PUT')
                                @include('admin.payment-accounts._fields', ['a' => $a, 'wide' => true])
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <x-ui.button type="submit">{{ __('ui.save') }}</x-ui.button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('admin.payment-accounts.destroy', $a) }}" class="mt-3"
                                  onsubmit="return confirm(@js(($used[$a->id] ?? 0) ? __('payments.confirm_deactivate') : __('payments.confirm_delete')))">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-sm font-semibold text-rose-600 hover:underline inline-flex items-center gap-1"><x-ui.icon name="trash" class="w-4 h-4" />
                                    {{ ($used[$a->id] ?? 0) ? __('payments.deactivate') : __('payments.delete') }}</button>
                            </form>
                        </div>
                    </details>
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty :title="__('payments.none')" /></x-ui.card>
            @endforelse
        </div>

        <x-ui.card class="xl:sticky xl:top-24">
            <h2 class="font-bold text-ink mb-4">{{ __('payments.add') }}</h2>
            <form method="POST" action="{{ route('admin.payment-accounts.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @include('admin.payment-accounts._fields', ['a' => null])
                <x-ui.button type="submit" class="w-full">{{ __('payments.add') }}</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</x-layout.admin>
