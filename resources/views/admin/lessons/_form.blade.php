@php
    // Seed the Alpine resource editor from old input, else the lesson's resources.
    $resourceRows = old('resources', isset($lesson)
        ? $lesson->resources->map(fn ($r) => ['label' => $r->label, 'url' => $r->url, 'kind' => $r->kind])->values()->all()
        : []);
    if (empty($resourceRows)) {
        $resourceRows = [['label' => '', 'url' => '', 'kind' => 'link']];
    }
    // A class is recorded, or held live (owner 2026-12-24). $live = its live class still to come or on now.
    $liveOn = \App\Support\Features::on('live_classes');
    $live = isset($lesson) ? $lesson->activeLive() : null;
    $wasLive = $liveOn && ! $live && isset($lesson) && $lesson->liveClass?->stateAt() === \App\Models\LiveClass::ENDED ? $lesson->liveClass : null;
    $classType = $liveOn ? old('class_type', $live ? 'live' : 'recorded') : 'recorded';
@endphp

<div class="grid gap-6 lg:grid-cols-3" x-data="{ type: @js($classType) }">
    <div class="lg:col-span-2 space-y-5">
        <x-ui.card>
            <div class="space-y-5">
                <x-ui.field :label="__('admin.course')" name="course_id" required>
                    <x-ui.select name="course_id">
                        @foreach ($courses as $course)
                            <option value="{{ $course->id }}" @selected(old('course_id', $lesson->course_id ?? null) == $course->id)>{{ $course->title }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('courses.title')" name="title" required>
                    <x-ui.input name="title" :value="old('title', $lesson->title ?? '')" />
                </x-ui.field>
                <x-ui.field :label="__('admin.description')" name="description">
                    <x-ui.textarea name="description">{{ old('description', $lesson->description ?? '') }}</x-ui.textarea>
                </x-ui.field>
                <x-ui.field :label="__('lessons.syllabus')" name="syllabus">
                    <x-ui.textarea name="syllabus">{{ old('syllabus', $lesson->syllabus ?? '') }}</x-ui.textarea>
                </x-ui.field>
            </div>
        </x-ui.card>

        @if ($liveOn)
            <x-ui.card>
                <h2 class="font-bold text-ink mb-3">{{ __('live.type') }}</h2>
                <input type="hidden" name="class_type" value="{{ $classType }}" :value="type">
                <div class="segmented flex w-full">
                    @foreach (['recorded', 'live'] as $t)
                        <button type="button" @click="type = '{{ $t }}'" :aria-current="type === '{{ $t }}' ? 'true' : 'false'" class="segmented-item flex-1 !text-sm py-1.5">{{ __('live.type_'.$t) }}</button>
                    @endforeach
                </div>
                <p class="mt-3 text-sm text-muted" x-show="type === 'recorded'" @if ($classType === 'live') x-cloak @endif>{{ $wasLive ? __('live.was_live', ['date' => dt_label($wasLive->starts_at)]) : __('live.type_recorded_hint') }}</p>
                <p class="mt-3 text-sm text-muted" x-show="type === 'live'" @if ($classType !== 'live') x-cloak @endif>{{ __('live.type_live_hint') }}</p>
                @if ($live)<x-ui.alert type="warning" class="mt-3" x-show="type === 'recorded'" x-cloak>{{ __('live.to_recorded_warning') }}</x-ui.alert>@endif
            </x-ui.card>
            <div x-show="type === 'live'" @if ($classType !== 'live') x-cloak @endif>@include('admin.lessons._live')</div>
        @endif
        <div x-show="type === 'recorded'" @if ($classType === 'live') x-cloak @endif>@include('admin.lessons._audio')</div>

        {{-- Resources --}}
        <x-ui.card x-data="{ rows: {{ Illuminate\Support\Js::from($resourceRows) }} }">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-ink">{{ __('lessons.resources_heading') }}</h2>
                <button type="button" @click="rows.push({ label: '', url: '', kind: 'link' })" class="tap text-sm font-semibold text-brand hover:underline">{{ __('lessons.add') }}</button>
            </div>
            <div class="space-y-3">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_auto] gap-2 items-start">
                        <input x-model="row.label" :name="`resources[${i}][label]`" placeholder="{{ __('lessons.label_placeholder') }}" aria-label="{{ __('lessons.label_placeholder') }}"
                               class="rounded-xl bg-surface-raised border border-line px-3 py-2 text-base sm:text-sm outline-none focus:border-brand">
                        <input x-model="row.url" :name="`resources[${i}][url]`" placeholder="{{ __('lessons.link_optional') }}" aria-label="{{ __('lessons.link_optional') }}"
                               class="rounded-xl bg-surface-raised border border-line px-3 py-2 text-base sm:text-sm outline-none focus:border-brand">
                        <div class="flex items-center gap-1">
                            <select x-model="row.kind" aria-label="{{ __('lessons.kind_label') }}" :name="`resources[${i}][kind]`" class="rounded-xl bg-surface-raised border border-line px-2 py-2 text-base sm:text-sm outline-none focus:border-brand">
                                <option value="link">{{ __('lessons.kind_link') }}</option>
                                <option value="book">{{ __('lessons.kind_book') }}</option>
                                <option value="file">{{ __('lessons.kind_file') }}</option>
                                <option value="note">{{ __('lessons.kind_note') }}</option>
                            </select>
                            <button type="button" @click="rows.splice(i, 1)" class="p-2 text-muted hover:text-danger" aria-label="{{ __('lessons.remove') }}"><x-ui.icon name="close" class="w-4 h-4" /></button>
                        </div>
                    </div>
                </template>
            </div>
            <p class="text-xs text-muted mt-3">{{ __('lessons.resources_hint') }}</p>
        </x-ui.card>
    </div>

    {{-- Sidebar meta --}}
    <div class="space-y-5">
        <x-ui.card>
            <h2 class="font-bold text-ink mb-4">{{ __('lessons.info') }}</h2>
            <div class="space-y-4">
                <div x-show="type === 'recorded'" @if ($classType === 'live') x-cloak @endif class="space-y-4">
                <x-ui.field :label="__('lessons.date')" name="held_on" :hint="__('lessons.date_hint')">
                    <x-ui.input name="held_on" type="date" :value="old('held_on', optional($lesson->held_on ?? null)->format('Y-m-d'))" />
                </x-ui.field>
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.field :label="__('lessons.minutes')" name="duration_minutes">
                        <x-ui.input name="duration_minutes" type="number" min="0" :value="old('duration_minutes', $lesson->duration_minutes ?? '')" />
                    </x-ui.field>
                    <x-ui.field :label="__('lessons.duration_label')" name="duration_label">
                        <x-ui.input name="duration_label" :value="old('duration_label', $lesson->duration_label ?? '')" />
                    </x-ui.field>
                </div>
                <x-ui.field :label="__('lessons.video_url')" name="video_url" :hint="__('lessons.video_url_hint')">
                    <x-ui.input name="video_url" :value="old('video_url', $lesson->video_url ?? '')" placeholder="https://www.youtube.com/watch?v=..." />
                </x-ui.field>
                </div>
                <label class="flex items-center gap-2 text-sm text-ink pt-1">
                    <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $lesson->is_published ?? true)) class="rounded border-line text-brand focus:ring-brand">
                    {{ __('admin.published') }}
                </label>
                @if (\App\Support\Features::on('presence'))
                    <input type="hidden" name="presence_on" value="0">
                    <label class="flex items-center gap-2 text-sm text-ink">
                        <input type="checkbox" name="presence_on" value="1" @checked(old('presence_on', $lesson->presence_on ?? true)) class="rounded border-line text-brand focus:ring-brand">
                        {{ __('presence.class_on') }}
                    </label>
                @endif
            </div>
        </x-ui.card>
    </div>
</div>
