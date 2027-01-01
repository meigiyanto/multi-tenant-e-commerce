<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Demo Seeder Image Downloads
    |--------------------------------------------------------------------------
    |
    | Demo seeders generate a local SVG per product by default so a fresh
    | install seeds fast and offline. Set SEED_DOWNLOAD_IMAGES=true to
    | download the curated Unsplash photo instead.
    |
    */
    'download_images' => env('SEED_DOWNLOAD_IMAGES', false),
];
