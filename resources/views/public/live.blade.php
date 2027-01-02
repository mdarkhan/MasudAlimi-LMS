<x-layout.public :title="$class->title" :description="$class->note ? \Illuminate\Support\Str::limit($class->note, 150) : null" :canonical="route('live.show', $class)" :wide="$class->hasComments()">
    @php $talk = $class->showsComments(); @endphp
    <x-ui.on-time name="live" :at="$class->nextStageChangeAt()" :every="$class->phase() === 'waiting' ? 30 : null" :class="'mx-auto px-4 py-8 sm:px-6 sm:py-12 '.($talk ? 'max-w-7xl lc-beside' : 'max-w-3xl')">
        <div class="min-w-0">@include('live._stage', ['joinUrl' => null])</div>
        @if ($talk)@include('live._comments')@endif
    </x-ui.on-time>
</x-layout.public>
