<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Course;
use App\Models\Faq;
use App\Models\FeedbackForm;
use App\Models\Lesson;
use App\Models\Notice;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Calendar\CalendarService;
use App\Services\Calendar\PrayerTimeService;
use App\Services\Settings\SettingService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class PublicController extends Controller
{
    public function __construct(
        private readonly CalendarService $calendar,
        private readonly SettingService $settings,
        private readonly PrayerTimeService $prayers,
    ) {}

    /** The homepage heading + subheading: the super admin's text for this language, else the built-in one. */
    private function heroText(): array
    {
        $lang = app()->getLocale() === 'en' ? 'en' : 'bn';
        $pick = fn (string $key) => filled($v = trim((string) $this->settings->get($key.'_'.$lang))) ? $v : __('public.'.$key);

        return ['pre' => $pick('hero_title_pre'), 'emphasis' => $pick('hero_title_emphasis'), 'subtitle' => $pick('hero_subtitle')];
    }

    public function home(): View
    {
        $courses = Course::query()
            ->where('is_published', true)
            ->withCount(['lessons' => fn ($q) => $q->where('is_published', true)])
            ->orderBy('sort_order')
            ->get();

        return view('public.home', [
            'calendar' => $this->calendar->all(),
            'prayer' => $this->prayers->status(),
            'upcomingEvents' => $this->calendar->upcomingIslamicOccasions(),
            'books' => Book::query()->published()->with('purchaseLinks')->orderBy('sort_order')->limit(10)->get(),
            'courses' => $courses,
            // The hero strip highlights numbers that are reliably non-zero for a young
            // site (a fresh install may have zero articles for a while, which reads as
            // a weakness); the full article count still has its own section below.
            'stats' => [
                'students' => User::students()->count(),
                'courses' => $courses->count(),
                'lessons' => Lesson::query()->where('is_published', true)->count(),
                'books' => Book::query()->published()->count(),
            ],
            'about' => $this->settings->group('about'),
            'hero' => $this->heroText(),
            'telegramUrl' => $this->settings->get('telegram_url'),
            'upcomingQuiz' => $this->nextOfficialQuiz(),
            'liveClass' => \App\Support\Features::on('live_classes') ? app(\App\Services\Live\LiveClassService::class)->nextPublic() : null,
            'notices' => Notice::query()
                ->activeAt()
                ->forAudience(Notice::AUDIENCE_PUBLIC)
                ->where('show_card', true)
                ->orderByDesc('priority')
                ->limit(3)
                ->get(),
            'featuredPost' => Post::query()->public()->where('is_featured', true)->latest('published_at')->first()
                ?? Post::query()->public()->whereNotNull('question')->latest('published_at')->first(),
            'recentPosts' => Post::query()
                ->public()
                ->with('category:id,name,slug')
                ->latest('published_at')
                ->limit(3)
                ->get(),
            'faqs' => app(\App\Services\Faq\FaqService::class)->ordered(Faq::query()->forPublic()->with('section')->get()),
            'openFeedback' => $this->openFeedbackForms(),
        ]);
    }

    /**
     * Feedback forms to invite people to from the homepage hero (owner request 2026-12-06: students were
     * missing them). Open + published only, never a draft. Guests and staff see forms anyone may answer
     * (`is_public`) and forms for every student (the /f/ link asks those to log in first); a signed-in
     * student sees what is addressed to them or public, minus anything they already answered.
     * Closing soonest first. Only title/description/deadline/size are shown — never answers.
     *
     * @return \Illuminate\Support\Collection<int, FeedbackForm>
     */
    private function openFeedbackForms(): \Illuminate\Support\Collection
    {
        $user = auth()->user();
        $student = $user !== null && ! $user->isAdmin() ? $user : null;

        return FeedbackForm::query()
            ->openAt()
            ->hiddenFromStaffVisit()
            ->whereNotNull('published_at')
            ->whereNotNull('slug')
            ->when($student, fn ($q) => $q
                ->where(fn ($w) => $w->where('is_public', true)->orWhere(fn ($a) => $a->addressedTo($student)))
                ->whereDoesntHave('responses', fn ($r) => $r->where('user_id', $student->getKey())))
            ->when(! $student, fn ($q) => $q
                ->where(fn ($w) => $w->where('is_public', true)->orWhere('audience', FeedbackForm::AUDIENCE_ALL)))
            ->withCount('questions')
            ->orderByRaw('closes_at IS NULL')->orderBy('closes_at')->latest('published_at')
            ->limit(2)
            ->get(['id', 'title', 'slug', 'description', 'is_anonymous', 'is_public', 'closes_at', 'published_at']);
    }

    /**
     * The single most relevant official quiz to announce publicly: an already-open one
     * first, else the soonest upcoming one. Only title/course/schedule are ever touched —
     * never marks, questions, or the answer key (CLAUDE.md #2, #7).
     */
    private function nextOfficialQuiz(): ?Quiz
    {
        $now = Carbon::now();

        return Quiz::query()
            ->whereIn('status', [Quiz::STATUS_SCHEDULED, Quiz::STATUS_PUBLISHED])
            ->with('course:id,title')
            ->get(['id', 'course_id', 'slug', 'title', 'status', 'starts_at', 'ends_at'])
            ->filter(fn (Quiz $quiz) => in_array($quiz->officialState($now), [Quiz::STATE_OPEN, Quiz::STATE_UPCOMING], true))
            ->sort(function (Quiz $a, Quiz $b) use ($now) {
                $aOpen = $a->officialState($now) === Quiz::STATE_OPEN;
                $bOpen = $b->officialState($now) === Quiz::STATE_OPEN;

                return ($bOpen <=> $aOpen) ?: ($a->starts_at?->getTimestamp() ?? 0) <=> ($b->starts_at?->getTimestamp() ?? 0);
            })
            ->first();
    }
}
