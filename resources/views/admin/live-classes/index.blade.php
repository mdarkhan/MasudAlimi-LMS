<x-layout.admin :title="__('live.heading')" :heading="__('live.heading')">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
        <x-ui.button :href="route('admin.live-classes.reminders')" variant="secondary"><x-ui.icon name="mail" class="w-4 h-4" /> {{ __('live.mail_heading') }}</x-ui.button>
        @if (auth()->user()->hasPermission('audio_storage.manage'))<x-ui.button :href="route('admin.audio-storage.index').'#live-audio'" variant="secondary"><x-ui.icon name="microphone" class="w-4 h-4" /> {{ __('live.setup_open') }}</x-ui.button>@endif
        <x-ui.button :href="route('admin.live-classes.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('live.new') }}</x-ui.button>
        </div>
    </x-slot:actions>
    @error('live_class')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
    <div class="mb-5">
        <nav class="segmented" aria-label="{{ __('live.heading') }}">
            <a href="{{ route('admin.live-classes.index') }}" class="segmented-item" aria-current="{{ $past ? 'false' : 'true' }}">{{ __('live.tab_current') }}</a>
            <a href="{{ route('admin.live-classes.index', ['tab' => 'past']) }}" class="segmented-item" aria-current="{{ $past ? 'true' : 'false' }}">{{ __('live.tab_past') }}</a>
        </nav>
    </div>

    @if (\App\Support\Features::on('live_comments'))
        @php $rules = app(\App\Services\Live\LiveCommentService::class); $anon = $rules->anonymousAllowed(); $keep = $rules->keepDays(); @endphp
        <div class="mb-5 divide-y divide-line rounded-2xl border border-line bg-card">
            <form method="POST" action="{{ route('admin.live-classes.anonymous') }}" class="flex items-center justify-between gap-4 px-4 py-3">
                @csrf @method('PUT')
                <input type="hidden" name="on" value="{{ $anon ? 0 : 1 }}">
                <span><span id="anon-label" class="block text-sm font-bold text-ink">{{ __('live.c_anonymous_setting') }}</span>
                    <span class="block text-sm text-muted">{{ __('live.c_anonymous_setting_hint') }}</span></span>
                <button type="submit" role="switch" aria-checked="{{ $anon ? 'true' : 'false' }}" aria-labelledby="anon-label" class="tap grid shrink-0 place-items-center"><span @class(['lc-switch', 'is-on' => $anon]) aria-hidden="true"></span></button>
            </form>
            <form method="POST" action="{{ route('admin.live-classes.keep-comments') }}" class="flex items-center justify-between gap-4 px-4 py-3">
                @csrf @method('PUT')
                <label for="keep-days"><span class="block text-sm font-bold text-ink">{{ __('live.c_keep') }}</span>
                    <span class="block text-sm text-muted">{{ __('live.c_keep_hint') }}</span></label>
                <div class="w-36 shrink-0">
                    <x-ui.select name="days" id="keep-days" onchange="this.form.submit()">
                        @foreach (\App\Services\Live\LiveCommentService::KEEP_DAYS as $days)
                            <option value="{{ $days }}" @selected($days === $keep)>{{ $days ? __('live.c_keep_days', ['n' => bn($days)]) : __('live.c_keep_always') }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            </form>
        </div>
    @endif

    @if ($classes->isEmpty())
        <x-ui.card><x-ui.empty :title="$past ? __('live.none_past') : __('live.none_current')" /></x-ui.card>
    @else
        <x-ui.table>
            <x-slot:head>
                <th class="px-4 py-3">{{ __('live.col_class') }}</th>
                <th class="px-4 py-3 text-center hidden md:table-cell">{{ __('live.col_when') }}</th>
                <th class="px-4 py-3 text-center hidden xl:table-cell">{{ __('live.col_service') }}</th>
                <th class="px-4 py-3 text-center hidden md:table-cell">{{ __('ui.status') }}</th>
                <th class="px-4 py-3 hidden md:table-cell"></th>
            </x-slot:head>
            @foreach ($classes as $class)
                @php $service = $class->provider(); @endphp
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-semibold text-ink">{{ $class->title }}</p>
                        <p class="mt-0.5 text-xs text-muted">{{ $class->audienceLabel() }}@if ($class->series_id) · {{ __('live.weekly') }}@endif</p>
                        <p @class(['mt-0.5 text-xs hidden md:block xl:hidden', 'text-muted' => $service, 'font-semibold text-danger' => ! $service])>{{ __('live.service_'.($service ?? 'none')) }}</p>
                        <div class="md:hidden">
                            <p class="mt-1 text-xs text-muted">{{ dt_label($class->starts_at) }} · {{ $class->durationLabel() }}</p>
                            @include('admin.live-classes._clock')
                            <p @class(['mt-1 text-xs', 'text-muted' => $service, 'font-semibold text-danger' => ! $service])>{{ __('live.service_'.($service ?? 'none')) }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">@include('live._state') @include('admin.live-classes._actions')</div>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-center hidden md:table-cell whitespace-nowrap"><span class="block text-ink">{{ dt_label($class->starts_at) }}</span><span class="text-xs text-muted">{{ $class->durationLabel() }}</span>@include('admin.live-classes._clock')</td>
                    <td @class(['px-4 py-3 text-center hidden xl:table-cell', 'text-muted' => $service, 'font-semibold text-danger' => ! $service])>{{ __('live.service_'.($service ?? 'none')) }}</td>
                    <td class="px-4 py-3 text-center hidden md:table-cell">@include('live._state')</td>
                    <td class="px-4 py-3 hidden md:table-cell"><div class="flex justify-end">@include('admin.live-classes._actions')</div></td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $classes->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
