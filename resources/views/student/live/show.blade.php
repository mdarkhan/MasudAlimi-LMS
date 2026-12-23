<x-layout.student :title="$class->title" :heading="false">
    <x-ui.breadcrumbs :items="[__('live.heading') => route('student.live.index'), $class->title => null]" class="mb-5" />
    <div class="max-w-3xl">
        @include('live._stage', ['joinUrl' => route('student.live.join', $class)])
    </div>
</x-layout.student>
