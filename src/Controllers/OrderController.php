<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OrderRepository;
use App\Security\Csrf;
use App\Services\CartService;
use App\Services\Validator;

final class OrderController
{
    public function __construct(
        private OrderRepository $orders,
        private CartController $cart,
    ) {}

    public function checkoutForm(): void
    {
        $this->requireLogin();
        $lines = $this->cart->lines();
        if ($lines === []) {
            flash('error', 'Your cart is empty.');
            redirect('/catalog');
        }
        view('checkout', [
            'title' => 'Checkout — E-Shop Portal',
            'lines' => $lines,
            'totals' => CartService::totals($lines),
            'errors' => [],
        ]);
    }

    public function checkout(): void
    {
        $this->requireLogin();
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $lines = $this->cart->lines();
        if ($lines === []) {
            flash('error', 'Your cart is empty.');
            redirect('/catalog');
        }
        $errors = Validator::checkout($_POST);
        if ($errors !== []) {
            view('checkout', [
                'title' => 'Checkout — E-Shop Portal',
                'lines' => $lines,
                'totals' => CartService::totals($lines),
                'errors' => $errors,
            ]);
            return;
        }
        $items = [];
        foreach ($lines as $id => $line) {
            $items[] = [
                'product_id' => $id,
                'name' => $line['product']['name'],
                'price' => $line['price'],
                'quantity' => $line['quantity'],
            ];
        }
        // Payment method is recorded as the customer's choice only.
        // No payment gateway is integrated (see README roadmap).
        $orderId = $this->orders->create(
            (int) current_user()['id'],
            $items,
            CartService::totals($lines),
            trim((string) $_POST['address']),
            trim((string) $_POST['pincode']),
            (string) $_POST['payment_method']
        );
        $_SESSION['cart'] = [];
        view('confirmation', ['title' => 'Order placed — E-Shop Portal', 'orderId' => $orderId]);
    }

    public function myOrders(): void
    {
        $this->requireLogin();
        $orders = $this->orders->forUser((int) current_user()['id']);
        foreach ($orders as &$order) {
            $order['items'] = $this->orders->itemsFor((int) $order['id']);
        }
        unset($order);
        view('orders', ['title' => 'My orders — E-Shop Portal', 'orders' => $orders]);
    }

    private function requireLogin(): void
    {
        if (current_user() === null) {
            flash('error', 'Please sign in to continue.');
            redirect('/login');
        }
    }
}
