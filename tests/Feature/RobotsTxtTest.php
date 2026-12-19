<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

test('robots.txt is served by laravel with the admin area disallowed', function () {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Disallow: /admin/', false);
});

test('robots.txt links an absolute sitemap url when a sitemap route exists', function () {
    Route::get('/sitemap.xml', fn () => '');

    $this->get('/robots.txt')->assertSee('Sitemap: ' . url('/sitemap.xml'), false);
});
