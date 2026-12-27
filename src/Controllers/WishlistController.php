<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ProductRepository;
use App\Security\Csrf;
use App\Services\CartService;
use App\Services\WishlistService;

/**
 * Session-based wishlist: ordered product ids in $_SESSION['wishlist'].
 * Works for guests; no DB table/migration. Every mutation is POST + CSRF,
 * matching CartController.
 */
final class WishlistController
{
    public function __construct(private ProductRepository $products) {}

    /** @return int[] */
    private function ids(): array
    {
        return WishlistService::normalize((array) ($_SESSION['wishlist'] ?? []));
    }

    /** @param int[] $ids */
    private function store(array $ids): void
    {
        $_SESSION['wishlist'] = WishlistService::normalize($ids);
    }

    /**
     * Only allow returning to known local pages after a toggle, so the
     * return_to field can never become an open redirect.
     */
    private function returnPath(): string
    {
        $path = (string) ($_POST['return_to'] ?? '/wishlist');
        return preg_match('#^/(catalog|wishlist|product/\d+)?$#', $path) === 1 ? $path : '/wishlist';
    }

    public function index(): void
    {
        $ids = $this->ids();
        $byId = [];
        foreach ($this->products->findMany($ids) as $product) {
            $byId[(int) $product['id']] = $product;
        }
        // Preserve saved order; silently drop products deleted since saving.
        $items = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $items[] = $byId[$id];
            }
        }
        if (count($items) !== count($ids)) {
            $this->store(array_map(static fn(array $p): int => (int) $p['id'], $items));
        }
        view('wishlist', [
            'title' => 'Your wishlist — E-Shop Portal',
            'items' => $items,
        ]);
    }

    public function toggle(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $id = (int) ($_POST['product_id'] ?? 0);
        $product = $this->products->find($id);
        if ($product === null) {
            flash('error', 'That product is unavailable.');
            redirect($this->returnPath());
        }
        $result = WishlistService::toggle($this->ids(), $id);
        $this->store($result['ids']);
        flash('success', $result['saved']
            ? $product['name'] . ' saved to your wishlist.'
            : $product['name'] . ' removed from your wishlist.');
        redirect($this->returnPath());
    }

    public function remove(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $this->store(WishlistService::remove($this->ids(), (int) ($_POST['product_id'] ?? 0)));
        flash('success', 'Item removed from your wishlist.');
        redirect('/wishlist');
    }

    /** Move one saved item into the cart (quantity 1, stock-clamped). */
    public function moveToCart(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $id = (int) ($_POST['product_id'] ?? 0);
        $product = $this->products->find($id);
        if ($product === null || (int) $product['stock'] <= 0) {
            flash('error', 'That product is unavailable, so it stays in your wishlist.');
            redirect('/wishlist');
        }
        $current = (int) ($_SESSION['cart'][$id] ?? 0);
        $_SESSION['cart'][$id] = CartService::clampQuantity($current + 1, (int) $product['stock']);
        $this->store(WishlistService::remove($this->ids(), $id));
        flash('success', $product['name'] . ' moved to your cart.');
        redirect('/cart');
    }
}
