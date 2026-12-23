{{-- Homepage card + public course page (owner 2026-12-19): how many first classes anyone may open, and the card's
     background image. Shared by create and edit. $course is null on create. --}}
<div class="border-t border-line pt-5 space-y-5">
    <div>
        <p class="text-sm font-semibold text-ink">{{ __('courses.public_heading') }}</p>
        <p class="text-xs text-muted">{{ __('courses.public_intro') }}</p>
    </div>

    <x-ui.field :label="__('courses.free_lessons')" name="free_lessons" :hint="__('courses.free_lessons_hint')">
        <x-ui.input type="number" name="free_lessons" min="0" :max="\App\Models\Course::MAX_FREE_LESSONS" class="max-w-32"
                    :value="old('free_lessons', $course?->free_lessons ?? 2)" />
    </x-ui.field>

    <div x-data="{ preview: null, remove: false }" class="space-y-3">
        <p class="text-sm font-medium text-ink">{{ __('courses.cover') }}</p>
        <div class="relative h-36 w-full max-w-sm overflow-hidden rounded-2xl border border-line" x-show="! remove">
            <template x-if="preview"><img :src="preview" alt="" class="absolute inset-0 w-full h-full object-cover"></template>
            <template x-if="! preview">
                <div>
                    @if ($course?->coverUrl())
                        <img src="{{ $course->coverUrl() }}" alt="" class="absolute inset-0 w-full h-full object-cover">
                    @else
                        <div class="absolute inset-0 bg-gradient-to-br from-panel to-panel-2"></div>
                        <div class="absolute inset-0 grid place-items-center text-xs text-white/80">{{ __('courses.cover_none') }}</div>
                    @endif
                </div>
            </template>
            <div class="absolute inset-0 bg-gradient-to-t from-black/70 to-transparent"></div>
            <p class="absolute bottom-3 left-4 right-4 text-white font-black text-lg truncate">{{ $course?->title ?? __('courses.title') }}</p>
        </div>
        <x-ui.field name="cover" :hint="__('courses.cover_hint')">
            <input type="file" name="cover" data-shrink aria-label="{{ __('courses.cover') }}" accept="image/png,image/jpeg,image/webp"
                   @change="const f = $event.target.files[0]; preview = f ? URL.createObjectURL(f) : null; if (f) remove = false"
                   class="w-full text-sm text-ink file:me-3 file:rounded-lg file:border-0 file:bg-brand-tint file:text-brand-strong file:px-3 file:py-1.5 file:text-sm file:font-semibold">
        </x-ui.field>
        @if ($course?->cover_path)
            <label class="flex items-center gap-2 text-sm text-ink">
                <input type="checkbox" name="remove_cover" value="1" x-model="remove" class="rounded border-line text-danger focus:ring-rose-500">
                {{ __('courses.cover_remove') }}
            </label>
        @endif
    </div>
</div>
