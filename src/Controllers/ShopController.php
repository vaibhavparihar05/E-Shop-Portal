<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ProductRepository;
use App\Repositories\QueryRepository;
use App\Repositories\ReviewRepository;
use App\Services\ReviewService;
use App\Security\Csrf;

final class ShopController
{
    public function __construct(
        private ProductRepository $products,
        private QueryRepository $queries,
        private ReviewRepository $reviews,
    ) {}

    public function home(): void
    {
        view('home', [
            'title' => 'E-Shop Portal — Electronics, done right',
            'featured' => $this->products->featured(8),
            'categories' => $this->products->categories(),
        ]);
    }

    public function catalog(): void
    {
        $categoryId = isset($_GET['category']) && $_GET['category'] !== '' ? (int) $_GET['category'] : null;
        $query = trim((string) ($_GET['q'] ?? ''));
        $sort = (string) ($_GET['sort'] ?? 'featured');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 9;
        $result = $this->products->search($categoryId, $query, $sort, $page, $perPage);
        view('catalog', [
            'title' => 'Catalog — E-Shop Portal',
            'items' => $result['items'],
            'total' => $result['total'],
            'categories' => $this->products->categories(),
            'categoryId' => $categoryId,
            'query' => $query,
            'sort' => $sort,
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $perPage)),
        ]);
    }

    public function product(int $id): void
    {
        $product = $this->products->find($id);
        if ($product === null) {
            http_response_code(404);
            view('errors/404', ['title' => 'Not found']);
            return;
        }
        $summary = $this->reviews->summaryForProduct($id);
        $page = ReviewService::clampPage(max(1, (int) ($_GET['reviews_page'] ?? 1)), $summary['count']);
        $result = $this->reviews->listForProduct($id, $page, ReviewService::PER_PAGE);
        $user = current_user();
        view('product', [
            'title' => $product['name'] . ' — E-Shop Portal',
            'product' => $product,
            'reviewSummary' => $summary,
            'reviews' => $result['items'],
            'reviewsPage' => $page,
            'reviewsPages' => max(1, (int) ceil($summary['count'] / ReviewService::PER_PAGE)),
            'ownReview' => $user === null ? null : $this->reviews->findByUserAndProduct($id, (int) $user['id']),
        ]);
    }

    public function contactForm(): void
    {
        view('contact', ['title' => 'Contact — E-Shop Portal', 'errors' => []]);
    }

    public function contactSubmit(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        $errors = [];
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Please enter your name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if (mb_strlen($message) < 10) {
            $errors['message'] = 'Message must be at least 10 characters.';
        }
        if ($errors !== []) {
            view('contact', ['title' => 'Contact — E-Shop Portal', 'errors' => $errors]);
            return;
        }
        $this->queries->create($name, $email, $subject !== '' ? $subject : 'General enquiry', $message);
        flash('success', 'Thanks — your message has been saved. We will get back to you soon.');
        redirect('/contact');
    }
}
