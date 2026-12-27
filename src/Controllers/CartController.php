<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\LoyaltyRepository;
use App\Repositories\ProductRepository;
use App\Security\Csrf;
use App\Services\CartService;
use App\Services\CouponService;
use App\Services\LoyaltyService;

final class CartController
{
    public function __construct(
        private ProductRepository $products,
        private ?LoyaltyRepository $loyalty = null,
    ) {}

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

    /**
     * Totals including the session coupon and loyalty redemption,
     * both re-validated against the live cart/balance every time.
     */
    public function totals(array $lines): array
    {
        $code = $_SESSION['coupon_code'] ?? null;
        $user = current_user();
        $balance = ($user !== null && $this->loyalty !== null)
            ? $this->loyalty->balanceForUser((int) $user['id'])
            : 0;
        return CartService::totals(
            $lines,
            is_string($code) ? $code : null,
            null,
            (int) ($_SESSION['loyalty_points'] ?? 0),
            $balance
        );
    }

    public function applyLoyalty(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        if (current_user() === null) {
            flash('error', 'Sign in to redeem loyalty points.');
            redirect('/login');
        }
        $lines = $this->lines();
        if ($lines === []) {
            flash('error', 'Your cart is empty.');
            redirect('/cart');
        }
        $requested = (int) ($_POST['loyalty_points'] ?? 0);
        if ($requested <= 0) {
            flash('error', 'Enter how many points to redeem.');
            redirect('/cart');
        }
        // Validate against the after-coupon subtotal and live balance;
        // totals() re-checks on every render and at checkout.
        $totals = $this->totals($lines);
        $afterCoupon = round($totals['subtotal'] - $totals['coupon_discount'], 2);
        $result = LoyaltyService::redemption(
            $requested,
            $afterCoupon,
            $totals['loyalty_balance']
        );
        if ($result['error'] !== null) {
            flash('error', $result['error']);
            redirect('/cart');
        }
        $_SESSION['loyalty_points'] = $result['points'];
        flash(
            'success',
            $result['points'] . ' loyalty points applied'
                . ($result['capped'] ? ' (capped at 20% of the order)' : '') . '.'
        );
        redirect('/cart');
    }

    public function removeLoyalty(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        unset($_SESSION['loyalty_points']);
        flash('success', 'Loyalty points removed.');
        redirect('/cart');
    }

    public function index(): void
    {
        $lines = $this->lines();
        view('cart', [
            'title' => 'Your cart — E-Shop Portal',
            'lines' => $lines,
            'totals' => $this->totals($lines),
            'couponCode' => (string) ($_SESSION['coupon_code'] ?? ''),
            'coupons' => CouponService::CATALOG,
            'loyaltyPoints' => (int) ($_SESSION['loyalty_points'] ?? 0),
        ]);
    }

    public function applyCoupon(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $lines = $this->lines();
        if ($lines === []) {
            flash('error', 'Your cart is empty.');
            redirect('/cart');
        }
        $subtotal = CartService::totals($lines)['subtotal'];
        $result = CouponService::validate((string) ($_POST['coupon_code'] ?? ''), $subtotal);
        if (!$result['ok']) {
            flash('error', (string) $result['error']);
            redirect('/cart');
        }
        $_SESSION['coupon_code'] = $result['code'];
        flash('success', 'Coupon ' . $result['code'] . ' applied.');
        redirect('/cart');
    }

    public function removeCoupon(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        unset($_SESSION['coupon_code']);
        flash('success', 'Coupon removed.');
        redirect('/cart');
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
