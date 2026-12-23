<?php

namespace App\Http\Controllers;

use App\Models\LiveClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The page of a live class open to everyone (YouTube or our own live audio). Every other class is 404 here. */
class LiveClassController extends Controller
{
    public function show(Request $request, LiveClass $liveClass): View|RedirectResponse
    {
        abort_unless(LiveClass::query()->openToEveryone()->whereKey($liveClass->getKey())->exists(), 404);

        return $request->user()?->isStudent()
            ? redirect()->route('student.live.show', $liveClass)
            : view('public.live', ['class' => $liveClass]);
    }
}
