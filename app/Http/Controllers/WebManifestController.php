<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Lets a phone install the app on its home screen. It is a route and not a file
 * in `public`, so that the name under the icon comes from `config/app.php`.
 */
class WebManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            // Without it, browsers identify the installed app by `start_url`.
            'id' => '/',
            'name' => config('app.name'),
            'short_name' => config('app.name'),
            'description' => __('app.description'),
            'lang' => str_replace('_', '-', app()->getLocale()),
            // Hoje. It sends a person who is signed out to the sign-in page.
            'start_url' => route('dashboard', absolute: false),
            'scope' => '/',
            'display' => 'standalone',
            // The page overrides both once it opens, also for dark mode.
            'theme_color' => '#ffffff',
            'background_color' => '#ffffff',
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json'], options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
