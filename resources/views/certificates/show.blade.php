@php
    $en = app()->getLocale() === 'en';
    $bnMonths = [1 => 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    $date = \App\Services\Import\BengaliText::toBengaliDigits($cert->issued_at->format('j')).' '.$bnMonths[$cert->issued_at->month].' '.\App\Services\Import\BengaliText::toBengaliDigits($cert->issued_at->format('Y'));
@endphp
{{-- A printable course certificate (owner 2026-12-08). A4 landscape; "Save as PDF" from the browser's print dialog keeps
     the Bengali text exact (server-side PDF tools cannot shape Bengali correctly). Everything on the page is the
     snapshot taken on the day of issue; the QR opens the public verification page. --}}
<x-layout.base :title="__('certificates.title').' — '.$cert->course_title" :noindex="true" area="app">
    <style>
        @page { size: A4 landscape; margin: 0; }
        .cert-page { min-height: 100vh; display: grid; place-items: center; padding: 24px 12px; background: var(--surface); }
        .cert { position: relative; width: min(1123px, 100%); aspect-ratio: 297 / 210; background: #fffdf7; color: #1F2A26;
                border-radius: 6px; box-shadow: 0 30px 60px -30px rgb(0 0 0 / .35); overflow: hidden; container-type: inline-size; }
        .cert * { box-sizing: border-box; }
        .cert-frame { position: absolute; inset: 2.2cqw; border: .35cqw solid #0F6B4F; border-radius: 1cqw; }
        .cert-frame::before { content: ''; position: absolute; inset: .7cqw; border: .12cqw solid #B98B2E; border-radius: .6cqw; }
        .cert-corner { position: absolute; width: 9cqw; height: 9cqw; color: #B98B2E; }
        .cert-corner svg { width: 100%; height: 100%; }
        .cert-body { position: absolute; inset: 5cqw 7cqw 4.5cqw; display: flex; flex-direction: column; align-items: center; text-align: center; }
        .cert-pattern { position: absolute; inset: 0; opacity: .05; background-image: radial-gradient(circle at 50% 50%, #0F6B4F 1px, transparent 1.2px); background-size: 1.6cqw 1.6cqw; }
        .cert-logo { width: 6cqw; height: 6cqw; border-radius: 1.3cqw; }
        .cert-bismillah { font-size: 2cqw; color: #0F6B4F; margin-top: .6cqw; direction: rtl; }
        .cert-title { font-size: 4.6cqw; font-weight: 900; color: #0F6B4F; line-height: 1.05; margin-top: .8cqw; letter-spacing: .02em; }
        .cert-title-en { font-family: Georgia, 'Times New Roman', serif; font-size: 1.35cqw; letter-spacing: .35em; text-transform: uppercase; color: #B98B2E; margin-top: .4cqw; }
        .cert-certify { font-size: 1.55cqw; color: #4b5753; margin-top: 2cqw; }
        .cert-name { font-size: 3.9cqw; font-weight: 800; color: #1F2A26; margin-top: .6cqw; line-height: 1.15; padding: 0 2cqw .5cqw; border-bottom: .12cqw solid #B98B2E; }
        .cert-name-en { font-family: Georgia, 'Times New Roman', serif; font-size: 1.5cqw; color: #4b5753; margin-top: .5cqw; font-style: italic; }
        .cert-text { font-size: 1.6cqw; color: #374440; margin-top: 1.4cqw; line-height: 1.6; }
        .cert-course { display: inline-block; font-weight: 800; color: #0F6B4F; font-size: 2.2cqw; }
        .cert-dua { font-size: 1.2cqw; color: #6a7672; margin-top: .9cqw; font-style: italic; }
        .cert-foot { margin-top: auto; width: 100%; display: grid; grid-template-columns: 1fr auto 1fr; align-items: end; gap: 2cqw; }
        .cert-meta { text-align: start; font-size: 1.1cqw; color: #4b5753; line-height: 1.7; }
        .cert-meta b { color: #1F2A26; }
        .cert-seal { width: 9cqw; height: 9cqw; border-radius: 50%; display: grid; place-items: center; text-align: center;
                     background: radial-gradient(circle at 35% 30%, #f1d68f, #c99a3f 60%, #a27a28); color: #fff; font-weight: 800; font-size: 1.05cqw; line-height: 1.25;
                     box-shadow: inset 0 0 0 .35cqw rgb(255 255 255 / .35), 0 .4cqw 1cqw -.3cqw rgb(0 0 0 / .4); }
        .cert-sign { justify-self: end; text-align: center; font-size: 1.1cqw; color: #4b5753; }
        .cert-sign img { display: block; width: 15cqw; height: 6cqw; object-fit: contain; margin: 0 auto -.7cqw; }
        .cert-sign-name { font-size: 1.7cqw; font-weight: 800; color: #1F2A26; display: inline-block; border-top: .12cqw solid #1F2A26; padding-top: .4cqw; min-width: 16cqw; text-align: center; }
        .cert-qr { display: flex; align-items: center; gap: 1cqw; margin-top: .6cqw; }
        .cert-qr svg { width: 6.5cqw; height: 6.5cqw; background: #fff; padding: .25cqw; border-radius: .4cqw; }
        .cert-qr span { font-size: .95cqw; color: #6a7672; direction: ltr; }
        @media screen and (max-width: 640px) { .cert-page { min-height: 0; } }
        @media print {
            html, body { background: #fff !important; }
            .no-print { display: none !important; }
            /* Some PDF viewers draw a shadow as a grey square; on paper the seal has a plain ring instead. */
            .cert-seal { box-shadow: none; border: .35cqw solid rgb(255 255 255 / .35); background-origin: border-box; }
            .cert-page { padding: 0; min-height: auto; display: block; background: #fff; }
            .cert { width: 297mm; height: 210mm; aspect-ratio: auto; box-shadow: none; border-radius: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>

    <div class="no-print flex flex-wrap items-center justify-center gap-3 px-4 pt-5">
        @if (auth()->user()?->isStudent())<x-ui.button :href="route('student.certificates.index')" variant="secondary" size="sm"><x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('certificates.back') }}</x-ui.button>@endif
        <x-ui.button type="button" size="sm" onclick="window.print()"><x-ui.icon name="download" class="w-4 h-4" /> {{ __('certificates.print') }}</x-ui.button>
        <p class="w-full text-center text-xs text-muted">{{ __('certificates.print_hint') }}</p>
    </div>

    <div class="cert-page">
        <article class="cert" lang="bn">
            <div class="cert-pattern"></div>
            <div class="cert-frame"></div>
            @foreach (['top:1.2cqw;left:1.2cqw' => 0, 'top:1.2cqw;right:1.2cqw' => 90, 'bottom:1.2cqw;right:1.2cqw' => 180, 'bottom:1.2cqw;left:1.2cqw' => 270] as $pos => $rot)
                <span class="cert-corner" style="{{ $pos }};transform:rotate({{ $rot }}deg)">
                    <svg viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                        <path d="M8 60 V20 a12 12 0 0 1 12 -12 H60" />
                        <path d="M18 60 V28 a10 10 0 0 1 10 -10 H60" stroke-width="1.2" />
                        <path d="M30 30 l6 -12 l6 12 l-6 12 z" fill="currentColor" stroke="none" opacity=".85" />
                        <circle cx="66" cy="8" r="3" fill="currentColor" stroke="none" />
                        <circle cx="8" cy="66" r="3" fill="currentColor" stroke="none" />
                    </svg>
                </span>
            @endforeach

            <div class="cert-body">
                <img src="{{ logo_asset('icon-192.png') }}" alt="" class="cert-logo">
                <p class="cert-bismillah font-arabic">بِسْمِ ٱللَّٰهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ</p>
                <h1 class="cert-title">সনদপত্র</h1>
                <p class="cert-title-en">Certificate of Completion</p>

                <p class="cert-certify">এই মর্মে প্রত্যয়ন করা যাচ্ছে যে</p>
                <p class="cert-name">{{ $cert->student_name }}</p>
                @if ($cert->student_name_en)<p class="cert-name-en">{{ $cert->student_name_en }}</p>@endif

                <p class="cert-text">মাসউদ আলিমী-র তত্ত্বাবধানে পরিচালিত<br><span class="cert-course">“{{ $cert->course_title }}”</span><br>কোর্সটি সফলভাবে সম্পন্ন করেছেন।</p>
                <p class="cert-dua">আল্লাহ তাআলা তাঁর ইলমে বরকত দান করুন এবং আমলের তাওফিক দিন।</p>

                <div class="cert-foot">
                    <div class="cert-meta">
                        <div>প্রদানের তারিখ: <b>{{ $date }}</b></div>
                        <div>ক্রমিক নং: <b dir="ltr">{{ $cert->serial }}</b></div>
                        <div class="cert-qr">{!! $qr !!}<span>{{ __('certificates.verify_at') }}:<br>{{ preg_replace('#^https?://#', '', $cert->verifyUrl()) }}</span></div>
                    </div>
                    <div class="cert-seal">মাসউদ<br>আলিমী<br>✦</div>
                    <div class="cert-sign">
                        {{-- The ustaz's signature: the one set under Admin → যাকাত --}}
                        <img src="{{ $signature }}" alt="">
                        <span class="cert-sign-name">মাসউদ আলিমী</span>
                    </div>
                </div>
            </div>
        </article>
    </div>
</x-layout.base>
