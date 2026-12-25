{{-- The printable admission form (owner 2026-12-25): two to an A4 page with a cutting line. The paper is always Bengali and
     light; "Save as PDF" in the print dialog makes the PDF (server PDF tools cannot shape Bengali). --}}
<x-layout.base :title="__('admission.paper_title')" :noindex="true" area="app">
    <style>
        @page { size: A4 portrait; margin: 0; }
        .af-sheet { width: 210mm; height: 296.5mm; margin: 0 auto; background: #fff; color: #1F2A26; position: relative; overflow: hidden; line-height: 1.35; }
        .af-sheet::after { content: '✂'; position: absolute; left: 5mm; top: 148.25mm; transform: translateY(-50%); font-size: 11pt; line-height: 1; color: #5d6b65; background: #fff; padding-right: 1.5mm; }
        .af { height: 148.25mm; padding: 8mm 13mm 7mm; box-sizing: border-box; display: flex; flex-direction: column; justify-content: space-between; font-size: 11pt; }
        .af + .af { border-top: .3mm dashed #5d6b65; }
        .af i { font-style: normal; }
        .af b { font-weight: 700; white-space: nowrap; }
        .af header { display: flex; align-items: center; gap: 3mm; padding-bottom: 3mm; border-bottom: .6mm solid #0F6B4F; }
        .af header img { width: 13mm; height: 13mm; object-fit: contain; }
        .af header div b { display: block; font-size: 14pt; font-weight: 800; color: #0F6B4F; line-height: 1.2; }
        .af header div span { font-size: 9pt; color: #374440; }
        .af h2 { margin: 0 auto; font-size: 17pt; font-weight: 800; }
        .af-roll { display: grid; grid-template-columns: auto 26mm; align-items: center; column-gap: 2mm; line-height: 1.2; font-weight: 700; }
        .af-roll i { height: 9mm; border: .35mm solid #1F2A26; border-radius: 1.2mm; }
        .af-roll small { grid-column: 2; margin-top: 1.2mm; font-size: 7.5pt; line-height: 1.3; font-weight: 400; color: #374440; text-align: center; }
        .af-row { display: flex; align-items: flex-end; gap: 6mm; }
        .af-line { display: flex; align-items: flex-end; gap: 2mm; flex: 1; min-width: 0; }
        .af-line i { flex: 1; min-width: 8mm; height: 7.5mm; border-bottom: .3mm solid #5d6b65; }
        .af-line strong { font-weight: 800; color: #0F6B4F; }
        .af-digits { display: flex; align-items: center; }
        .af-digits b { margin-right: 2.5mm; }
        .af-digits i { width: 7mm; height: 8mm; border: .3mm solid #5d6b65; margin-left: -.3mm; }
        .af-ticks { display: flex; align-items: center; gap: 4.5mm; white-space: nowrap; }
        .af-digits + .af-ticks { margin-left: auto; }
        .af-ticks span { display: inline-flex; align-items: center; gap: 1.5mm; }
        .af-ticks i { width: 4.2mm; height: 4.2mm; border: .35mm solid #1F2A26; border-radius: .7mm; }
        .af-pay { border: .3mm solid #9fb0a7; border-radius: 2mm; padding: 1.5mm 3mm 3mm; display: grid; gap: 1.5mm; }
        .af-pay .af-line, .af-pay .af-ticks { font-size: 10pt; }
        .af-pay .af-row { gap: 4mm; }
        .af footer { display: flex; justify-content: space-between; gap: 30mm; font-size: 9.5pt; text-align: center; }
        .af footer p { flex: 1; }
        .af footer i { display: block; height: 9mm; border-bottom: .3mm solid #1F2A26; margin-bottom: 1mm; }
        @media screen { .af-wrap { overflow-x: auto; padding: 20px 12px 40px; } .af-sheet { box-shadow: 0 20px 50px -25px rgb(0 0 0 / .5); } }
        @media print {
            html, body { background: #fff !important; min-height: 0 !important; }
            .no-print { display: none !important; }
            .af-sheet { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>

    <div class="no-print mx-auto max-w-3xl px-4 pt-5">
        <h1 class="mb-3 text-xl font-bold text-ink">{{ __('admission.paper_title') }}</h1>
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1 basis-60">
                <x-ui.field :label="__('admission.paper_course')" name="course">
                    <x-ui.select name="course" onchange="this.form.submit()">
                        <option value="">{{ __('admission.paper_blank') }}</option>
                        @foreach ($courses as $c)<option value="{{ $c->id }}" @selected($course?->id === $c->id)>{{ $c->title }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
            </div>
            <x-ui.button type="button" onclick="window.print()"><x-ui.icon name="printer" class="w-4 h-4" /> {{ __('admission.paper_print') }}</x-ui.button>
            <x-ui.button :href="route('admin.students.admission')" variant="secondary" class="btn-outline">{{ __('admission.paper_back') }}</x-ui.button>
        </form>
        <p class="mt-2 text-sm text-muted">{{ __('admission.paper_hint') }}</p>
    </div>

    <div class="af-wrap">
        <div class="af-sheet" lang="bn">
            @include('admin.students._admission-form')
            @include('admin.students._admission-form')
        </div>
    </div>
</x-layout.base>
