<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Config;
use App\Repositories\AnalyticsRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\QueryRepository;
use App\Repositories\UserRepository;
use App\Services\AnalyticsService;
use App\Services\ApiService;

/**
 * JSON REST API (read-only):
 *   GET /api/products            public catalog search/filter/pagination
 *   GET /api/products/{id}       public product detail
 *   GET /api/categories          public categories + counts
 *   GET /api/admin/stats         X-Api-Key header (ADMIN_API_KEY env)
 *   GET /api/openapi.json        OpenAPI 3.0 description
 *   GET /api/docs                human-readable docs page
 *
 * Every JSON response uses the {data, meta} / {error: {...}} envelope
 * and carries X-RateLimit-* headers. Rate limiting is a fixed window
 * per client IP + scope, stored in a temp file with an exclusive lock
 * (single-server demo scale; a multi-server deployment would use
 * Redis/a gateway). Client IPs are hashed before storage.
 */
final class ApiController
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private UserRepository $users,
        private QueryRepository $queries,
        private AnalyticsRepository $analytics,
    ) {}

    public function products(): void
    {
        if (!$this->rateLimit('public', ApiService::PUBLIC_RATE_LIMIT)) {
            return;
        }
        $parsed = ApiService::parseProductQuery($_GET);
        if ($parsed['errors'] !== []) {
            $this->json(422, ApiService::error('validation_failed', 'Invalid query parameters.', $parsed['errors']));
            return;
        }
        $filters = $parsed['values'];
        $result = ApiService::filterProducts(
            $this->products->candidates($filters['category_id']),
            $filters
        );
        $this->json(200, ApiService::success(
            array_map(ApiService::productResource(...), $result['items']),
            [
                'pagination' => ApiService::paginationMeta($filters['page'], $filters['per_page'], $result['total']),
                'filters' => $filters,
            ]
        ), cacheable: true);
    }

    public function product(int $id): void
    {
        if (!$this->rateLimit('public', ApiService::PUBLIC_RATE_LIMIT)) {
            return;
        }
        $product = $this->products->find($id);
        if ($product === null) {
            $this->json(404, ApiService::error('product_not_found', 'No product with id ' . $id . '.'));
            return;
        }
        $this->json(200, ApiService::success(ApiService::productResource($product)), cacheable: true);
    }

    public function categories(): void
    {
        if (!$this->rateLimit('public', ApiService::PUBLIC_RATE_LIMIT)) {
            return;
        }
        $categories = array_map(ApiService::categoryResource(...), $this->products->categoriesWithCounts());
        $this->json(200, ApiService::success($categories, ['total' => count($categories)]), cacheable: true);
    }

    public function adminStats(): void
    {
        if (!$this->rateLimit('admin', ApiService::ADMIN_RATE_LIMIT)) {
            return;
        }
        $configured = Config::get('ADMIN_API_KEY');
        if ($configured === '') {
            $this->json(503, ApiService::error(
                'api_key_not_configured',
                'Admin stats API is disabled: set the ADMIN_API_KEY environment variable to enable it.'
            ));
            return;
        }
        $provided = $_SERVER['HTTP_X_API_KEY'] ?? null;
        if (!ApiService::apiKeyValid(is_string($provided) ? $provided : null, $configured)) {
            header('WWW-Authenticate: ApiKey realm="eshop-admin"');
            $this->json(401, ApiService::error('unauthorized', 'A valid X-Api-Key header is required.'));
            return;
        }
        $rangeRaw = $_GET['range'] ?? '7';
        if (!is_string($rangeRaw) || !in_array($rangeRaw, ['7', '30'], true)) {
            $this->json(422, ApiService::error('validation_failed', 'Invalid query parameters.', [
                'range' => 'Must be 7 or 30.',
            ]));
            return;
        }
        $range = (int) $rangeRaw;
        $today = date('Y-m-d');
        $windowOrders = $this->analytics->ordersInWindow($range, $today);
        $allOrders = $this->analytics->allOrdersSummary();
        $stats = $this->orders->stats();
        $this->json(200, ApiService::success([
            'range_days' => $range,
            'orders_count' => $stats['orders_count'],
            'revenue' => round($stats['revenue'], 2),
            'currency' => 'INR',
            'products_count' => $this->products->count(),
            'users_count' => $this->users->count(),
            'queries_count' => $this->queries->count(),
            'window' => AnalyticsService::headline($windowOrders),
            'revenue_by_day' => AnalyticsService::revenueByDay($windowOrders, $range, $today),
            'orders_by_status' => AnalyticsService::ordersByStatus($allOrders),
            'coupon_discount' => AnalyticsService::couponDiscount($allOrders),
            'top_products' => AnalyticsService::topProducts($this->analytics->itemsWithStatus()),
            'low_stock' => AnalyticsService::lowStock(
                $this->analytics->lowStockProducts(AnalyticsService::LOW_STOCK_THRESHOLD)
            ),
            'reviews' => AnalyticsService::reviewSummary($this->analytics->reviewRatings()),
            'note' => 'Demo-store figures from recorded orders only; revenue is non-cancelled '
                . 'order totals by placement day, not payment settlement.',
        ], ['generated_at' => gmdate('Y-m-d\TH:i:s\Z')]));
    }

    public function openApi(): void
    {
        if (!$this->rateLimit('public', ApiService::PUBLIC_RATE_LIMIT)) {
            return;
        }
        $this->json(200, ApiService::openApiSpec(), cacheable: true);
    }

    /** Human-readable docs page (HTML). Machine version: /api/openapi.json */
    public function docs(): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        $rows = [
            ['GET', '/api/products', 'Public', 'Search/filter/paginate the catalog. Params: q, category_id, brand, min_price, max_price, in_stock, featured, sort (relevance, featured, newest, price_asc, price_desc, name_asc, rating_desc), page, per_page (max 50).'],
            ['GET', '/api/products/{id}', 'Public', 'One product with category and rating aggregate. 404 error envelope when missing.'],
            ['GET', '/api/categories', 'Public', 'Categories with product counts and a products link each.'],
            ['GET', '/api/admin/stats?range=7|30', 'X-Api-Key', 'Headline stats, revenue by day, orders by status, top products, low stock, reviews. Disabled (503) until ADMIN_API_KEY is set in the environment.'],
            ['GET', '/api/openapi.json', 'Public', 'OpenAPI 3.0 description of the endpoints above.'],
        ];
        $body = '';
        foreach ($rows as [$method, $path, $auth, $description]) {
            $body .= '<tr><td><code>' . e($method) . '</code></td><td><code>' . e($path) . '</code></td>'
                . '<td>' . e($auth) . '</td><td>' . e($description) . '</td></tr>';
        }
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>E-Shop Portal API docs</title>'
            . '<link rel="stylesheet" href="' . e(asset_url('/assets/css/app.css')) . '"></head><body>'
            . '<main class="container"><h1>E-Shop Portal API</h1>'
            . '<p>Read-only JSON API, version ' . e(ApiService::VERSION) . '. Responses use a '
            . '<code>{data, meta}</code> envelope; errors use <code>{error: {code, message, details?}}</code>. '
            . 'Every API response carries <code>X-RateLimit-Limit</code>, <code>X-RateLimit-Remaining</code> and '
            . '<code>X-RateLimit-Reset</code> headers (public: ' . ApiService::PUBLIC_RATE_LIMIT . '/min, admin: '
            . ApiService::ADMIN_RATE_LIMIT . '/min per client; exceeding returns 429 with <code>Retry-After</code>). '
            . 'Customer orders are not exposed over the API — they stay behind the session login. '
            . 'Machine-readable spec: <a href="/api/openapi.json">/api/openapi.json</a>.</p>'
            . '<table><thead><tr><th>Method</th><th>Path</th><th>Auth</th><th>Description</th></tr></thead>'
            . '<tbody>' . $body . '</tbody></table>'
            . '<h2>Examples</h2><pre>curl \'/api/products?q=iphnoe&amp;in_stock=1&amp;sort=price_asc\'\n'
            . 'curl /api/products/1\ncurl /api/categories\n'
            . 'curl -H \'X-Api-Key: &lt;your key&gt;\' \'/api/admin/stats?range=30\'</pre>'
            . '<p><a href="/">Back to the store</a></p></main></body></html>';
    }

    /** JSON 404/405 for unmatched /api/* paths (called by the front controller). */
    public function fallback(string $method, string $path): void
    {
        $known = ['#^/api/products$#', '#^/api/products/\d+$#', '#^/api/categories$#',
            '#^/api/admin/stats$#', '#^/api/openapi\.json$#', '#^/api/docs$#'];
        foreach ($known as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                header('Allow: GET');
                $this->json(405, ApiService::error('method_not_allowed', 'Only GET is supported on this endpoint.'));
                return;
            }
        }
        $this->json(404, ApiService::error('not_found', 'No API endpoint at ' . $method . ' ' . $path . '.'));
    }

    /**
     * Fixed-window rate limit per hashed client IP + scope. Sends the
     * X-RateLimit-* headers either way; on excess sends 429 and
     * returns false. Storage failures fail open (headers still sent)
     * rather than taking the catalog API down.
     */
    private function rateLimit(string $scope, int $limit): bool
    {
        $now = time();
        $key = hash('sha256', $scope . '|' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $file = sys_get_temp_dir() . '/eshop-api-rate-' . $key . '.json';
        $decision = null;
        $handle = @fopen($file, 'c+');
        if ($handle !== false) {
            if (flock($handle, LOCK_EX)) {
                $raw = stream_get_contents($handle);
                $bucket = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
                $decision = ApiService::rateLimit(is_array($bucket) ? $bucket : null, $now, $limit);
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, (string) json_encode($decision['bucket']));
                fflush($handle);
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }
        $decision ??= ApiService::rateLimit(null, $now, $limit);
        header('X-RateLimit-Limit: ' . $decision['limit']);
        header('X-RateLimit-Remaining: ' . $decision['remaining']);
        header('X-RateLimit-Reset: ' . $decision['reset']);
        if (!$decision['allowed']) {
            header('Retry-After: ' . $decision['retry_after']);
            $this->json(429, ApiService::error('rate_limited', 'Too many requests; retry after the window resets.'));
            return false;
        }
        return true;
    }

    private function json(int $status, array $payload, bool $cacheable = false): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: ' . ($cacheable && $status === 200 ? 'public, max-age=60' : 'no-store'));
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
