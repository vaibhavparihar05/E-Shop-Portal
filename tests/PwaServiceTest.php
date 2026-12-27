<?php
declare(strict_types=1);

namespace Tests;

use App\Services\PwaService;
use PHPUnit\Framework\TestCase;

final class PwaServiceTest extends TestCase
{
    public function testPrecacheContainsOnlyStaticAndOffline(): void
    {
        $urls = PwaService::precacheUrls();
        self::assertContains('/offline.html', $urls);
        self::assertContains('/assets/css/app.css', $urls);
        foreach ($urls as $url) {
            self::assertTrue(
                $url === '/offline.html' || $url === '/manifest.webmanifest' || str_starts_with($url, '/assets/'),
                "Precached URL must be static: {$url}"
            );
        }
        self::assertSame('eshop-static-' . PwaService::CACHE_VERSION, PwaService::cacheName());
    }

    public function testOnlyStaticGetsAreCacheable(): void
    {
        self::assertTrue(PwaService::shouldCache('GET', '/assets/css/app.css?v=123'));
        self::assertTrue(PwaService::shouldCache('GET', '/offline.html'));
        self::assertFalse(PwaService::shouldCache('POST', '/assets/css/app.css'));
        self::assertFalse(PwaService::shouldCache('POST', '/cart/add'));
        self::assertFalse(PwaService::shouldCache('GET', '/'));
        self::assertFalse(PwaService::shouldCache('GET', '/catalog?q=phone'));
        self::assertFalse(PwaService::shouldCache('GET', '/product/3'));
    }

    public function testAccountAndCheckoutPathsAreNetworkOnly(): void
    {
        foreach (['/login', '/register', '/logout', '/admin', '/admin/orders', '/cart', '/checkout', '/orders', '/orders/5/invoice', '/wishlist', '/loyalty', '/search/suggestions?q=a', '/api/products', '/api/admin/stats'] as $path) {
            self::assertTrue(PwaService::isNetworkOnly($path), $path);
            self::assertFalse(PwaService::shouldCache('GET', $path), $path);
        }
        self::assertFalse(PwaService::isNetworkOnly('/catalog'));
        self::assertFalse(PwaService::isNetworkOnly('/assets/js/app.js'));
        // Prefix lookalikes are not account paths.
        self::assertFalse(PwaService::isNetworkOnly('/cartoon'));
    }

    public function testVersionedUrl(): void
    {
        self::assertSame('/assets/css/app.css?v=1712345678', PwaService::versionedUrl('/assets/css/app.css', '1712345678'));
        self::assertSame('/assets/js/app.js?x=1&v=2', PwaService::versionedUrl('/assets/js/app.js?x=1', '2'));
        self::assertSame('/assets/css/app.css', PwaService::versionedUrl('/assets/css/app.css', ''));
        // Unsafe characters are stripped, never reflected into the URL.
        self::assertSame('/a.css?v=abc', PwaService::versionedUrl('/a.css', 'a"b<c>'));
    }
}
