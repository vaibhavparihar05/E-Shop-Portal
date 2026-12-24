<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ProductRepository;
use App\Security\Csrf;
use App\Services\CartService;

final class CartController
{
    public function __construct(private ProductRepository $products) {}

    /** @return array<int, array{product: array, quantity: int, price: float}> keyed by product id */
    public function lines(): array
    {
        $cart = $_SESSION['cart'] ?? [];
        if ($cart === []) {
            return [];
        }
        $lines = [];
        foreach ($this->products->findMany(array_map('intval', array_keys($cart))) as $product) {
            $quantity = CartService::clampQuantity((int) $cart[$product['id']], (int) $product['stock']);
            if ($quantity > 0) {
                $lines[(int) $product['id']] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'price' => (float) $product['price'],
                ];
            }
        }
        return $lines;
    }

    public function index(): void
    {
        $lines = $this->lines();
        view('cart', [
            'title' => 'Your cart — E-Shop Portal',
            'lines' => $lines,
            'totals' => CartService::totals($lines),
        ]);
    }

    public function add(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $id = (int) ($_POST['product_id'] ?? 0);
        $product = $this->products->find($id);
        if ($product === null || (int) $product['stock'] <= 0) {
            flash('error', 'That product is unavailable.');
            redirect('/catalog');
        }
        $current = (int) ($_SESSION['cart'][$id] ?? 0);
        $_SESSION['cart'][$id] = CartService::clampQuantity(
            $current + max(1, (int) ($_POST['quantity'] ?? 1)),
            (int) $product['stock']
        );
        flash('success', $product['name'] . ' added to cart.');
        redirect('/cart');
    }

    public function update(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        foreach ((array) ($_POST['quantities'] ?? []) as $id => $quantity) {
            $id = (int) $id;
            $quantity = (int) $quantity;
            if ($quantity <= 0) {
                unset($_SESSION['cart'][$id]);
                continue;
            }
            $product = $this->products->find($id);
            if ($product !== null) {
                $_SESSION['cart'][$id] = CartService::clampQuantity($quantity, (int) $product['stock']);
            }
        }
        flash('success', 'Cart updated.');
        redirect('/cart');
    }

    public function remove(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        unset($_SESSION['cart'][(int) ($_POST['product_id'] ?? 0)]);
        flash('success', 'Item removed from cart.');
        redirect('/cart');
    }
}
