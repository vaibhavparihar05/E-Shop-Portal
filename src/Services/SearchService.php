<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure, DB-free relevance search over a candidate product set.
 *
 * This is deliberately NOT a search engine: the controller fetches a capped
 * candidate set from MySQL (see ProductRepository::candidates) and this
 * service ranks it in PHP. That keeps typo tolerance and field-weighted
 * relevance honest and testable at demo-catalog scale. A real deployment
 * with a large catalog would move this to MySQL FULLTEXT or a dedicated
 * engine (Elasticsearch/Meilisearch) — see README roadmap.
 *
 * Field weights enforce title > brand > category > description, so a name
 * match always outranks the same term appearing only in a description.
 */
final class SearchService
{
    /** Field => weight multiplier. Title first, description last. */
    private const FIELD_WEIGHTS = [
        'name' => 10,
        'brand' => 7,
        'category_name' => 5,
        'description' => 2,
    ];

    public const MAX_RECENT = 8;
    public const MAX_QUERY_LENGTH = 80;

    /** Lowercase, collapse whitespace, trim. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        return (string) preg_replace('/\s+/u', ' ', $text);
    }

    /** @return string[] alphanumeric tokens of the normalized text */
    public static function tokenize(string $text): array
    {
        $parts = preg_split('/[^a-z0-9]+/', self::normalize($text), -1, PREG_SPLIT_NO_EMPTY);
        return $parts === false ? [] : array_values($parts);
    }

    /**
     * Relevance score of one product row for a query. 0 = no match.
     * Per query token, the best field match wins:
     * exact token 10, prefix 6, substring 4, typo (edit distance within
     * tolerance) 5/3 — each multiplied by the field weight. An exact
     * multi-word phrase in the title adds a bonus so "galaxy s24" beats
     * scattered token hits.
     */
    public static function score(array $product, string $query): int
    {
        $tokens = self::tokenize($query);
        if ($tokens === []) {
            return 0;
        }
        $score = 0;
        foreach ($tokens as $token) {
            $best = 0;
            foreach (self::FIELD_WEIGHTS as $field => $weight) {
                $value = (string) ($product[$field] ?? '');
                if ($value === '') {
                    continue;
                }
                $best = max($best, $weight * self::tokenMatch($token, $value));
            }
            $score += $best;
        }
        if (count($tokens) > 1) {
            $phrase = implode(' ', $tokens);
            if (str_contains(self::normalize((string) ($product['name'] ?? '')), $phrase)) {
                $score += 150;
            }
        }
        return $score;
    }

    /**
     * Rank candidate rows for a query: matches only (score > 0), best first.
     * Ties break by featured flag, then newest id, so ordering is stable
     * and explainable. Each returned row gains a `search_score` key.
     * An empty query returns the candidates unchanged (score 0).
     *
     * @return array<int, array>
     */
    public static function rank(array $products, string $query): array
    {
        if (self::tokenize($query) === []) {
            return array_values($products);
        }
        $scored = [];
        foreach ($products as $product) {
            $score = self::score($product, $query);
            if ($score > 0) {
                $product['search_score'] = $score;
                $scored[] = $product;
            }
        }
        usort($scored, static function (array $a, array $b): int {
            return [$b['search_score'], (int) ($b['is_featured'] ?? 0), (int) ($b['id'] ?? 0)]
                <=> [$a['search_score'], (int) ($a['is_featured'] ?? 0), (int) ($a['id'] ?? 0)];
        });
        return $scored;
    }

    /**
     * Search-box suggestions for a partial query: product names, brands and
     * categories whose tokens start with the last typed token, plus close
     * typo matches. Deduplicated case-insensitively, best first.
     *
     * @return string[]
     */
    public static function suggestions(array $products, string $query, int $limit = 8): array
    {
        $tokens = self::tokenize($query);
        if ($tokens === []) {
            return [];
        }
        $needle = $tokens[count($tokens) - 1];
        $found = []; // normalized label => [score, label]
        foreach ($products as $product) {
            foreach (['name', 'brand', 'category_name'] as $field) {
                $label = trim((string) ($product[$field] ?? ''));
                if ($label === '') {
                    continue;
                }
                $match = self::tokenMatch($needle, $label);
                if ($match === 0) {
                    continue;
                }
                // Exact/prefix suggestions first; shorter labels (brands,
                // categories) before long product names at equal match.
                $rank = $match * 1000 - mb_strlen($label);
                $key = self::normalize($label);
                if (!isset($found[$key]) || $rank > $found[$key][0]) {
                    $found[$key] = [$rank, $label];
                }
            }
        }
        uasort($found, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
        return array_slice(array_map(static fn(array $v): string => $v[1], array_values($found)), 0, max(0, $limit));
    }

    /**
     * "Did you mean" terms for a zero-results query: vocabulary words from
     * product names/brands/categories within typo tolerance of a query
     * token, closest first. Returns corrected full queries (the mistyped
     * token replaced), ready to link back into the catalog.
     *
     * @return string[]
     */
    public static function closestQueries(array $products, string $query, int $limit = 3): array
    {
        $tokens = self::tokenize($query);
        if ($tokens === []) {
            return [];
        }
        $vocabulary = [];
        foreach ($products as $product) {
            foreach (['name', 'brand', 'category_name'] as $field) {
                foreach (self::tokenize((string) ($product[$field] ?? '')) as $word) {
                    $vocabulary[$word] = true;
                }
            }
        }
        $candidates = []; // corrected query => total edit distance
        foreach ($tokens as $i => $token) {
            foreach (array_keys($vocabulary) as $word) {
                // PHP turns numeric-string keys ("15", "55") into ints;
                // cast back so the strict-typed helpers always get strings.
                $word = (string) $word;
                if ($word === $token || !self::withinTypoTolerance($token, $word)) {
                    continue;
                }
                $corrected = $tokens;
                $corrected[$i] = $word;
                $label = implode(' ', $corrected);
                $distance = self::editDistance($token, $word);
                if (!isset($candidates[$label]) || $distance < $candidates[$label]) {
                    $candidates[$label] = $distance;
                }
            }
        }
        asort($candidates);
        // A purely numeric corrected query ("2024") is an int array key;
        // cast back so callers always receive string[] as documented.
        $labels = array_map(static fn($label): string => (string) $label, array_keys($candidates));
        return array_slice($labels, 0, max(0, $limit));
    }

    /**
     * Prepend a query to the recent-searches list: normalized for dedupe
     * (case-insensitive), most recent first, capped. Blank/overlong
     * queries are ignored (returns the list cleaned, unchanged otherwise).
     *
     * @param string[] $recent
     * @return string[]
     */
    public static function pushRecent(array $recent, string $query): array
    {
        $clean = [];
        foreach ($recent as $item) {
            $item = trim((string) $item);
            if ($item !== '' && mb_strlen($item) <= self::MAX_QUERY_LENGTH) {
                $clean[self::normalize($item)] = $item;
            }
        }
        $query = trim($query);
        if ($query !== '' && mb_strlen($query) <= self::MAX_QUERY_LENGTH) {
            unset($clean[self::normalize($query)]);
            $clean = [self::normalize($query) => $query] + $clean;
        }
        return array_slice(array_values($clean), 0, self::MAX_RECENT);
    }

    /** Best match strength of one query token inside one field value. */
    private static function tokenMatch(string $token, string $fieldValue): int
    {
        $best = 0;
        foreach (self::tokenize($fieldValue) as $word) {
            if ($word === $token) {
                return 10;
            }
            if (str_starts_with($word, $token)) {
                $best = max($best, 6);
            } elseif (str_contains($word, $token)) {
                $best = max($best, 4);
            } elseif (self::withinTypoTolerance($token, $word)) {
                // Distance 1 is a likelier intent than distance 2.
                $best = max($best, self::editDistance($token, $word) === 1 ? 5 : 3);
            }
        }
        return $best;
    }

    /**
     * Edit distance with adjacent transposition costing 1 (Damerau /
     * optimal string alignment): "iphnoe" is one typo from "iphone",
     * where plain Levenshtein would charge 2. Tokens are short, so the
     * O(n*m) table is trivial.
     */
    private static function editDistance(string $a, string $b): int
    {
        $la = strlen($a);
        $lb = strlen($b);
        $d = [];
        for ($i = 0; $i <= $la; $i++) {
            $d[$i] = [$i];
        }
        for ($j = 0; $j <= $lb; $j++) {
            $d[0][$j] = $j;
        }
        for ($i = 1; $i <= $la; $i++) {
            for ($j = 1; $j <= $lb; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min(
                    $d[$i - 1][$j] + 1,
                    $d[$i][$j - 1] + 1,
                    $d[$i - 1][$j - 1] + $cost
                );
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }
        return $d[$la][$lb];
    }

    /**
     * Typo tolerance grows with token length: short tokens must match
     * exactly-ish (distance 1 from 4 chars), longer ones allow 2 edits.
     * Tokens under 4 chars never typo-match ("tv" must not match "to").
     */
    private static function withinTypoTolerance(string $token, string $word): bool
    {
        $length = strlen($token);
        if ($length < 4 || abs($length - strlen($word)) > 2) {
            return false;
        }
        $allowed = $length >= 7 ? 2 : 1;
        return self::editDistance($token, $word) <= $allowed;
    }
}
