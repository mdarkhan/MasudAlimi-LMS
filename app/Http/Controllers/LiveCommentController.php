<?php

namespace App\Http\Controllers;

use App\Models\LiveClass;
use App\Models\LiveComment;
use App\Services\Live\LiveCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments beside a live class (owner 2026-12-27). Whoever may follow the class may read them (a guest too, on a class open to
 * everyone); writing, replying and liking need an account, because the name is shown.
 */
class LiveCommentController extends Controller
{
    public function __construct(private readonly LiveCommentService $comments) {}

    public function index(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);

        return response()->json($this->comments->feed($liveClass, $request->user(), max(0, $request->integer('after'))))
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);
        if ($reason = $this->comments->refusal($liveClass, $request->user())) {
            return response()->json(['reason' => $reason], 409);
        }
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.LiveComment::MAX_LENGTH],
            'to' => ['nullable', 'integer'],
            'anonymous' => ['nullable', 'boolean'],
        ]);
        // Switched off meanwhile: refused, never posted under the name the student meant to hide.
        $anonymous = (bool) ($data['anonymous'] ?? false);
        if ($anonymous && ! $this->comments->anonymousAllowed()) {
            return response()->json(['reason' => 'named'], 409);
        }
        // Fails closed: a reply only goes to a comment of this very class that is still there.
        $to = isset($data['to']) ? LiveComment::query()->where('live_class_id', $liveClass->getKey())->whereNull('removed_at')->find($data['to']) : null;
        if (isset($data['to']) && $to === null) {
            return response()->json(['reason' => 'gone'], 409);
        }

        $body = trim(preg_replace('/\n{3,}/', "\n\n", str_replace("\r\n", "\n", $data['body'])));
        $comment = $this->comments->post($liveClass, $request->user(), $body, $to, $anonymous);

        return response()->json(['comment' => $this->comments->present(collect([$comment]), $request->user())[0]], 201);
    }

    public function like(Request $request, LiveComment $liveComment): JsonResponse
    {
        $class = $this->classOf($request, $liveComment);
        $liked = (bool) $request->validate(['liked' => ['required', 'boolean']])['liked'];
        if ($reason = $this->comments->refusal($class, $request->user())) {
            return response()->json(['reason' => $reason], 409);
        }
        $this->comments->like($liveComment, $request->user(), $liked);

        return response()->json(['ok' => true]);
    }

    public function answered(Request $request, LiveComment $liveComment): JsonResponse
    {
        $this->classOf($request, $liveComment);
        abort_unless(LiveCommentService::moderates($request->user()) && $liveComment->parent_id === null, 403);
        $this->comments->markAnswered($liveComment, (bool) $request->validate(['answered' => ['required', 'boolean']])['answered']);

        return response()->json(['ok' => true]);
    }

    /** One's own comment, or any for staff. */
    public function destroy(Request $request, LiveComment $liveComment): JsonResponse
    {
        $this->classOf($request, $liveComment);
        abort_unless(LiveCommentService::moderates($request->user()) || (int) $liveComment->user_id === (int) $request->user()->getKey(), 403);
        $this->comments->remove($liveComment, $request->user());

        return response()->json(['ok' => true]);
    }

    /** Staff open or close the comments for the listeners. */
    public function switch(Request $request, LiveClass $liveClass): JsonResponse
    {
        abort_unless(LiveCommentService::moderates($request->user()), 403);
        $this->comments->switch($liveClass, $request->user(), (bool) $request->validate(['on' => ['required', 'boolean']])['on']);

        return response()->json(['on' => $liveClass->comments_on]);
    }

    private function classOf(Request $request, LiveComment $comment): LiveClass
    {
        abort_if($comment->removed_at !== null, 404);
        $this->authorizeFor($request, $comment->liveClass);

        return $comment->liveClass;
    }

    private function authorizeFor(Request $request, LiveClass $class): void
    {
        abort_unless($class->hasComments() && $class->followableBy($request->user()), 404);
    }
}
