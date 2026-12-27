<?php
declare(strict_types=1);

use App\Security\Csrf;
use App\Services\PwaService;
use App\Services\ReviewService;
use App\Services\WishlistService;

/** Escape output for HTML context. Use for every dynamic value in views. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Format an amount in Indian Rupees, e.g. ₹1,29,900.00 */
function format_inr(float|int|string $amount): string
{
    $amount = (float) $amount;
    $formatted = number_format($amount, 2, '.', ',');
    return '₹' . $formatted;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? null) === 'admin';
}

function cart_count(): int
{
    return array_sum(array_map('intval', $_SESSION['cart'] ?? []));
}

function wishlist_count(): int
{
    return WishlistService::count((array) ($_SESSION['wishlist'] ?? []));
}

function in_wishlist(int $productId): bool
{
    return WishlistService::contains((array) ($_SESSION['wishlist'] ?? []), $productId);
}

/** Star rating line for a product row carrying review_count/review_average. */
function rating_html(array $product): string
{
    $count = (int) ($product['review_count'] ?? 0);
    $average = (float) ($product['review_average'] ?? 0);
    if ($count <= 0) {
        return '<span class="rating muted">No reviews yet</span>';
    }
    return '<span class="rating" role="img" aria-label="Rated '
        . e(number_format($average, 1)) . ' out of 5 from ' . e($count) . ' review(s)">'
        . '<span aria-hidden="true">' . e(ReviewService::stars($average)) . '</span> '
        . e(ReviewService::label($average, $count)) . '</span>';
}

/** Render a view inside the shared layout. */
function view(string $template, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $viewFile = __DIR__ . '/Views/' . $template . '.php';
    ob_start();
    require $viewFile;
    $content = (string) ob_get_clean();
    require __DIR__ . '/Views/layout.php';
}

/** Versioned static-asset URL (file mtime), so browsers/CDNs can cache
 *  assets aggressively and still pick up changes immediately. */
function asset_url(string $path): string
{
    $file = dirname(__DIR__) . '/public' . $path;
    $version = is_file($file) ? (string) filemtime($file) : '';
    return PwaService::versionedUrl($path, $version);
}
