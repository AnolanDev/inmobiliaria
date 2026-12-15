<?php

/*
|--------------------------------------------------------------------------
| Media (photos, video and map)
|--------------------------------------------------------------------------
|
| Size limits are what the product allows. The limit a visitor actually
| gets is the smaller of these and what the server's PHP accepts
| (upload_max_filesize, post_max_size): see App\Support\UploadLimit. The
| hosting limits are not confirmed yet, so never assume the server takes
| the video maximum.
|
*/

return [

    /*
     * Where uploaded media is stored and served from: the "public" disk,
     * served through the public/storage link (php artisan storage:link).
     */
    'disk' => env('MEDIA_DISK', 'public'),

    'photos' => [
        'max_kilobytes' => (int) env('MEDIA_PHOTO_MAX_KB', 10 * 1024),
        'max_megapixels' => (int) env('MEDIA_PHOTO_MAX_MEGAPIXELS', 40),
        'max_per_project' => (int) env('MEDIA_PHOTOS_PER_PROJECT', 40),
        'web_width' => 1920,
        'thumb_width' => 480,
        'webp_quality' => 80,
    ],

    /*
     * Advisor portraits: one vertical WebP (4:5), cropped from the top so
     * the head stays, with the same weight and megapixel limits as the
     * photos.
     */
    'advisors' => [
        'photo_width' => 800,
        'photo_height' => 1000,
    ],

    /*
     * The site's logo and icon (site settings): PNG or WebP only, never SVG,
     * which would run code in the site's origin if opened directly. The logo
     * is kept as a WebP with transparency; the icon (or the logo, when there
     * is no icon) becomes square PNGs. The opaque sizes get a white
     * background: iOS paints a transparent home-screen icon black.
     */
    'logo' => [
        'max_kilobytes' => (int) env('MEDIA_LOGO_MAX_KB', 2 * 1024),
        'max_width' => 800,
    ],

    'icons' => [
        'sizes' => [512, 192, 180, 32],
        'opaque_sizes' => [180],
    ],

    /*
     * A project's brochure: a PDF checked by its content, kept on a private
     * disk (never under public/) and served by a route as a download
     * (attachment, nosniff), so a PDF never opens in the site's origin.
     */
    'brochure' => [
        'disk' => env('MEDIA_BROCHURE_DISK', 'local'),
        'max_kilobytes' => (int) env('MEDIA_BROCHURE_MAX_KB', 10 * 1024),
    ],

    /*
     * A project's masterplan: an image like the photos (same size and
     * megapixel limits), kept larger so its details read when enlarged.
     */
    'masterplan' => [
        'web_width' => 2560,
        'thumb_width' => 960,
    ],

    'video' => [
        'max_kilobytes' => (int) env('MEDIA_VIDEO_MAX_KB', 50 * 1024),

        // Minutes before a Livewire temporary upload expires: a 50 MB file
        // takes about 7 minutes at 1 Mbps.
        'max_upload_minutes' => (int) env('MEDIA_MAX_UPLOAD_MINUTES', 15),
    ],

    /*
     * OpenStreetMap's standard tiles: free, no key, attribution required.
     * Their usage policy accepts low-traffic sites; the public site loads
     * the map only after a click. Changing provider needs no code change,
     * but the privacy policy page names OpenStreetMap among the third-party
     * services (pages/site/privacy-policy): update that text too.
     */
    'map' => [
        'tile_url' => env('MEDIA_MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MEDIA_MAP_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'),
        'max_zoom' => 19,

        // Geographic centre of Colombia, for projects whose municipality has
        // no coordinates.
        'default_center' => [4.5709, -74.2973],
        'default_zoom' => 6,
        'municipality_zoom' => 13,
    ],

];
