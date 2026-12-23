<x-layout.public :title="$class->title" :description="$class->note ? \Illuminate\Support\Str::limit($class->note, 150) : null" :canonical="route('live.show', $class)">
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-12">
        @include('live._stage', ['joinUrl' => null])
    </div>
</x-layout.public>
