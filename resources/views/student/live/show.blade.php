@php $talk = $class->showsComments(); @endphp
<x-layout.student :title="$class->title" :heading="false">
    <div @class(['max-w-3xl' => ! $talk, 'lc-beside' => $talk])>
        <div class="min-w-0">@include('live._stage', ['joinUrl' => route('student.live.join', $class)])</div>
        @if ($talk)@include('live._comments')@endif
    </div>
</x-layout.student>
