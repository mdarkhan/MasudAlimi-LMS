<?php

namespace App\Services\Live;

use App\Models\LiveClass;
use App\Models\LiveComment;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Comments beside a live class (owner 2026-12-27): signed-in listeners write, reply and like; staff also mark a comment as
 * answered, remove any, and switch the comments off. The only writer of live_comments and live_comment_likes.
 *
 * Every change takes the class's next `comments_rev` inside its transaction. That update locks the class row until commit, so
 * numbers become visible in order and "everything after N" (feed) can never skip one.
 */
class LiveCommentService
{
    /** A page that has just opened gets this many of the newest comments, with their replies. */
    public const FIRST_LOAD = 200;

    /** How many days after its class a comment may be kept; 0 = for good. */
    public const KEEP_DAYS = [7, 30, 90, 0];

    public const CLOSED = 'closed';

    public const OFF = 'off';

    public const REMOVED = 'removed';

    public function __construct(private readonly AuditLogger $audit, private readonly SettingService $settings, private readonly LiveListenerService $listeners) {}

    public static function moderates(?User $user): bool
    {
        return $user !== null && ! $user->isStudent() && $user->hasPermission('lessons.manage');
    }

    /** May students hide their name (owner 2026-12-27): one switch for every class, on admin → লাইভ ক্লাস. */
    public function anonymousAllowed(): bool
    {
        return (bool) $this->settings->get('live_comments_anonymous');
    }

    /** Comments already written without a name stay that way. */
    public function allowAnonymous(bool $allowed, User $actor): void
    {
        $was = $this->anonymousAllowed();
        if ($was === $allowed) {
            return;
        }
        $this->settings->set(['live_comments_anonymous' => $allowed]);
        $this->audit->log('settings.live_anonymous_updated', null, ['allowed' => $was], ['allowed' => $allowed], $actor);
    }

    public function keepDays(): int
    {
        return (int) $this->settings->get('live_comments_days');
    }

    public function keepFor(int $days, User $actor): void
    {
        $was = $this->keepDays();
        if ($was === $days) {
            return;
        }
        $this->settings->set(['live_comments_days' => $days]);
        $this->audit->log('settings.live_comments_days_updated', null, ['days' => $was], ['days' => $days], $actor);
    }

    /** When a finished class's comments go by themselves; null = they stay. */
    public function goesAt(LiveClass $class): ?CarbonInterface
    {
        return $this->keepDays() > 0 ? ($class->ended_at ?? $class->closes_at)->addDays($this->keepDays()) : null;
    }

    /** Everything written beside a finished class, for good (likes and replies go with it). The class itself stays. */
    public function clear(LiveClass $class, User $actor): int
    {
        if ($class->isOpen()) {
            throw ValidationException::withMessages(['live_class' => __('live.c_clear_after')]);
        }

        return DB::transaction(function () use ($class, $actor) {
            $count = LiveComment::query()->where('live_class_id', $class->getKey())->whereNull('removed_at')->count();
            LiveComment::query()->where('live_class_id', $class->getKey())->delete();
            if ($count > 0) {
                $this->audit->log('live_class.comments_cleared', $class, ['count' => $count], null, $actor);
            }

            return $count;
        });
    }

    /** Daily: the comments of classes that finished longer ago than staff want to keep them. */
    public function prune(): int
    {
        if ($this->keepDays() < 1) {
            return 0;
        }
        $old = LiveClass::query()->whereRaw('COALESCE(ended_at, closes_at) < ?', [now()->subDays($this->keepDays())])->whereHas('comments')->pluck('id');

        return $old->isEmpty() ? 0 : LiveComment::query()->whereIn('live_class_id', $old)->delete();
    }

    /** Why this person cannot write right now; null = they can. Staff may write while the comments are off for students. */
    public function refusal(LiveClass $class, User $user): ?string
    {
        return match (true) {
            ! $class->hasComments() || ! $class->isOpen() => self::CLOSED,
            ! $class->comments_on && ! self::moderates($user) => self::OFF,
            $this->listeners->isUserRemoved($class, $user) => self::REMOVED,
            default => null,
        };
    }

    /**
     * What changed after $since (0 = a page that has just opened).
     *
     * @return array{rev: int, open: bool, on: bool, anonymous: bool, comments: list<array<string, mixed>>}
     */
    public function feed(LiveClass $class, ?User $viewer, int $since): array
    {
        // Read before the comments: one written in between is simply fetched again next time.
        $rev = (int) DB::table('live_classes')->where('id', $class->getKey())->value('comments_rev');

        return [
            'rev' => $rev,
            'open' => $class->isOpen(),
            'on' => (bool) $class->comments_on,
            'anonymous' => $this->anonymousAllowed(),
            'comments' => $rev > $since ? $this->present($this->changed($class, $since), $viewer) : [],
        ];
    }

    /** @return Collection<int, LiveComment> */
    private function changed(LiveClass $class, int $since): Collection
    {
        $all = LiveComment::query()->where('live_class_id', $class->getKey());
        if ($since > 0) {
            return $all->where('rev', '>', $since)->orderBy('id')->get();
        }
        $threads = (clone $all)->whereNull('parent_id')->whereNull('removed_at')->orderByDesc('id')->limit(self::FIRST_LOAD)->pluck('id');

        return $all->whereNull('removed_at')->where(fn ($q) => $q->whereIn('id', $threads)->orWhereIn('parent_id', $threads))->orderBy('id')->get();
    }

    public function post(LiveClass $class, User $user, string $body, ?LiveComment $to = null, bool $anonymous = false): LiveComment
    {
        return DB::transaction(function () use ($class, $user, $body, $to, $anonymous) {
            $staff = self::moderates($user);
            $rev = $this->nextRev($class);
            $parent = $to?->parent_id ?? $to?->getKey();   // a reply to a reply joins the same thread
            if ($staff && $parent !== null) {
                LiveComment::query()->whereKey($parent)->whereNull('answered_at')->update(['answered_at' => now(), 'rev' => $rev]);
            }

            return LiveComment::query()->create([
                'live_class_id' => $class->getKey(), 'user_id' => $user->getKey(), 'parent_id' => $parent,
                'reply_to_id' => $to?->parent_id !== null ? $to->getKey() : null,
                'body' => $body, 'by_staff' => $staff, 'anonymous' => $anonymous && ! $staff, 'rev' => $rev,
            ]);
        });
    }

    public function like(LiveComment $comment, User $user, bool $liked): void
    {
        DB::transaction(function () use ($comment, $user, $liked) {
            $changed = $liked
                ? DB::table('live_comment_likes')->insertOrIgnore(['live_comment_id' => $comment->getKey(), 'user_id' => $user->getKey(), 'created_at' => now()])
                : DB::table('live_comment_likes')->where('live_comment_id', $comment->getKey())->where('user_id', $user->getKey())->delete();
            if ($changed) {
                $comment->update(['rev' => $this->nextRev($comment->liveClass)]);
            }
        });
    }

    public function markAnswered(LiveComment $comment, bool $answered): void
    {
        DB::transaction(fn () => $comment->update(['answered_at' => $answered ? now() : null, 'rev' => $this->nextRev($comment->liveClass)]));
    }

    /** The words are erased for good; the empty row only tells open pages to drop it (the replies to a comment that starts a thread go with it). */
    public function remove(LiveComment $comment, User $actor): void
    {
        DB::transaction(function () use ($comment, $actor) {
            $rev = $this->nextRev($comment->liveClass);
            LiveComment::query()->where(fn ($q) => $q->whereKey($comment->getKey())->orWhere('parent_id', $comment->getKey()))
                ->whereNull('removed_at')->update(['body' => '', 'removed_at' => now(), 'rev' => $rev]);
            if ((int) $comment->user_id !== (int) $actor->getKey()) {
                // That it happened, never what it said, nor who wrote it when they hid their name.
                $this->audit->log('live_class.comment_removed', $comment->liveClass,
                    ['comment_id' => $comment->getKey()] + ($comment->anonymous ? ['anonymous' => true] : ['student_id' => $comment->user_id]), null, $actor);
            }
        });
    }

    public function switch(LiveClass $class, User $actor, bool $on): void
    {
        if ($class->comments_on === $on) {
            return;
        }
        $class->forceFill(['comments_on' => $on])->save();
        $this->audit->log('live_class.comments_switched', $class, ['comments_on' => ! $on], ['comments_on' => $on], $actor);
    }

    private function nextRev(LiveClass $class): int
    {
        $row = DB::table('live_classes')->where('id', $class->getKey());
        $row->increment('comments_rev');

        return (int) $row->value('comments_rev');
    }

    /**
     * An allow-list: never an email, phone, roll or account id; an anonymous writer is not named to anyone, staff included. Bodies are plain text and must be shown with x-text.
     *
     * @param  Collection<int, LiveComment>  $comments
     * @return list<array<string, mixed>>
     */
    public function present(Collection $comments, ?User $viewer): array
    {
        $comments = $comments->toBase();
        $acting = \App\Services\Students\StudentActing::active();   // staff in a student's panel must not learn which anonymous comment is theirs
        $ids = $comments->pluck('id');
        $authors = User::query()->with('roles:id,name')->whereIn('id', $comments->pluck('user_id')->unique())->get(['id', 'name', 'name_en', 'gender'])->keyBy('id');
        $likes = DB::table('live_comment_likes')->whereIn('live_comment_id', $ids)->selectRaw('live_comment_id, COUNT(*) as n')->groupBy('live_comment_id')->pluck('n', 'live_comment_id');
        $liked = $viewer ? DB::table('live_comment_likes')->whereIn('live_comment_id', $ids)->where('user_id', $viewer->getKey())->pluck('live_comment_id')->flip() : collect();

        return $comments->map(function (LiveComment $c) use ($authors, $likes, $liked, $viewer, $acting) {
            $base = ['id' => (int) $c->getKey(), 'parent' => $c->parent_id === null ? null : (int) $c->parent_id];
            if ($c->removed_at !== null) {
                return $base + ['removed' => true];
            }
            $author = $c->anonymous ? null : $authors->get($c->user_id);

            return $base + [
                'to' => $c->reply_to_id === null ? null : (int) $c->reply_to_id,
                'body' => $c->body,
                'name' => $c->anonymous ? __('live.c_anonymous') : ($author?->display_name ?? '—'),
                'anonymous' => $c->anonymous,
                'gender' => $author?->gender,
                'staff' => $c->by_staff,
                'ustaz' => $c->by_staff && $author?->hasRole(Role::USTAZ),
                'mine' => $viewer !== null && (int) $c->user_id === (int) $viewer->getKey() && ! ($acting && $c->anonymous),
                'time' => bn($c->created_at->format('g:i')).' '.__('messages.'.($c->created_at->format('A') === 'AM' ? 'am' : 'pm')),
                'likes' => (int) ($likes[$c->getKey()] ?? 0),
                'liked' => $liked->has($c->getKey()),
                'answered' => $c->answered_at !== null,
            ];
        })->values()->all();
    }
}
