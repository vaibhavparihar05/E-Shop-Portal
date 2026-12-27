<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ApiService;
use PHPUnit\Framework\TestCase;

final class ApiServiceTest extends TestCase
{
    /** @return array<int, array<string, mixed>> */
    private function products(): array
    {
        return [
            ['id' => 1, 'category_id' => 2, 'category_name' => 'Phones', 'name' => 'iPhone 15',
                'brand' => 'Apple', 'description' => 'A phone', 'price' => '79900.00', 'stock' => 5,
                'is_featured' => 1, 'review_count' => 2, 'review_average' => '4.50'],
            ['id' => 2, 'category_id' => 2, 'category_name' => 'Phones', 'name' => 'Galaxy S24',
                'brand' => 'Samsung', 'description' => 'A phone', 'price' => '74999.00', 'stock' => 0,
                'is_featured' => 0, 'review_count' => 0, 'review_average' => '0'],
            ['id' => 3, 'category_id' => 4, 'category_name' => 'Audio', 'name' => 'Echo Buds',
                'brand' => 'Amazon', 'description' => 'Earbuds', 'price' => '4999.00', 'stock' => 20,
                'is_featured' => 0, 'review_count' => 5, 'review_average' => '4.80'],
        ];
    }

    public function testParseProductQueryDefaultsAndNormalization(): void
    {
        $parsed = ApiService::parseProductQuery([]);
        self::assertSame([], $parsed['errors']);
        self::assertSame('featured', $parsed['values']['sort']);
        self::assertSame(1, $parsed['values']['page']);
        self::assertSame(ApiService::DEFAULT_PER_PAGE, $parsed['values']['per_page']);

        $parsed = ApiService::parseProductQuery([
            'q' => '  iphnoe ', 'category_id' => '2', 'brand' => ' Apple ',
            'min_price' => '1000', 'max_price' => '90000.50', 'in_stock' => 'true',
            'featured' => '0', 'page' => '2', 'per_page' => '50',
        ]);
        self::assertSame([], $parsed['errors']);
        self::assertSame('iphnoe', $parsed['values']['q']);
        self::assertSame('relevance', $parsed['values']['sort']); // search default
        self::assertSame(2, $parsed['values']['category_id']);
        self::assertSame('Apple', $parsed['values']['brand']);
        self::assertSame(90000.5, $parsed['values']['max_price']);
        self::assertTrue($parsed['values']['in_stock']);
        self::assertFalse($parsed['values']['featured']);

        // Relevance without a query falls back to featured, not an error.
        $parsed = ApiService::parseProductQuery(['sort' => 'relevance']);
        self::assertSame([], $parsed['errors']);
        self::assertSame('featured', $parsed['values']['sort']);
    }

    public function testParseProductQueryRejectsInvalidValues(): void
    {
        $parsed = ApiService::parseProductQuery([
            'category_id' => '0', 'min_price' => '-5', 'max_price' => 'abc',
            'in_stock' => 'yes', 'sort' => 'random', 'page' => '0',
            'per_page' => '51', 'bogus' => '1', 'q' => ['array'],
        ]);
        foreach (['category_id', 'min_price', 'max_price', 'in_stock', 'sort', 'page', 'per_page', 'bogus', 'q'] as $field) {
            self::assertArrayHasKey($field, $parsed['errors'], $field);
        }
        $parsed = ApiService::parseProductQuery(['min_price' => '5000', 'max_price' => '100']);
        self::assertArrayHasKey('max_price', $parsed['errors']);
    }

    public function testFilterSearchSortAndPagination(): void
    {
        $filters = ApiService::parseProductQuery(['q' => 'iphnoe'])['values'];
        $result = ApiService::filterProducts($this->products(), $filters);
        self::assertSame(1, $result['total']);
        self::assertSame('iPhone 15', $result['items'][0]['name']); // typo-tolerant

        $filters = ApiService::parseProductQuery([
            'brand' => 'samsung', 'in_stock' => '0', 'max_price' => '80000',
        ])['values'];
        $result = ApiService::filterProducts($this->products(), $filters);
        self::assertSame([2], array_column($result['items'], 'id'));

        $filters = ApiService::parseProductQuery(['sort' => 'price_asc', 'per_page' => '2', 'page' => '2'])['values'];
        $result = ApiService::filterProducts($this->products(), $filters);
        self::assertSame(3, $result['total']);
        self::assertSame([1], array_column($result['items'], 'id')); // priciest last

        $filters = ApiService::parseProductQuery(['sort' => 'rating_desc'])['values'];
        $result = ApiService::filterProducts($this->products(), $filters);
        self::assertSame([3, 1, 2], array_column($result['items'], 'id'));

        $filters = ApiService::parseProductQuery(['featured' => '1', 'min_price' => '5000'])['values'];
        $result = ApiService::filterProducts($this->products(), $filters);
        self::assertSame([1], array_column($result['items'], 'id'));
    }

    public function testSerializersExposeOnlyPublicFields(): void
    {
        $product = ApiService::productResource($this->products()[0] + ['password_hash' => 'secret']);
        self::assertSame(1, $product['id']);
        self::assertSame(79900.0, $product['price']);
        self::assertSame('INR', $product['currency']);
        self::assertTrue($product['in_stock']);
        self::assertTrue($product['featured']);
        self::assertSame(['id' => 2, 'name' => 'Phones'], $product['category']);
        self::assertSame(['average' => 4.5, 'count' => 2], $product['rating']);
        self::assertSame('/api/products/1', $product['links']['self']);
        self::assertArrayNotHasKey('password_hash', $product);
        self::assertArrayNotHasKey('search_score', $product);

        $category = ApiService::categoryResource(
            ['id' => '2', 'name' => 'Phones', 'slug' => 'phones', 'product_count' => '7']
        );
        self::assertSame(7, $category['product_count']);
        self::assertSame('/api/products?category_id=2', $category['links']['products']);
    }

    public function testEnvelopesAndPaginationMeta(): void
    {
        self::assertSame(['data' => [1], 'meta' => []], ApiService::success([1]));
        $error = ApiService::error('validation_failed', 'Nope.', ['page' => 'Bad.']);
        self::assertSame('validation_failed', $error['error']['code']);
        self::assertSame(['page' => 'Bad.'], $error['error']['details']);
        self::assertArrayNotHasKey('details', ApiService::error('not_found', 'Gone.')['error']);

        $meta = ApiService::paginationMeta(2, 12, 30);
        self::assertSame(3, $meta['total_pages']);
        self::assertTrue($meta['has_next']);
        self::assertTrue($meta['has_previous']);
        $empty = ApiService::paginationMeta(1, 12, 0);
        self::assertSame(0, $empty['total_pages']);
        self::assertFalse($empty['has_next']);
        self::assertFalse($empty['has_previous']);
    }

    public function testApiKeyComparison(): void
    {
        self::assertTrue(ApiService::apiKeyValid('s3cret-key', 's3cret-key'));
        self::assertFalse(ApiService::apiKeyValid('wrong', 's3cret-key'));
        self::assertFalse(ApiService::apiKeyValid(null, 's3cret-key'));
        self::assertFalse(ApiService::apiKeyValid('', 's3cret-key'));
        // Unconfigured key disables the endpoint; nothing matches, not even empty.
        self::assertFalse(ApiService::apiKeyValid('', ''));
        self::assertFalse(ApiService::apiKeyValid('anything', ''));
    }

    public function testFixedWindowRateLimit(): void
    {
        $first = ApiService::rateLimit(null, 1000, 3, 60);
        self::assertTrue($first['allowed']);
        self::assertSame(2, $first['remaining']);
        self::assertSame(1060, $first['reset']);

        $bucket = $first['bucket'];
        $bucket = ApiService::rateLimit($bucket, 1010, 3, 60)['bucket'];
        $third = ApiService::rateLimit($bucket, 1020, 3, 60);
        self::assertTrue($third['allowed']);
        self::assertSame(0, $third['remaining']);

        $blocked = ApiService::rateLimit($third['bucket'], 1030, 3, 60);
        self::assertFalse($blocked['allowed']);
        self::assertSame(0, $blocked['remaining']);
        self::assertSame(30, $blocked['retry_after']);
        self::assertSame(3, $blocked['bucket']['count']); // blocked hits don't inflate

        // Next window resets; a future-dated bucket (clock skew) resets too.
        $next = ApiService::rateLimit($blocked['bucket'], 1060, 3, 60);
        self::assertTrue($next['allowed']);
        self::assertSame(1060, $next['bucket']['window_start']);
        self::assertTrue(ApiService::rateLimit(['window_start' => 9999, 'count' => 3], 1000, 3, 60)['allowed']);
    }

    public function testOpenApiSpecCoversImplementedEndpoints(): void
    {
        $spec = ApiService::openApiSpec();
        self::assertSame('3.0.3', $spec['openapi']);
        self::assertSame(ApiService::VERSION, $spec['info']['version']);
        foreach (['/api/products', '/api/products/{id}', '/api/categories', '/api/admin/stats'] as $path) {
            self::assertArrayHasKey($path, $spec['paths'], $path);
            self::assertArrayHasKey('get', $spec['paths'][$path], $path);
        }
        self::assertSame('X-Api-Key', $spec['components']['securitySchemes']['ApiKeyAuth']['name']);
        self::assertSame(
            [['ApiKeyAuth' => []]],
            $spec['paths']['/api/admin/stats']['get']['security']
        );
        // Public endpoints must not claim auth.
        self::assertArrayNotHasKey('security', $spec['paths']['/api/products']['get']);
        // Spec must be JSON-serializable as served.
        self::assertNotFalse(json_encode($spec));
    }
}
