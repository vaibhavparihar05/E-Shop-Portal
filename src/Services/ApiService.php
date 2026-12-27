<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure, DB-free logic for the JSON REST API: query validation,
 * filtering/sorting/pagination over the capped candidate set,
 * serializers, response envelopes, API-key comparison, fixed-window
 * rate-limit arithmetic and the OpenAPI description.
 *
 * The catalog API is public and read-only. Only the admin-stats
 * endpoint needs the X-Api-Key header (compared with hash_equals
 * against the ADMIN_API_KEY environment variable; when that variable
 * is unset the endpoint is disabled, never open). There is no token
 * auth for orders — customer order data stays behind the session
 * login in the web UI, by design.
 *
 * Filtering runs in PHP over ProductRepository::candidates() (capped
 * at 1,000 rows), the same honest demo-scale approach as relevance
 * search. A large catalog would push these filters into SQL/an index.
 */
final class ApiService
{
    public const VERSION = '1.0.0';
    public const DEFAULT_PER_PAGE = 12;
    public const MAX_PER_PAGE = 50;
    public const PUBLIC_RATE_LIMIT = 60;   // requests per window
    public const ADMIN_RATE_LIMIT = 30;
    public const RATE_WINDOW_SECONDS = 60;
    public const SORTS = ['relevance', 'featured', 'newest', 'price_asc', 'price_desc', 'name_asc', 'rating_desc'];

    /**
     * Validate/normalize GET /api/products query parameters.
     *
     * @param array<string, mixed> $query raw $_GET
     * @return array{values: array<string, mixed>, errors: array<string, string>}
     */
    public static function parseProductQuery(array $query): array
    {
        $errors = [];
        $values = [
            'q' => '',
            'category_id' => null,
            'brand' => null,
            'min_price' => null,
            'max_price' => null,
            'in_stock' => null,
            'featured' => null,
            'sort' => null,
            'page' => 1,
            'per_page' => self::DEFAULT_PER_PAGE,
        ];
        $allowed = array_keys($values);
        foreach (array_keys($query) as $key) {
            if (!in_array($key, $allowed, true)) {
                $errors[(string) $key] = 'Unknown query parameter.';
            }
        }

        if (isset($query['q'])) {
            if (!is_string($query['q'])) {
                $errors['q'] = 'Must be a string.';
            } else {
                $values['q'] = mb_substr(trim($query['q']), 0, SearchService::MAX_QUERY_LENGTH);
            }
        }
        if (isset($query['category_id']) && $query['category_id'] !== '') {
            $categoryId = self::positiveInt($query['category_id']);
            if ($categoryId === null) {
                $errors['category_id'] = 'Must be a positive integer.';
            } else {
                $values['category_id'] = $categoryId;
            }
        }
        if (isset($query['brand'])) {
            if (!is_string($query['brand']) || mb_strlen(trim($query['brand'])) > 80) {
                $errors['brand'] = 'Must be a string of at most 80 characters.';
            } elseif (trim($query['brand']) !== '') {
                $values['brand'] = trim($query['brand']);
            }
        }
        foreach (['min_price', 'max_price'] as $field) {
            if (isset($query[$field]) && $query[$field] !== '') {
                if (!is_string($query[$field]) || !is_numeric($query[$field]) || (float) $query[$field] < 0) {
                    $errors[$field] = 'Must be a number greater than or equal to 0.';
                } else {
                    $values[$field] = round((float) $query[$field], 2);
                }
            }
        }
        if ($values['min_price'] !== null && $values['max_price'] !== null
            && $values['min_price'] > $values['max_price']) {
            $errors['max_price'] = 'Must be greater than or equal to min_price.';
        }
        foreach (['in_stock', 'featured'] as $field) {
            if (isset($query[$field]) && $query[$field] !== '') {
                $bool = self::parseBool($query[$field]);
                if ($bool === null) {
                    $errors[$field] = 'Must be one of 1, 0, true, false.';
                } else {
                    $values[$field] = $bool;
                }
            }
        }
        if (isset($query['sort']) && $query['sort'] !== '') {
            if (!is_string($query['sort']) || !in_array($query['sort'], self::SORTS, true)) {
                $errors['sort'] = 'Must be one of: ' . implode(', ', self::SORTS) . '.';
            } else {
                $values['sort'] = $query['sort'];
            }
        }
        if (isset($query['page']) && $query['page'] !== '') {
            $page = self::positiveInt($query['page']);
            if ($page === null) {
                $errors['page'] = 'Must be a positive integer.';
            } else {
                $values['page'] = $page;
            }
        }
        if (isset($query['per_page']) && $query['per_page'] !== '') {
            $perPage = self::positiveInt($query['per_page']);
            if ($perPage === null || $perPage > self::MAX_PER_PAGE) {
                $errors['per_page'] = 'Must be an integer between 1 and ' . self::MAX_PER_PAGE . '.';
            } else {
                $values['per_page'] = $perPage;
            }
        }
        // Relevance only means something with a search term; without
        // one it quietly becomes the featured order.
        if ($values['sort'] === null) {
            $values['sort'] = $values['q'] !== '' ? 'relevance' : 'featured';
        } elseif ($values['sort'] === 'relevance' && $values['q'] === '') {
            $values['sort'] = 'featured';
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Filter + sort + paginate candidate product rows.
     *
     * @param array<int, array<string, mixed>> $products candidate rows
     * @param array<string, mixed> $filters values from parseProductQuery()
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function filterProducts(array $products, array $filters): array
    {
        $rows = array_values($products);
        if (($filters['q'] ?? '') !== '') {
            $rows = SearchService::rank($rows, (string) $filters['q']);
        }
        $rows = array_values(array_filter($rows, static function (array $row) use ($filters): bool {
            if (($filters['brand'] ?? null) !== null
                && mb_strtolower(trim((string) ($row['brand'] ?? ''))) !== mb_strtolower((string) $filters['brand'])) {
                return false;
            }
            $price = (float) ($row['price'] ?? 0);
            if (($filters['min_price'] ?? null) !== null && $price < (float) $filters['min_price']) {
                return false;
            }
            if (($filters['max_price'] ?? null) !== null && $price > (float) $filters['max_price']) {
                return false;
            }
            if (($filters['in_stock'] ?? null) !== null
                && ((int) ($row['stock'] ?? 0) > 0) !== (bool) $filters['in_stock']) {
                return false;
            }
            if (($filters['featured'] ?? null) !== null
                && ((int) ($row['is_featured'] ?? 0) === 1) !== (bool) $filters['featured']) {
                return false;
            }
            return true;
        }));

        $sort = (string) ($filters['sort'] ?? 'featured');
        if ($sort !== 'relevance') {
            usort($rows, static function (array $a, array $b) use ($sort): int {
                $cmp = match ($sort) {
                    'price_asc' => (float) $a['price'] <=> (float) $b['price'],
                    'price_desc' => (float) $b['price'] <=> (float) $a['price'],
                    'name_asc' => strcasecmp((string) $a['name'], (string) $b['name']),
                    'rating_desc' => [(float) ($b['review_average'] ?? 0), (int) ($b['review_count'] ?? 0)]
                        <=> [(float) ($a['review_average'] ?? 0), (int) ($a['review_count'] ?? 0)],
                    'newest' => (int) $b['id'] <=> (int) $a['id'],
                    default => [(int) ($b['is_featured'] ?? 0), (int) $b['id']]
                        <=> [(int) ($a['is_featured'] ?? 0), (int) $a['id']],
                };
                return $cmp !== 0 ? $cmp : ((int) $b['id'] <=> (int) $a['id']);
            });
        }

        $total = count($rows);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(self::MAX_PER_PAGE, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE)));
        return [
            'items' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'total' => $total,
        ];
    }

    /** @param array<string, mixed> $row product row (with category_name/review aggregates) */
    public static function productResource(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $stock = max(0, (int) ($row['stock'] ?? 0));
        return [
            'id' => $id,
            'name' => (string) ($row['name'] ?? ''),
            'brand' => (string) ($row['brand'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'price' => round((float) ($row['price'] ?? 0), 2),
            'currency' => 'INR',
            'stock' => $stock,
            'in_stock' => $stock > 0,
            'featured' => (int) ($row['is_featured'] ?? 0) === 1,
            'category' => [
                'id' => (int) ($row['category_id'] ?? 0),
                'name' => (string) ($row['category_name'] ?? ''),
            ],
            'rating' => [
                'average' => round((float) ($row['review_average'] ?? 0), 2),
                'count' => (int) ($row['review_count'] ?? 0),
            ],
            'links' => ['self' => '/api/products/' . $id],
        ];
    }

    /** @param array<string, mixed> $row category row, optionally with product_count */
    public static function categoryResource(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'product_count' => (int) ($row['product_count'] ?? 0),
            'links' => ['products' => '/api/products?category_id=' . (int) ($row['id'] ?? 0)],
        ];
    }

    /** Success envelope: {data, meta}. */
    public static function success(mixed $data, array $meta = []): array
    {
        return ['data' => $data, 'meta' => $meta];
    }

    /** Pagination meta block for list responses. */
    public static function paginationMeta(int $page, int $perPage, int $total): array
    {
        $pages = $total === 0 ? 0 : (int) ceil($total / $perPage);
        return [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $pages,
            'has_next' => $page < $pages,
            'has_previous' => $page > 1 && $total > 0,
        ];
    }

    /** Error envelope: {error: {code, message, details?}}. */
    public static function error(string $code, string $message, array $details = []): array
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        return ['error' => $error];
    }

    /**
     * Constant-time API-key check. An unset/empty configured key
     * never matches (endpoint disabled), and a missing provided key
     * never matches.
     */
    public static function apiKeyValid(?string $provided, string $configured): bool
    {
        if ($configured === '' || $provided === null || $provided === '') {
            return false;
        }
        return hash_equals($configured, $provided);
    }

    /**
     * Fixed-window rate-limit decision. $bucket is the stored state
     * for one client+scope: ['window_start' => int, 'count' => int]
     * or null. Returns the decision plus the bucket to store. The
     * current request is counted only when allowed.
     *
     * @return array{allowed: bool, limit: int, remaining: int,
     *               reset: int, retry_after: int,
     *               bucket: array{window_start: int, count: int}}
     */
    public static function rateLimit(?array $bucket, int $now, int $limit, int $windowSeconds = self::RATE_WINDOW_SECONDS): array
    {
        $limit = max(1, $limit);
        $windowSeconds = max(1, $windowSeconds);
        $start = (int) ($bucket['window_start'] ?? 0);
        $count = (int) ($bucket['count'] ?? 0);
        if ($bucket === null || $now >= $start + $windowSeconds || $start > $now) {
            $start = $now;
            $count = 0;
        }
        $reset = $start + $windowSeconds;
        if ($count >= $limit) {
            return [
                'allowed' => false,
                'limit' => $limit,
                'remaining' => 0,
                'reset' => $reset,
                'retry_after' => max(1, $reset - $now),
                'bucket' => ['window_start' => $start, 'count' => $count],
            ];
        }
        $count++;
        return [
            'allowed' => true,
            'limit' => $limit,
            'remaining' => $limit - $count,
            'reset' => $reset,
            'retry_after' => 0,
            'bucket' => ['window_start' => $start, 'count' => $count],
        ];
    }

    /** OpenAPI 3.0 description of the implemented endpoints (served at /api/openapi.json). */
    public static function openApiSpec(): array
    {
        $errorResponse = [
            'description' => 'Error envelope',
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
        ];
        $rateHeaders = [
            'X-RateLimit-Limit' => ['schema' => ['type' => 'integer']],
            'X-RateLimit-Remaining' => ['schema' => ['type' => 'integer']],
            'X-RateLimit-Reset' => ['schema' => ['type' => 'integer'], 'description' => 'Unix time the window resets'],
        ];
        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'E-Shop Portal API',
                'version' => self::VERSION,
                'description' => 'Public read-only catalog API plus an API-key-protected admin stats endpoint. '
                    . 'Demo store: seed data, no real payments. Customer orders are not exposed over the API.',
            ],
            'paths' => [
                '/api/products' => ['get' => [
                    'summary' => 'List/search products',
                    'parameters' => [
                        ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => SearchService::MAX_QUERY_LENGTH],
                            'description' => 'Relevance search with typo tolerance'],
                        ['name' => 'category_id', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                        ['name' => 'brand', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Exact brand, case-insensitive'],
                        ['name' => 'min_price', 'in' => 'query', 'schema' => ['type' => 'number', 'minimum' => 0]],
                        ['name' => 'max_price', 'in' => 'query', 'schema' => ['type' => 'number', 'minimum' => 0]],
                        ['name' => 'in_stock', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                        ['name' => 'featured', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                        ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => self::SORTS]],
                        ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
                        ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE, 'default' => self::DEFAULT_PER_PAGE]],
                    ],
                    'responses' => [
                        '200' => ['description' => 'Paginated products', 'headers' => $rateHeaders,
                            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ProductList']]]],
                        '422' => $errorResponse,
                        '429' => $errorResponse,
                    ],
                ]],
                '/api/products/{id}' => ['get' => [
                    'summary' => 'Get one product',
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true,
                        'schema' => ['type' => 'integer', 'minimum' => 1]]],
                    'responses' => [
                        '200' => ['description' => 'Product', 'headers' => $rateHeaders,
                            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ProductEnvelope']]]],
                        '404' => $errorResponse,
                        '429' => $errorResponse,
                    ],
                ]],
                '/api/categories' => ['get' => [
                    'summary' => 'List categories with product counts',
                    'responses' => [
                        '200' => ['description' => 'Categories', 'headers' => $rateHeaders,
                            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CategoryList']]]],
                        '429' => $errorResponse,
                    ],
                ]],
                '/api/admin/stats' => ['get' => [
                    'summary' => 'Admin headline stats (X-Api-Key required)',
                    'security' => [['ApiKeyAuth' => []]],
                    'parameters' => [['name' => 'range', 'in' => 'query',
                        'schema' => ['type' => 'integer', 'enum' => [7, 30], 'default' => 7],
                        'description' => 'Revenue window in days']],
                    'responses' => [
                        '200' => ['description' => 'Headline stats', 'headers' => $rateHeaders,
                            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/AdminStats']]]],
                        '401' => $errorResponse,
                        '422' => $errorResponse,
                        '429' => $errorResponse,
                        '503' => $errorResponse,
                    ],
                ]],
            ],
            'components' => [
                'securitySchemes' => [
                    'ApiKeyAuth' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Api-Key'],
                ],
                'schemas' => [
                    'Error' => ['type' => 'object', 'properties' => [
                        'error' => ['type' => 'object', 'properties' => [
                            'code' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                            'details' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                        ], 'required' => ['code', 'message']],
                    ], 'required' => ['error']],
                    'Product' => ['type' => 'object', 'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'brand' => ['type' => 'string'],
                        'description' => ['type' => 'string'],
                        'price' => ['type' => 'number'],
                        'currency' => ['type' => 'string', 'example' => 'INR'],
                        'stock' => ['type' => 'integer'],
                        'in_stock' => ['type' => 'boolean'],
                        'featured' => ['type' => 'boolean'],
                        'category' => ['type' => 'object', 'properties' => [
                            'id' => ['type' => 'integer'], 'name' => ['type' => 'string'],
                        ]],
                        'rating' => ['type' => 'object', 'properties' => [
                            'average' => ['type' => 'number'], 'count' => ['type' => 'integer'],
                        ]],
                    ]],
                    'ProductList' => ['type' => 'object', 'properties' => [
                        'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Product']],
                        'meta' => ['type' => 'object', 'properties' => [
                            'pagination' => ['type' => 'object'],
                            'filters' => ['type' => 'object'],
                        ]],
                    ]],
                    'ProductEnvelope' => ['type' => 'object', 'properties' => [
                        'data' => ['$ref' => '#/components/schemas/Product'],
                        'meta' => ['type' => 'object'],
                    ]],
                    'CategoryList' => ['type' => 'object', 'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'slug' => ['type' => 'string'],
                            'product_count' => ['type' => 'integer'],
                        ]]],
                        'meta' => ['type' => 'object'],
                    ]],
                    'AdminStats' => ['type' => 'object', 'properties' => [
                        'data' => ['type' => 'object'],
                        'meta' => ['type' => 'object'],
                    ]],
                ],
            ],
        ];
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || !ctype_digit($text)) {
            return null;
        }
        $int = (int) $text;
        return $int > 0 ? $int : null;
    }

    private static function parseBool(mixed $value): ?bool
    {
        if (!is_string($value)) {
            return null;
        }
        return match (mb_strtolower(trim($value))) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };
    }
}
