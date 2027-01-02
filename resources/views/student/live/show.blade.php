@php $talk = $class->showsComments(); @endphp
<x-layout.student :title="$class->title" :heading="false">
    <x-ui.on-time name="live" :at="$class->nextStageChangeAt()" :every="$class->phase() === 'waiting' ? 30 : null" :class="$talk ? 'lc-beside' : 'max-w-3xl'">
        <div class="min-w-0">@include('live._stage', ['joinUrl' => route('student.live.join', $class)])</div>
        @if ($talk)@include('live._comments')@endif
    </x-ui.on-time>
</x-layout.student>
