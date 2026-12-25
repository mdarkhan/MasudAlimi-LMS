{{-- One paper form, half an A4 page (210 × 148.5 mm). $course = the course printed on it, or null = left blank. --}}
@php
    $dg = fn ($v) => \App\Services\Import\BengaliText::toBengaliDigits((string) $v);
    $fee = $course && $course->requiresEnrollment() && $course->hasFee() ? $course->fee : null;
    $askFee = $course === null || $fee !== null;
    $askMode = $course === null || $course->attendance_choice;
@endphp
<section class="af">
    <header>
        <img src="{{ logo_asset('icon-192.png') }}" alt="">
        <div><b>মাসউদ আলিমী</b><span>masudalimi.com</span></div>
        <h2>ভর্তি ফর্ম</h2>
        <p class="af-roll">রোল <i></i><small>অফিস পূরণ করবে</small></p>
    </header>
    <div class="af-row"><p class="af-line"><b>নাম (বাংলায়)</b><i></i></p></div>
    <div class="af-row"><p class="af-line"><b>নাম (ইংরেজিতে)</b><i></i></p></div>
    <div class="af-row"><p class="af-line"><b>পিতা / স্বামীর নাম (বাংলায়)</b><i></i></p></div>
    <div class="af-row"><p class="af-line"><b>পিতা / স্বামীর নাম (ইংরেজিতে)</b><i></i></p></div>
    <div class="af-row">
        <p class="af-digits"><b>মোবাইল নম্বর</b>@for ($i = 0; $i < 11; $i++)<i></i>@endfor</p>
        <p class="af-ticks"><span><i></i>পুরুষ</span><span><i></i>মহিলা</span></p>
    </div>
    <div class="af-row">
        <p class="af-line"><b>কোর্স</b>@if ($course)<strong>{{ $course->title }}</strong>@else<i></i>@endif</p>
        @if ($askMode)<p class="af-ticks"><span><i></i>অফলাইন</span><span><i></i>অনলাইন</span></p>@endif
    </div>
    @if ($askMode && ($course === null || $course->online_needs_reason))
        <div class="af-row"><p class="af-line"><b>অনলাইন হলে কারণ</b><i></i></p></div>
    @endif
    @if ($askFee)
        <div class="af-pay">
            <div class="af-row">
                <p class="af-ticks"><b>কোর্স ফি{{ $fee ? ' '.$dg(number_format($fee)).' টাকা' : '' }}</b><span><i></i>ক্যাশ</span><span><i></i>বিকাশ</span><span><i></i>নগদ</span><span><i></i>রকেট</span><span><i></i>অন্যান্য</span></p>
                <p class="af-line"><b>তারিখ</b><i></i></p>
            </div>
            <div class="af-row">
                <p class="af-line" style="flex: 1"><b>টাকা</b><i></i></p>
                <p class="af-line" style="flex: 2"><b>রসিদ নং / TrxID</b><i></i></p>
                <p class="af-line" style="flex: 2"><b>প্রেরকের নম্বর</b><i></i></p>
            </div>
        </div>
    @endif
    <footer><p><i></i>শিক্ষার্থীর স্বাক্ষর ও তারিখ</p><p><i></i>উস্তাযের স্বাক্ষর</p></footer>
</section>
