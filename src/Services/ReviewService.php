<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure product-review logic (no DB/session access) so it is unit-testable.
 * ReviewRepository owns the SQL; ReviewController owns auth/CSRF/flow.
 * One review per user per product is enforced by a UNIQUE key in the
 * schema — resubmitting updates your existing review instead of stacking.
 */
final class ReviewService
{
    public const MIN_RATING = 1;
    public const MAX_RATING = 5;
    public const TITLE_MAX = 120;
    public const BODY_MIN = 10;
    public const BODY_MAX = 2000;
    public const PER_PAGE = 5;

    /**
     * Trim and bound raw form input. Rating stays raw here so validate()
     * can reject non-numeric values instead of silently coercing them.
     *
     * @return array{rating: mixed, title: string, body: string}
     */
    public static function normalize(array $input): array
    {
        return [
            'rating' => $input['rating'] ?? null,
            'title' => mb_substr(trim((string) ($input['title'] ?? '')), 0, self::TITLE_MAX),
            'body' => trim((string) ($input['body'] ?? '')),
        ];
    }

    /** @return array<string,string> field => error message */
    public static function validate(array $input): array
    {
        $data = self::normalize($input);
        $errors = [];

        $rating = $data['rating'];
        if (!is_numeric($rating) || (int) $rating != $rating
            || (int) $rating < self::MIN_RATING || (int) $rating > self::MAX_RATING) {
            $errors['rating'] = 'Please choose a rating from 1 to 5 stars.';
        }
        if (mb_strlen($data['title']) < 3) {
            $errors['title'] = 'Please add a short headline (at least 3 characters).';
        }
        $bodyLength = mb_strlen($data['body']);
        if ($bodyLength < self::BODY_MIN) {
            $errors['body'] = 'Your review must be at least ' . self::BODY_MIN . ' characters.';
        } elseif ($bodyLength > self::BODY_MAX) {
            $errors['body'] = 'Your review must be at most ' . self::BODY_MAX . ' characters.';
        }
        return $errors;
    }

    /**
     * Aggregate raw ratings into count / average / star distribution.
     * Out-of-range values are ignored defensively (the DB CHECK constraint
     * should already prevent them).
     *
     * @param array<int, mixed> $ratings
     * @return array{count: int, average: float, distribution: array<int, int>}
     */
    public static function summarize(array $ratings): array
    {
        $distribution = array_fill_keys(range(self::MIN_RATING, self::MAX_RATING), 0);
        $sum = 0;
        $count = 0;
        foreach ($ratings as $rating) {
            $rating = (int) $rating;
            if ($rating < self::MIN_RATING || $rating > self::MAX_RATING) {
                continue;
            }
            $distribution[$rating]++;
            $sum += $rating;
            $count++;
        }
        return [
            'count' => $count,
            'average' => $count === 0 ? 0.0 : round($sum / $count, 1),
            'distribution' => $distribution,
        ];
    }

    /** Five-glyph star string for an average, e.g. 4.0 → "★★★★☆". */
    public static function stars(float $average): string
    {
        $full = max(0, min(self::MAX_RATING, (int) round($average)));
        return str_repeat('★', $full) . str_repeat('☆', self::MAX_RATING - $full);
    }

    /** "4.3 (12 reviews)" / "No reviews yet" for cards and detail pages. */
    public static function label(float $average, int $count): string
    {
        if ($count <= 0) {
            return 'No reviews yet';
        }
        return number_format($average, 1) . ' (' . $count . ($count === 1 ? ' review)' : ' reviews)');
    }

    /** Clamp a requested review page into [1, pages]. */
    public static function clampPage(int $page, int $total, int $perPage = self::PER_PAGE): int
    {
        $pages = max(1, (int) ceil($total / max(1, $perPage)));
        return max(1, min($page, $pages));
    }
}
