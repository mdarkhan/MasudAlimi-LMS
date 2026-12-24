<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Course;
use App\Services\Settings\SettingService;
use App\Support\RichText;
use App\Support\StructuredData;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Public page about the ustaz. Everything on it comes from Settings → "About the Ustaz"; no bio = no page (404). */
class AboutController extends Controller
{
    public function __invoke(SettingService $settings): View
    {
        $about = $settings->group('about');
        $bio = RichText::toHtml($about['about_bio'] ?? '');
        abort_if($bio === '', 404);

        return view('public.about', [
            'bio' => $bio,
            'description' => StructuredData::plain($bio),
            'photo' => filled($about['about_photo'] ?? '') ? url(Storage::disk(config('filesystems.uploads_disk'))->url($about['about_photo'])) : null,
            'courses' => Course::query()->where('is_published', true)->orderBy('sort_order')->get(['id', 'slug', 'title']),
            'books' => Book::query()->published()->orderBy('sort_order')->get(['id', 'slug', 'title']),
        ]);
    }
}
