<?php

namespace App\Http\Controllers;

use App\Services\Settings\Appearance;
use Illuminate\Http\JsonResponse;

/**
 * The installable-app manifest (/manifest.webmanifest). Served by the app rather than as a static file so the home-screen
 * icons follow the super admin's logo choice (Appearance::LOGOS, owner 2026-12-10). Everything else is fixed.
 */
class ManifestController extends Controller
{
    public function __invoke(Appearance $look): JsonResponse
    {
        $icon = fn (string $file) => $look->logoAsset($file);
        $shortcutIcon = [['src' => $icon('icon-192.png'), 'sizes' => '192x192']];

        return response()->json([
            'name' => 'মাসউদ আলিমী',
            'short_name' => 'মাসউদ আলিমী',
            'description' => 'কুরআন, তাফসির ও সীরাত শিক্ষার একটি নির্ভরযোগ্য মাধ্যম — ক্লাস, পরীক্ষা, আমলনামা ও আল-কুরআন।',
            'lang' => 'bn',
            'dir' => 'ltr',
            'id' => '/',
            'start_url' => '/dashboard?source=app',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#F5F7F4',
            'theme_color' => '#0F6B4F',
            'categories' => ['education', 'books'],
            'icons' => [
                ['src' => $icon('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => $icon('maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'আল-কুরআন', 'url' => '/quran', 'icons' => $shortcutIcon],
                ['name' => 'পরীক্ষা', 'url' => '/exams', 'icons' => $shortcutIcon],
                ['name' => 'আমলনামা', 'url' => '/amol', 'icons' => $shortcutIcon],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
