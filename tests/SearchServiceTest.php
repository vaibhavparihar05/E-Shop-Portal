<?php
declare(strict_types=1);

namespace Tests;

use App\Services\SearchService;
use PHPUnit\Framework\TestCase;

final class SearchServiceTest extends TestCase
{
    /** @return array<int, array> rows shaped like ProductRepository output */
    private function catalog(): array
    {
        return [
            ['id' => 1, 'name' => 'iPhone 15 Pro', 'brand' => 'Apple', 'category_name' => 'Mobile',
             'description' => 'Titanium body, A17 Pro chip and USB-C.', 'is_featured' => 1],
            ['id' => 2, 'name' => 'Samsung Galaxy S24', 'brand' => 'Samsung', 'category_name' => 'Mobile',
             'description' => 'Galaxy AI features and triple camera.', 'is_featured' => 1],
            ['id' => 3, 'name' => 'Sony Bravia 55', 'brand' => 'Sony', 'category_name' => 'TV',
             'description' => '55-inch 4K Google TV. Pairs well with a Samsung phone.', 'is_featured' => 1],
            ['id' => 4, 'name' => 'HP Pavilion 15', 'brand' => 'HP', 'category_name' => 'Laptop',
             'description' => 'Laptop for study and office work with SSD storage.', 'is_featured' => 0],
            ['id' => 5, 'name' => 'Logitech M331 Silent Mouse', 'brand' => 'Logitech', 'category_name' => 'Accessories',
             'description' => 'Wireless silent-click mouse for a laptop.', 'is_featured' => 0],
        ];
    }

    public function testTitleBeatsCategoryBeatsDescription(): void
    {
        $title = SearchService::score($this->catalog()[3], 'laptop');       // category + description
        $categoryOnly = ['name' => 'Generic Dock', 'brand' => 'X', 'category_name' => 'Laptop', 'description' => 'A dock.'];
        $descriptionOnly = ['name' => 'Generic Dock', 'brand' => 'X', 'category_name' => 'Accessories', 'description' => 'For your laptop.'];
        $titleOnly = ['name' => 'Laptop Stand', 'brand' => 'X', 'category_name' => 'Accessories', 'description' => 'A stand.'];

        self::assertGreaterThan(SearchService::score($categoryOnly, 'laptop'), SearchService::score($titleOnly, 'laptop'));
        self::assertGreaterThan(SearchService::score($descriptionOnly, 'laptop'), SearchService::score($categoryOnly, 'laptop'));
        self::assertGreaterThan(0, $title);
    }

    public function testRankOrdersByRelevanceAndDropsNonMatches(): void
    {
        // "Samsung" is the title/brand of #2 but only a description word in #3.
        $ranked = SearchService::rank($this->catalog(), 'samsung');
        self::assertSame([2, 3], array_column($ranked, 'id'));
        self::assertGreaterThan($ranked[1]['search_score'], $ranked[0]['search_score']);
    }

    public function testTypoToleranceFindsIntendedProduct(): void
    {
        self::assertSame([1], array_column(SearchService::rank($this->catalog(), 'iphon'), 'id'));
        self::assertSame(2, SearchService::rank($this->catalog(), 'samsng')[0]['id']);
        // Two edits allowed on a long token, none on a short one.
        self::assertSame(2, SearchService::rank($this->catalog(), 'samsumg')[0]['id']);
        self::assertSame([], SearchService::rank($this->catalog(), 'tvx'));
    }

    public function testPrefixAndPhraseMatching(): void
    {
        self::assertSame(1, SearchService::rank($this->catalog(), 'iph')[0]['id']);
        // Exact title phrase beats the same tokens scattered across fields.
        $phrase = SearchService::score($this->catalog()[1], 'galaxy s24');
        $scattered = ['name' => 'Galaxy Case', 'brand' => 'S24', 'category_name' => 'Accessories', 'description' => 'A case.'];
        self::assertGreaterThan(SearchService::score($scattered, 'galaxy s24'), $phrase);
    }

    public function testMultiTokenQueryAccumulates(): void
    {
        $ranked = SearchService::rank($this->catalog(), 'apple iphone');
        self::assertSame(1, $ranked[0]['id']);
        // Both tokens matching beats one token matching.
        self::assertGreaterThan(
            SearchService::score($this->catalog()[0], 'iphone'),
            SearchService::score($this->catalog()[0], 'apple iphone')
        );
    }

    public function testEmptyQueryReturnsCandidatesUnchanged(): void
    {
        self::assertCount(5, SearchService::rank($this->catalog(), ''));
        self::assertSame(0, SearchService::score($this->catalog()[0], '   '));
        self::assertSame([], SearchService::rank($this->catalog(), 'zzzzqq'));
    }

    public function testSuggestionsPrefixTypoAndDedupe(): void
    {
        $suggestions = SearchService::suggestions($this->catalog(), 'iph');
        self::assertContains('iPhone 15 Pro', $suggestions);

        $typo = SearchService::suggestions($this->catalog(), 'samsng');
        self::assertContains('Samsung', $typo);

        $all = SearchService::suggestions($this->catalog(), 's');
        $lower = array_map(static fn(string $s): string => mb_strtolower($s), $all);
        self::assertSame($lower, array_values(array_unique($lower)));
        self::assertLessThanOrEqual(8, count($all));
        self::assertSame([], SearchService::suggestions($this->catalog(), ''));
    }

    public function testClosestQueriesForZeroResults(): void
    {
        // A query too mangled to rank still gets a correction.
        $closest = SearchService::closestQueries($this->catalog(), 'iphnoe');
        self::assertContains('iphone', $closest);

        // Multi-token: only the mistyped token is replaced.
        $closest = SearchService::closestQueries($this->catalog(), 'samsng galaxy');
        self::assertContains('samsung galaxy', $closest);

        // Regression: numeric catalog tokens ("15", "55") become int array
        // keys in PHP and must not reach the strict-typed typo helpers.
        $closest = SearchService::closestQueries($this->catalog(), 'iphnoe 15');
        self::assertContains('iphone 15', $closest);
        self::assertSame([], SearchService::closestQueries($this->catalog(), '55'));

        self::assertSame([], SearchService::closestQueries($this->catalog(), ''));
    }

    public function testRecentSearchesDedupeCapAndClean(): void
    {
        $recent = SearchService::pushRecent([], 'iPhone');
        $recent = SearchService::pushRecent($recent, 'sony tv');
        $recent = SearchService::pushRecent($recent, 'IPHONE'); // re-search moves to front, no dupe
        self::assertSame(['IPHONE', 'sony tv'], $recent);

        $recent = SearchService::pushRecent($recent, '   ');
        self::assertSame(['IPHONE', 'sony tv'], $recent);

        for ($i = 0; $i < 12; $i++) {
            $recent = SearchService::pushRecent($recent, 'query ' . $i);
        }
        self::assertCount(SearchService::MAX_RECENT, $recent);
        self::assertSame('query 11', $recent[0]);

        // Junk already in the session is cleaned, overlong queries ignored.
        self::assertSame(['ok'], SearchService::pushRecent(['', 'ok', str_repeat('x', 200)], str_repeat('y', 200)));
    }

    public function testTokenizeAndNormalize(): void
    {
        self::assertSame('iphone 15 pro', SearchService::normalize("  iPhone   15\tPro "));
        self::assertSame(['iphone', '15', 'pro'], SearchService::tokenize('iPhone 15-Pro!'));
        self::assertSame([], SearchService::tokenize('!!!'));
    }
}
