<?php
declare(strict_types=1);

use App\Config\Config;
use App\Controllers\AdminController;
use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\LoyaltyController;
use App\Controllers\OrderController;
use App\Controllers\ReviewController;
use App\Controllers\ShopController;
use App\Controllers\WishlistController;
use App\Database\Database;
use App\Repositories\AnalyticsRepository;
use App\Repositories\LoyaltyRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\QueryRepository;
use App\Repositories\ReviewRepository;
use App\Repositories\UserRepository;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
Config::loadEnv($root . '/.env');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);
session_start();

$pdo = Database::pdo();
$products = new ProductRepository($pdo);
$users = new UserRepository($pdo);
$orders = new OrderRepository($pdo);
$queries = new QueryRepository($pdo);
$reviews = new ReviewRepository($pdo);
$shop = new ShopController($products, $queries, $reviews);
$review = new ReviewController($products, $reviews);
$auth = new AuthController($users);
$loyalty = new LoyaltyRepository($pdo);
$cart = new CartController($products, $loyalty);
$loyaltyPage = new LoyaltyController($loyalty);
$wishlist = new WishlistController($products);
$order = new OrderController($orders, $cart);
$analytics = new AnalyticsRepository($pdo);
$admin = new AdminController($products, $orders, $users, $queries, $analytics);
$api = new ApiController($products, $orders, $users, $queries, $analytics);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
if ($path !== '/') {
    $path = rtrim($path, '/');
}

/** @var array<int, array{0:string,1:string,2:callable}> $routes */
$routes = [
    ['GET', '/', fn() => $shop->home()],
    ['GET', '/catalog', fn() => $shop->catalog()],
    ['GET', '/search/suggestions', fn() => $shop->searchSuggestions()],
    ['POST', '/search/recent/clear', fn() => $shop->clearRecentSearches()],
    ['GET', '/product/{id}', fn(int $id) => $shop->product($id)],
    ['POST', '/product/{id}/reviews', fn(int $id) => $review->create($id)],
    ['POST', '/reviews/{id}/delete', fn(int $id) => $review->delete($id)],
    ['GET', '/contact', fn() => $shop->contactForm()],
    ['POST', '/contact', fn() => $shop->contactSubmit()],
    ['GET', '/register', fn() => $auth->registerForm()],
    ['POST', '/register', fn() => $auth->register()],
    ['GET', '/login', fn() => $auth->loginForm()],
    ['POST', '/login', fn() => $auth->login()],
    ['POST', '/logout', fn() => $auth->logout()],
    ['GET', '/cart', fn() => $cart->index()],
    ['POST', '/cart/add', fn() => $cart->add()],
    ['POST', '/cart/update', fn() => $cart->update()],
    ['POST', '/cart/remove', fn() => $cart->remove()],
    ['POST', '/cart/coupon', fn() => $cart->applyCoupon()],
    ['POST', '/cart/coupon/remove', fn() => $cart->removeCoupon()],
    ['POST', '/cart/loyalty', fn() => $cart->applyLoyalty()],
    ['POST', '/cart/loyalty/remove', fn() => $cart->removeLoyalty()],
    ['GET', '/loyalty', fn() => $loyaltyPage->index()],
    ['GET', '/wishlist', fn() => $wishlist->index()],
    ['POST', '/wishlist/toggle', fn() => $wishlist->toggle()],
    ['POST', '/wishlist/remove', fn() => $wishlist->remove()],
    ['POST', '/wishlist/move-to-cart', fn() => $wishlist->moveToCart()],
    ['GET', '/checkout', fn() => $order->checkoutForm()],
    ['POST', '/checkout', fn() => $order->checkout()],
    ['GET', '/orders', fn() => $order->myOrders()],
    ['GET', '/orders/{id}/invoice', fn(int $id) => $order->invoice($id)],
    ['GET', '/admin', fn() => $admin->dashboard()],
    ['GET', '/admin/products', fn() => $admin->products()],
    ['GET', '/admin/products/new', fn() => $admin->productForm()],
    ['POST', '/admin/products/new', fn() => $admin->productSave()],
    ['GET', '/admin/products/{id}/edit', fn(int $id) => $admin->productForm($id)],
    ['POST', '/admin/products/{id}/edit', fn(int $id) => $admin->productSave($id)],
    ['POST', '/admin/products/{id}/delete', fn(int $id) => $admin->productDelete($id)],
    ['GET', '/admin/orders', fn() => $admin->orders()],
    ['POST', '/admin/orders/{id}/status', fn(int $id) => $admin->orderStatus($id)],
    ['GET', '/admin/users', fn() => $admin->users()],
    ['GET', '/admin/queries', fn() => $admin->queries()],
    ['GET', '/api/products', fn() => $api->products()],
    ['GET', '/api/products/{id}', fn(int $id) => $api->product($id)],
    ['GET', '/api/categories', fn() => $api->categories()],
    ['GET', '/api/admin/stats', fn() => $api->adminStats()],
    ['GET', '/api/openapi.json', fn() => $api->openApi()],
    ['GET', '/api/docs', fn() => $api->docs()],
];

foreach ($routes as [$routeMethod, $pattern, $handler]) {
    if ($routeMethod !== $method) {
        continue;
    }
    $regex = '#^' . preg_replace('#\{id\}#', '(\d+)', $pattern) . '$#';
    if (preg_match($regex, $path, $matches) === 1) {
        $handler(...array_map('intval', array_slice($matches, 1)));
        exit;
    }
}

if (str_starts_with($path, '/api/')) {
    $api->fallback($method, $path);
    exit;
}

http_response_code(404);
view('errors/404', ['title' => 'Not found — E-Shop Portal']);
