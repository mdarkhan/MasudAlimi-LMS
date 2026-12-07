<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use App\Services\Audit\AuditLogger;
use App\Services\Media\AudioStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON endpoints behind the lesson form's audio uploader (perm:lessons.manage). The file itself goes
 * from the browser straight to Cloudflare R2; these only reserve, confirm or cancel.
 */
class AudioUploadController extends Controller
{
    public function __construct(
        private readonly AudioStorageService $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
            'duration' => ['nullable', 'numeric', 'min:0'],
        ]);

        $upload = $this->storage->begin(
            $request->user(),
            $data['name'],
            (int) $data['size'],
            isset($data['duration']) ? (int) round((float) $data['duration']) : null,
        );

        return response()->json([
            'id' => $upload['file']->getKey(),
            'url' => $upload['url'],
            'headers' => $upload['headers'],
        ]);
    }

    public function complete(MediaFile $media): JsonResponse
    {
        $file = $this->storage->complete($media);

        $this->audit->log('media.uploaded', $file, null, [
            'name' => $file->original_name,
            'size_bytes' => $file->size_bytes,
        ]);

        return response()->json($this->present($file));
    }

    /** Cancel an upload, or drop a just-uploaded file that no lesson uses yet. */
    public function destroy(MediaFile $media): JsonResponse
    {
        abort_if($media->lessons()->exists(), 409);

        $this->storage->delete($media);

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function present(MediaFile $file): array
    {
        return [
            'id' => $file->getKey(),
            'name' => $file->original_name,
            'size' => $file->sizeLabel(),
            'duration' => $file->durationLabel(),
            'seconds' => $file->duration_seconds,
            'play_url' => $this->storage->playUrl($file),
        ];
    }
}
