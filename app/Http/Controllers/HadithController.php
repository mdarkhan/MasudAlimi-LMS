<?php

namespace App\Http\Controllers;

use App\Support\HadithMeta;
use Illuminate\View\View;

/**
 * Hadith reader (owner 2026-12-08). The pages are only a shell, like the Quran reader: the browser fetches the Arabic
 * and Bengali text straight from the public-domain fawazahmed0/hadith-api on jsDelivr. Nothing is stored or proxied.
 */
class HadithController extends Controller
{
    public function index(): View
    {
        return view('hadith.index');
    }

    public function book(string $book): View
    {
        abort_unless(HadithMeta::exists($book), 404);

        return view('hadith.book', ['book' => $book]);
    }

    public function chapter(string $book, int $chapter): View
    {
        abort_unless(HadithMeta::exists($book) && HadithMeta::hasChapter($book, $chapter), 404);

        return view('hadith.chapter', ['book' => $book, 'chapter' => $chapter]);
    }
}
