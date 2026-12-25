<?php

namespace App\Http\Controllers;

use App\Services\Media\UploadMirror;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * /storage/... is normally answered by the web server itself. A request arrives here only when the file is not on this
 * server's disk, as after a deploy: it is brought back from the lasting copy and shown.
 */
class UploadController extends Controller
{
    public function __invoke(string $path, UploadMirror $mirror): BinaryFileResponse
    {
        $file = UploadMirror::accepts($path) ? Storage::disk('public')->path($path) : null;
        abort_unless($file !== null && $mirror->restore($path, $file), 404);

        return response()->file($file, ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
