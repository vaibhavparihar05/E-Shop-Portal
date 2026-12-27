<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ProductRepository;
use App\Repositories\ReviewRepository;
use App\Security\Csrf;
use App\Services\ReviewService;

/**
 * Product reviews: logged-in customers only, POST + CSRF on every
 * mutation (matching Cart/Wishlist). One review per user per product —
 * resubmitting edits your own review. Delete is ownership-checked in
 * the repository query itself.
 */
final class ReviewController
{
    public function __construct(
        private ProductRepository $products,
        private ReviewRepository $reviews,
    ) {}

    public function create(int $productId): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $user = current_user();
        if ($user === null) {
            flash('error', 'Please sign in to write a review.');
            redirect('/login');
        }
        if ($this->products->find($productId) === null) {
            http_response_code(404);
            view('errors/404', ['title' => 'Not found']);
            return;
        }
        $errors = ReviewService::validate($_POST);
        if ($errors !== []) {
            // Flash the first error; the form keeps no state across redirect.
            flash('error', (string) reset($errors));
            redirect('/product/' . $productId . '#reviews');
        }
        $data = ReviewService::normalize($_POST);
        $created = $this->reviews->upsert(
            $productId,
            (int) $user['id'],
            (int) $data['rating'],
            $data['title'],
            $data['body'],
        );
        flash('success', $created ? 'Thanks — your review is live.' : 'Your review has been updated.');
        redirect('/product/' . $productId . '#reviews');
    }

    public function delete(int $reviewId): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $user = current_user();
        if ($user === null) {
            flash('error', 'Please sign in to manage your reviews.');
            redirect('/login');
        }
        $productId = $this->reviews->deleteOwn($reviewId, (int) $user['id']);
        if ($productId === null) {
            flash('error', 'That review could not be deleted.');
            redirect('/catalog');
        }
        flash('success', 'Your review has been deleted.');
        redirect('/product/' . $productId . '#reviews');
    }
}
