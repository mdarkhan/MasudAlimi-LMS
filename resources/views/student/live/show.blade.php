<x-layout.student :title="$class->title" :heading="false">
    <div class="max-w-3xl">
        @include('live._stage', ['joinUrl' => route('student.live.join', $class)])
    </div>
</x-layout.student>
