<x-layout.public :title="$class->title" :description="$class->note ? \Illuminate\Support\Str::limit($class->note, 150) : null" :canonical="route('live.show', $class)" :wide="$class->showsComments()">
    @php $talk = $class->showsComments(); @endphp
    <div @class(['mx-auto px-4 py-8 sm:px-6 sm:py-12', 'max-w-3xl' => ! $talk, 'max-w-7xl lc-beside' => $talk])>
        <div class="min-w-0">@include('live._stage', ['joinUrl' => null])</div>
        @if ($talk)@include('live._comments')@endif
    </div>
</x-layout.public>
