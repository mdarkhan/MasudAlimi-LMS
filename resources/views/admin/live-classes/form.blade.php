@php
    use App\Models\LiveClass;
    $heading = $class ? __('live.edit_heading') : __('live.new');
    $target = old('target', $class ? ($class->course_id ? 'course:'.$class->course_id : $class->audience) : ($courses->isNotEmpty() ? 'course:'.$courses->first()->id : 'students'));
    $config = ['mode' => old('mode', $class->mode ?? 'link'), 'target' => $target, 'url' => (string) old('url', $class?->url), 'duration' => (string) old('duration', $class ? $class->durationMinutes() : 60),
        'repeat' => (bool) old('repeat'), 'links' => (object) $lastLinks];
    $sendEmail = session()->hasOldInput() ? old('send_email') : ($class?->send_email ?? true);
@endphp
<x-layout.admin :title="$heading" :heading="$heading">
    <form method="POST" action="{{ $class ? route('admin.live-classes.update', $class) : route('admin.live-classes.store') }}" class="max-w-3xl">
        @csrf
        @if ($class) @method('PUT') @endif
        <div x-data="liveForm(@js($config))">
            <x-ui.card class="space-y-5">
                <x-ui.field :label="__('live.target')" name="target" :required="true">
                    <x-ui.select name="target" x-model="target">
                        @if ($courses->isNotEmpty())
                            <optgroup label="{{ __('live.target_course') }}">
                                @foreach ($courses as $course)
                                    <option value="course:{{ $course->id }}" @selected($target === 'course:'.$course->id)>{{ $course->title }}{{ $course->is_published ? '' : ' ('.__('live.course_hidden').')' }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        <optgroup label="{{ __('live.target_everyone') }}">
                            <option value="students" @selected($target === 'students')>{{ __('live.audience_students') }}</option>
                            <option value="public" @selected($target === 'public')>{{ __('live.audience_public') }}</option>
                        </optgroup>
                    </x-ui.select>
                </x-ui.field>
                @if (! $class?->lesson_id && \App\Support\Features::on('presence'))
                    <p class="text-xs text-muted" x-show="target.startsWith('course:')" x-cloak>{{ __('presence.live_hint') }}
                        <a href="{{ route('admin.lessons.create') }}" class="font-semibold text-brand underline">{{ __('lessons.new_lesson') }}</a></p>
                @endif
                <x-ui.field :label="__('live.title')" name="title" :required="true">
                    <x-ui.input name="title" maxlength="200" required :value="old('title', $class?->title)" />
                </x-ui.field>
                @include('admin.live-classes._timing', ['prefix' => ''])
                @include('admin.live-classes._method', ['prefix' => '', 'url' => old('url', $class?->url)])
                <p class="text-xs text-muted" x-show="mode === 'audio'" x-cloak>{{ __('live.rec_only_lessons') }}</p>
                <x-ui.field :label="__('live.note')" name="note" :hint="__('live.note_hint')">
                    <x-ui.textarea name="note" rows="3" maxlength="2000">{{ old('note', $class?->note) }}</x-ui.textarea>
                </x-ui.field>

                @unless ($class)
                    <div class="rounded-xl border border-line bg-surface-raised p-4">
                        <label class="flex items-center gap-2 text-sm font-semibold text-ink"><input type="checkbox" name="repeat" value="1" x-model="repeat" @checked(old('repeat')) class="rounded border-line text-brand"> {{ __('live.repeat') }}</label>
                        <div x-show="repeat" x-cloak class="mt-4 grid gap-4 sm:grid-cols-2">
                            <fieldset>
                                <legend class="mb-1.5 text-sm font-semibold text-ink">{{ __('live.repeat_days') }}</legend>
                                <div class="flex flex-wrap gap-x-4 gap-y-2">
                                    {{-- The week as it runs here: Saturday first. --}}
                                    @foreach ([6, 0, 1, 2, 3, 4, 5] as $day)
                                        <label class="inline-flex items-center gap-1.5 text-sm text-ink"><input type="checkbox" name="repeat_days[]" value="{{ $day }}" @checked(in_array((string) $day, array_map('strval', (array) old('repeat_days', [])), true)) class="rounded border-line text-brand"> {{ __('live.days')[$day] }}</label>
                                    @endforeach
                                </div>
                                @error('repeat_days')<p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>@enderror
                            </fieldset>
                            <x-ui.field :label="__('live.repeat_until')" name="repeat_until">
                                <x-ui.input type="date" name="repeat_until" :value="old('repeat_until')" />
                            </x-ui.field>
                        </div>
                    </div>
                @endunless

                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="send_email" value="1" @checked($sendEmail) class="rounded border-line text-brand"> {{ __('live.send_email') }}</label>
                    @include('admin.live-classes._mail-hint')
                    <p class="text-xs text-muted">{{ __('live.reminder_hint') }}</p>
                    @if ($following > 0)
                        <label class="flex items-center gap-2 text-sm font-semibold text-ink"><input type="checkbox" name="following" value="1" @checked(old('following')) class="rounded border-line text-brand"> {{ __('live.apply_following', ['n' => bn($following)]) }}</label>
                    @endif
                </div>
            </x-ui.card>
        </div>
        <div class="mt-6 flex justify-end gap-3">
            <x-ui.button :href="route('admin.live-classes.index')" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit">{{ __('live.save') }}</x-ui.button>
        </div>
    </form>
</x-layout.admin>
