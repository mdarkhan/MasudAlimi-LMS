<?php

namespace App\Services\Media;

use Illuminate\Filesystem\LocalFilesystemAdapter;

/**
 * The `public` disk: this server's folder, with every file also kept by UploadMirror. Pages keep the same
 * /storage/... addresses, so nothing that stores or shows an upload needs to know about the copy.
 */
class MirroredDisk extends LocalFilesystemAdapter
{
    public function put($path, $contents, $options = [])
    {
        $result = parent::put($path, $contents, $options);
        if ($result) {
            // For an uploaded file object the parent comes back here with the final name; $path is then a folder.
            $this->mirror()->keep($path, $this->path($path));
        }

        return $result;
    }

    public function exists($path)
    {
        return parent::exists($path) || $this->mirror()->restore($path, $this->path($path));
    }

    public function get($path)
    {
        $this->mirror()->restore($path, $this->path($path));

        return parent::get($path);
    }

    public function delete($paths)
    {
        $paths = is_array($paths) ? $paths : func_get_args();
        $result = parent::delete($paths);
        foreach ($paths as $path) {
            $this->mirror()->forget($path);
        }

        return $result;
    }

    private function mirror(): UploadMirror
    {
        return app(UploadMirror::class);
    }
}
