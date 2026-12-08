<x-layout.student :title="__('certificates.student_heading')" :heading="__('certificates.student_heading')">
    <p class="text-sm text-muted mb-5">{{ __('certificates.student_intro') }}</p>
    @if ($certificates->isEmpty())
        <x-ui.card><x-ui.empty icon="results" :title="__('certificates.student_none')" /></x-ui.card>
    @else
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($certificates as $c)
                <a href="{{ route('student.certificates.show', $c->code) }}" class="group relative overflow-hidden rounded-2xl border border-gold/40 bg-gradient-to-br from-amber-50 to-card dark:from-amber-500/10 p-5 hover:-translate-y-0.5 transition-all">
                    <span class="absolute -right-6 -top-6 w-24 h-24 rounded-full bg-gold/15"></span>
                    <div class="relative flex items-start gap-4">
                        <span class="w-12 h-12 rounded-2xl bg-gold/20 text-gold-ink grid place-items-center shrink-0"><x-ui.icon name="results" class="w-6 h-6" /></span>
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-gold-ink">{{ __('certificates.title') }} · {{ $c->serial }}</p>
                            <p class="font-bold text-ink text-lg mt-0.5">{{ $c->course_title }}</p>
                            <p class="text-xs text-muted mt-1">{{ __('certificates.issued_on', ['date' => app()->getLocale() === 'en' ? $c->issued_at->format('j M Y') : bn($c->issued_at->format('d/m/Y'))]) }}</p>
                            <p class="text-sm font-semibold text-brand mt-3 group-hover:underline">{{ __('certificates.open') }} →</p>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</x-layout.student>
