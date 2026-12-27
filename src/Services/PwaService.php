<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure PWA policy, mirrored by public/sw.js.
 *
 * The service worker only ever caches static assets and the offline
 * fallback page. HTML pages are network-first and never stored (they
 * carry session state: cart counts, flash messages, account data),
 * and anything non-GET or account/checkout related is never touched.
 * Keeping the rules here makes them unit-testable without a browser;
 * sw.js implements the same lists — update both together.
 */
final class PwaService
{
    /** Bump when precached assets change; old caches are deleted on activate. */
    public const CACHE_VERSION = 'v1';

    public static function cacheName(): string
    {
        return 'eshop-static-' . self::CACHE_VERSION;
    }

    /** @return list<string> URLs precached at install time. */
    public static function precacheUrls(): array
    {
        return [
            '/offline.html',
            '/manifest.webmanifest',
            '/assets/css/app.css',
            '/assets/js/app.js',
            '/assets/icons/icon.svg',
        ];
    }

    /**
     * Whether the service worker may store this request in Cache Storage.
     * Only same-origin GET requests for static assets qualify.
     */
    public static function shouldCache(string $method, string $path): bool
    {
        if (strtoupper($method) !== 'GET') {
            return false;
        }
        $path = '/' . ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        if (in_array($path, self::precacheUrls(), true)) {
            return true;
        }
        // Runtime caching is limited to the static asset tree. Pages,
        // JSON endpoints and anything session-backed stay uncached.
        return str_starts_with($path, '/assets/');
    }

    /** Paths that must always go to the network (never intercepted). */
    public static function isNetworkOnly(string $path): bool
    {
        $path = '/' . ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        foreach (['/login', '/register', '/logout', '/admin', '/cart', '/checkout', '/orders', '/wishlist', '/loyalty', '/search/suggestions', '/api'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }
        return false;
    }

    /** Append a cache-busting version query to a static asset URL. */
    public static function versionedUrl(string $path, string $version): string
    {
        $version = preg_replace('/[^A-Za-z0-9._-]/', '', $version) ?? '';
        if ($version === '') {
            return $path;
        }
        $separator = str_contains($path, '?') ? '&' : '?';
        return $path . $separator . 'v=' . $version;
    }
}
