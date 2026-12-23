<x-layout.admin :title="$course->title" :heading="$course->title">
    <x-ui.breadcrumbs :items="[__('nav.courses') => route('admin.courses.index'), $course->title => null]" class="mb-5" />
    <x-ui.card class="max-w-2xl">
        <form method="POST" action="{{ route('admin.courses.update', $course) }}" enctype="multipart/form-data" class="space-y-5">
            @csrf @method('PUT')
            <x-ui.field :label="__('courses.title')" name="title" required>
                <x-ui.input name="title" :value="old('title', $course->title)" />
            </x-ui.field>
            <x-ui.field :label="__('admin.slug')" name="slug" :hint="__('courses.slug_hint')">
                <x-ui.input name="slug" :value="old('slug', $course->slug)" dir="ltr" />
            </x-ui.field>
            <x-ui.field :label="__('admin.description')" name="description">
                <x-ui.textarea name="description">{{ old('description', $course->description) }}</x-ui.textarea>
            </x-ui.field>
            <label class="flex items-center gap-2 text-sm text-ink">
                <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $course->is_published)) class="rounded border-line text-brand focus:ring-brand">
                {{ __('admin.published') }}
            </label>
            <p class="text-xs text-muted">{{ __('courses.order_hint') }}</p>
            @include('admin.courses._public', ['course' => $course])
            @include('admin.courses._registration', ['course' => $course])
            {{-- Course-topper rewards: position → points --}}
            <div class="border-t border-line pt-5 space-y-2"
                 x-data="{ rows: @js(old('topper_rewards', $course->topperRewardRows() ?: [['position' => 1, 'points' => '']])) }">
                <p class="text-sm font-semibold text-ink">{{ __('courses.topper_rewards') }}</p>
                <p class="text-xs text-muted">{{ __('courses.topper_rewards_hint') }}</p>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-muted w-14">{{ __('courses.position') }}</span>
                        <input type="number" min="1" :name="'topper_rewards['+i+'][position]'" x-model="row.position" aria-label="{{ __('courses.position') }}"
                               class="w-20 rounded-lg border border-line bg-surface-raised px-2 py-1.5 text-base sm:text-sm text-ink outline-none focus:border-brand">
                        <span class="text-muted">→</span>
                        <input type="number" min="1" :name="'topper_rewards['+i+'][points]'" x-model="row.points" aria-label="{{ __('courses.points') }}"
                               placeholder="{{ __('courses.points') }}"
                               class="w-24 rounded-lg border border-line bg-surface-raised px-2 py-1.5 text-base sm:text-sm text-ink outline-none focus:border-brand">
                        <span class="text-xs text-muted">{{ __('courses.points') }}</span>
                        <button type="button" @click="rows.splice(i, 1)" class="tap ms-1 px-1.5 text-muted hover:text-danger" aria-label="{{ __('ui.delete') }}">&times;</button>
                    </div>
                </template>
                <button type="button" @click="rows.push({ position: rows.length + 1, points: '' })"
                        class="tap gap-1 text-sm font-medium text-brand hover:underline">
                    <span class="text-base leading-none">+</span> {{ __('courses.add_position') }}
                </button>
            </div>

            <div class="flex justify-between gap-3 border-t border-line pt-5">
                {{-- Delete uses a separate form (declared below) to avoid nesting. --}}
                <x-ui.button type="submit" form="course-delete" variant="ghost" class="text-danger">{{ __('ui.delete') }}</x-ui.button>
                <div class="flex gap-3">
                    <x-ui.button :href="route('admin.courses.index')" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
                    <x-ui.button type="submit">{{ __('admin.save_changes') }}</x-ui.button>
                </div>
            </div>
        </form>

        <form id="course-delete" method="POST" action="{{ route('admin.courses.destroy', $course) }}" class="hidden"
              data-confirm="{{ __('admin.confirm_delete_course') }}">
            @csrf @method('DELETE')
        </form>
    </x-ui.card>

    {{-- Award the configured topper rewards to the current course toppers. --}}
    <x-ui.card class="max-w-2xl mt-5">
        <h3 class="font-bold text-ink mb-1">{{ __('courses.award_toppers') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('courses.award_toppers_hint') }}</p>
        <form method="POST" action="{{ route('admin.courses.award-toppers', $course) }}"
              data-confirm="{{ __('courses.award_confirm') }}">
            @csrf
            <x-ui.button type="submit" variant="secondary">{{ __('courses.award_toppers') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layout.admin>
