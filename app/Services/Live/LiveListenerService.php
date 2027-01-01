<?php

namespace App\Services\Live;

use App\Models\LiveClass;
use App\Models\LiveListener;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Students\StudentActing;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Who is in a live audio class, and removing someone from it (owner 2026-12-29). The only writer of live_listeners. A listener's
 * page says "still here" each time it asks how the class stands; a page that is silent for HERE_SECONDS has left. A removed person
 * stays out until staff let them back in. A guest is known only by a hash of their session, so a new browser is a new guest.
 */
class LiveListenerService
{
    /** A playing page reports every 30 s. */
    public const HERE_SECONDS = 75;

    public function __construct(private readonly AuditLogger $audit, private readonly RealtimeSfu $sfu) {}

    public function isRemoved(LiveClass $class, Request $request): bool
    {
        return $this->rowOf($class, self::who($request))?->removed_at !== null;
    }

    public function isUserRemoved(LiveClass $class, User $user): bool
    {
        return $this->rowOf($class, 'u:'.$user->getKey())?->removed_at !== null;
    }

    /** Still in the class. False = removed by staff. */
    public function here(LiveClass $class, Request $request, bool $listening): bool
    {
        // A staff member looking at a student's panel is not that student.
        if (StudentActing::active()) {
            return ! $this->isRemoved($class, $request);
        }
        $row = LiveListener::query()->createOrFirst(
            ['live_class_id' => $class->getKey(), 'who' => self::who($request)],
            ['user_id' => $request->user()?->getKey(), 'joined_at' => now()],
        );
        if ($row->removed_at !== null) {
            return false;
        }
        if (! $this->isHere($row)) {
            $row->joined_at = now();
        }
        $row->fill(['seen_at' => now(), 'listening' => $listening])->save();
        // হাজিরা: a signed-in student still hearing the class earns the time since their last report.
        if ($listening && $request->user() !== null && $class->lesson_id !== null) {
            app(\App\Services\Attendance\MediaProgressService::class)->liveBeat($class, $request->user());
        }

        return true;
    }

    public function connected(LiveClass $class, Request $request, string $session, ?string $mid): void
    {
        if (! StudentActing::active()) {
            $this->rowOf($class, self::who($request))?->update(['session' => $session, 'mid' => $mid]);
        }
    }

    public function left(LiveClass $class, Request $request): void
    {
        if (! StudentActing::active()) {
            $this->rowOf($class, self::who($request))?->update(['seen_at' => null, 'listening' => false]);
        }
    }

    /** Out of the class, for every page they have open. Staff cannot be removed. */
    public function remove(LiveListener $listener, LiveClass $class, User $actor): void
    {
        abort_if($listener->user !== null && ! $listener->user->isStudent(), 422);
        if ($listener->removed_at !== null) {
            return;
        }
        $listener->update(['removed_at' => now(), 'seen_at' => null, 'listening' => false]);
        $this->audit->log('live_class.listener_removed', $class, after: ['user_id' => $listener->user_id], actor: $actor);
        if ($listener->session !== null && $listener->mid !== null) {
            try {
                $this->sfu->cut($listener->session, $listener->mid);
            } catch (RealtimeException $e) {
                // Usually already gone. Their page stops by itself the next time it asks.
                Log::info('Live audio listener was already disconnected', ['live_class_id' => $class->getKey(), 'error' => $e->getMessage()]);
            }
        }
    }

    public function readmit(LiveListener $listener, LiveClass $class, User $actor): void
    {
        if ($listener->removed_at === null) {
            return;
        }
        $listener->update(['removed_at' => null, 'session' => null, 'mid' => null]);
        $this->audit->log('live_class.listener_readmitted', $class, after: ['user_id' => $listener->user_id], actor: $actor);
    }

    /** @return array{here: list<array<string, mixed>>, removed: list<array<string, mixed>>} */
    public function people(LiveClass $class): array
    {
        $rows = LiveListener::query()->where('live_class_id', $class->getKey())->with('user')->orderBy('id')->get();
        $guests = $rows->whereNull('user_id')->pluck('id')->values()->flip();
        $show = fn (Collection $some) => $some->map(fn (LiveListener $l) => [
            'id' => $l->id,
            'name' => $l->user?->display_name ?? __('live.p_guest', ['n' => bn($guests[$l->id] + 1)]),
            'roll' => $l->user?->isStudent() ? bn((string) $l->user->roll) : null,
            'gender' => $l->user?->gender,
            'guest' => $l->user === null,
            'staff' => $l->user !== null && ! $l->user->isStudent(),
            'listening' => $l->listening,
        ])->values()->all();

        return [
            'here' => $show($rows->filter(fn (LiveListener $l) => $l->removed_at === null && $this->isHere($l))->sortBy([['listening', 'desc'], ['joined_at', 'asc']])),
            'removed' => $show($rows->whereNotNull('removed_at')),
        ];
    }

    public function prune(): int
    {
        $over = LiveClass::query()->whereRaw('COALESCE(ended_at, cancelled_at, closes_at) < ?', [now()->subDay()])->pluck('id');

        return $over->isEmpty() ? 0 : LiveListener::query()->whereIn('live_class_id', $over)->delete();
    }

    private function isHere(LiveListener $row): bool
    {
        return $row->seen_at?->gte(now()->subSeconds(self::HERE_SECONDS)) === true;
    }

    private function rowOf(LiveClass $class, string $who): ?LiveListener
    {
        return LiveListener::query()->where('live_class_id', $class->getKey())->where('who', $who)->first();
    }

    private static function who(Request $request): string
    {
        return $request->user() ? 'u:'.$request->user()->getKey() : 'g:'.hash_hmac('sha256', $request->session()->getId(), (string) config('app.key'));
    }
}
