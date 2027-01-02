<x-layout.admin :title="__('nav.lessons')" :heading="__('lessons.admin_heading')">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            <x-ui.button :href="route('admin.lessons.bulk', array_filter(['course' => $courseFilter]))" variant="secondary"><x-ui.icon name="import" class="w-4 h-4" /> {{ __('lessons.bulk_button') }}</x-ui.button>
            <x-ui.button :href="route('admin.lessons.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('lessons.new_lesson') }}</x-ui.button>
        </div>
    </x-slot:actions>
    <div class="flex flex-col sm:flex-row sm:items-center gap-3 mb-6">
        <form method="GET" class="flex-1">
            <x-ui.select name="course" aria-label="{{ __('admin.course') }}" onchange="this.form.submit()" class="sm:w-64">
                <option value="">{{ __('admin.all_courses') }}</option>
                <x-course.options :courses="$courses" value="slug" :selected="$courseFilter" />
            </x-ui.select>
        </form>
        @if (count($drafts))
            <form method="POST" action="{{ route('admin.lessons.bulk.publish') }}" data-confirm="{{ __('lessons.bulk_publish_confirm') }}">
                @csrf
                @foreach ($drafts as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
                <x-ui.button type="submit" variant="ghost">{{ __('lessons.bulk_publish_all', ['n' => bn(count($drafts))]) }}</x-ui.button>
            </form>
        @endif
    </div>

    @if ($lessons->isEmpty())
        <x-ui.card><x-ui.empty :title="__('lessons.no_lessons')"><x-slot:action><x-ui.button :href="route('admin.lessons.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('lessons.new_lesson') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @elseif ($folds->isNotEmpty())
        @foreach ($folds as $fold)
            <x-course.fold :course="$fold['course']" :note="__('courses.fold_lessons', ['n' => bn($fold['items']->count())])">
                @include('admin.lessons._table', ['rows' => $fold['items']->take($perPage)])
                @if ($fold['items']->count() > $perPage)
                    <p class="mt-4 text-center"><x-ui.button :href="route('admin.lessons.index', ['course' => $fold['course']->slug])" variant="secondary" size="sm" class="btn-outline">{{ __('courses.fold_all') }}</x-ui.button></p>
                @endif
            </x-course.fold>
        @endforeach
    @else
        @include('admin.lessons._table', ['rows' => $lessons])
        <div class="mt-6">{{ $lessons->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
