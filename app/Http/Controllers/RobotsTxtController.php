<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;

/**
 * Serves /robots.txt from Laravel so the Sitemap line is an absolute URL built from APP_URL.
 * (A static public/robots.txt would shadow this route and can't know the domain.)
 */
class RobotsTxtController extends Controller
{
    public function __invoke(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin/',
            'Disallow: /dashboard/',
            'Disallow: /checkout/',
            'Disallow: /_debugbar/',
            '',
            'User-agent: GPTBot',
            'Allow: /',
            '',
            'User-agent: ClaudeBot',
            'Allow: /',
            '',
            'User-agent: Google-Extended',
            'Allow: /',
        ];

        if ($this->hasSitemap()) {
            $lines[] = '';
            $lines[] = 'Sitemap: ' . url('/sitemap.xml');
        }

        return response(implode("\n", $lines) . "\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * Only advertise a sitemap when some module actually serves one.
     */
    private function hasSitemap(): bool
    {
        return collect(Route::getRoutes()->getRoutes())
            ->contains(fn (RouteDefinition $route) => $route->uri() === 'sitemap.xml');
    }
}
