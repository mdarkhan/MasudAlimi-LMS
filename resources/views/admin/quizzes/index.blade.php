@php
    $statusMeta = [
        'draft' => ['neutral', __('quizzes.status_draft')],
        'scheduled' => ['info', __('quizzes.status_scheduled')],
        'published' => ['success', __('quizzes.status_published')],
        'archived' => ['warning', __('quizzes.status_archived')],
    ];
    $me = auth()->user();
@endphp
<x-layout.admin :title="__('nav.quizzes')" :heading="__('quizzes.admin_heading')">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            @if ($me->hasPermission('quizzes.import'))
                <x-ui.button :href="route('admin.quizzes.import.form')" variant="secondary"><x-ui.icon name="import" class="w-4 h-4" /> {{ __('dashboard.import') }}</x-ui.button>
            @endif
            @if ($me->hasPermission('quizzes.create'))
                <x-ui.button :href="route('admin.quizzes.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('quizzes.new_quiz') }}</x-ui.button>
            @endif
        </div>
    </x-slot:actions>
    <div class="flex flex-col xl:flex-row xl:items-center gap-3 mb-6">
        <form method="GET" class="flex-1 flex flex-col sm:flex-row gap-3">
            <x-ui.search-input class="flex-1" :value="$search" :label="__('quizzes.title_search_placeholder')" />
            <x-ui.select name="status" aria-label="{{ __('ui.status') }}" class="sm:w-40" onchange="this.form.submit()">
                <option value="">{{ __('admin.all_statuses') }}</option>
                @foreach ($statusMeta as $val => [$c, $label])
                    <option value="{{ $val }}" @selected($status === $val)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="course" aria-label="{{ __('admin.course') }}" class="sm:w-44" onchange="this.form.submit()">
                <option value="">{{ __('admin.all_courses') }}</option>
                <x-course.options :courses="$courses" value="slug" :selected="$courseFilter" />
            </x-ui.select>
        </form>
    </div>

    @if ($quizzes->isEmpty())
        <x-ui.card><x-ui.empty :title="__('quizzes.no_quizzes')">{{ __('quizzes.no_quizzes_hint') }}<x-slot:action><x-ui.button :href="route('admin.quizzes.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('quizzes.new_quiz') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @elseif ($folds->isNotEmpty())
        @if ($current->isNotEmpty())
            <section class="mb-8">
                <h2 class="mb-3 font-bold text-ink">{{ __('quizzes.current_heading') }}</h2>
                @include('admin.quizzes._table', ['rows' => $current])
            </section>
            <h2 class="mb-3 font-bold text-ink">{{ __('quizzes.past_heading') }}</h2>
        @endif
        @foreach ($folds as $fold)
            <x-course.fold :level="$current->isEmpty() ? 'h2' : 'h3'" :course="$fold['course']" :open="$folds->count() === 1 && $current->isEmpty()" :note="__('exams.fold_count', ['n' => bn($fold['items']->count())])">
                @include('admin.quizzes._table', ['rows' => $fold['course'] ? $fold['items']->take($perPage) : $fold['items']])
                @if ($fold['course'] && $fold['items']->count() > $perPage)
                    <p class="mt-4 text-center"><x-ui.button :href="route('admin.quizzes.index', ['course' => $fold['course']->slug])" variant="secondary" size="sm" class="btn-outline">{{ __('quizzes.fold_all') }}</x-ui.button></p>
                @endif
            </x-course.fold>
        @endforeach
    @else
        @include('admin.quizzes._table', ['rows' => $quizzes])
        <div class="mt-6">{{ $quizzes->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
