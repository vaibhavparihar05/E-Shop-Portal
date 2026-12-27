<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ReviewService;
use PHPUnit\Framework\TestCase;

final class ReviewServiceTest extends TestCase
{
    private function valid(): array
    {
        return ['rating' => '5', 'title' => 'Great value', 'body' => 'Battery lasts two days easily.'];
    }

    public function testValidReviewPasses(): void
    {
        self::assertSame([], ReviewService::validate($this->valid()));
        self::assertSame([], ReviewService::validate(
            ['rating' => 1, 'title' => 'Bad', 'body' => 'Stopped working.']
        ));
    }

    public function testRatingMustBeWholeStarsOneToFive(): void
    {
        foreach ([0, 6, -1, '4.5', 'five', '', null] as $rating) {
            $input = $this->valid();
            $input['rating'] = $rating;
            self::assertArrayHasKey('rating', ReviewService::validate($input), var_export($rating, true));
        }
    }

    public function testTitleAndBodyBounds(): void
    {
        $input = $this->valid();
        $input['title'] = '  hi  ';
        self::assertArrayHasKey('title', ReviewService::validate($input));

        $input = $this->valid();
        $input['body'] = 'Too short';
        self::assertArrayHasKey('body', ReviewService::validate($input));

        $input = $this->valid();
        $input['body'] = str_repeat('a', ReviewService::BODY_MAX + 1);
        self::assertArrayHasKey('body', ReviewService::validate($input));

        $input = $this->valid();
        $input['body'] = str_repeat('a', ReviewService::BODY_MAX);
        self::assertSame([], ReviewService::validate($input));
    }

    public function testNormalizeTrimsAndCapsTitle(): void
    {
        $data = ReviewService::normalize([
            'rating' => '4',
            'title' => '  ' . str_repeat('x', 200) . '  ',
            'body' => "  Solid build quality. \n",
        ]);
        self::assertSame('4', $data['rating']);
        self::assertSame(ReviewService::TITLE_MAX, mb_strlen($data['title']));
        self::assertSame('Solid build quality.', $data['body']);
    }

    public function testSummarizeEmptyAndAverages(): void
    {
        self::assertSame(
            ['count' => 0, 'average' => 0.0, 'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]],
            ReviewService::summarize([])
        );
        $summary = ReviewService::summarize([5, 4, 4]);
        self::assertSame(3, $summary['count']);
        self::assertSame(4.3, $summary['average']);
        self::assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 2, 5 => 1], $summary['distribution']);
    }

    public function testSummarizeIgnoresOutOfRangeRatings(): void
    {
        $summary = ReviewService::summarize([5, 0, 9, -2]);
        self::assertSame(1, $summary['count']);
        self::assertSame(5.0, $summary['average']);
    }

    public function testStarsAndLabel(): void
    {
        self::assertSame('★★★★★', ReviewService::stars(5.0));
        self::assertSame('★★★★☆', ReviewService::stars(4.3));
        self::assertSame('☆☆☆☆☆', ReviewService::stars(0.0));
        self::assertSame('No reviews yet', ReviewService::label(0.0, 0));
        self::assertSame('5.0 (1 review)', ReviewService::label(5.0, 1));
        self::assertSame('4.3 (12 reviews)', ReviewService::label(4.3, 12));
    }

    public function testClampPage(): void
    {
        self::assertSame(1, ReviewService::clampPage(1, 0));
        self::assertSame(1, ReviewService::clampPage(0, 12));
        self::assertSame(2, ReviewService::clampPage(2, 12));
        self::assertSame(3, ReviewService::clampPage(99, 12));
    }
}
