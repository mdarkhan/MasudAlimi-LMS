<?php

return [
    /*
    | Serve pictures (book and course covers, the logo) through Cloudflare's image transformations, resized to the
    | width they are shown at and in WebP/AVIF. Needs "Transformations" turned on for the zone in Cloudflare
    | (Images > Transformations). If a resized copy cannot be loaded, the page falls back to the original file.
    */
    'cdn_resize' => (bool) env('IMAGE_CDN_RESIZE', env('APP_ENV') === 'production'),
];
