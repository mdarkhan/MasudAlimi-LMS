<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Review\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** ভুল প্রশ্নের অনুশীলন: today's due questions, one at a time; checked on the server. */
class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $review) {}

    public function index(Request $request): View
    {
        $this->review->sync($request->user());

        return view('student.review', [
            'counts' => $this->review->counts($request->user()),
            'questions' => $this->review->dueQuestions($request->user()),
        ]);
    }

    public function answer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'item' => ['required', 'integer'],
            'options' => ['required', 'array', 'min:1', 'max:12'],
            'options.*' => ['integer'],
        ]);

        return response()->json($this->review->answer($request->user(), $data['item'], $data['options']));
    }
}
