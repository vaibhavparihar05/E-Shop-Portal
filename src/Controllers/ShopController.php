<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ProductRepository;
use App\Repositories\QueryRepository;
use App\Repositories\ReviewRepository;
use App\Services\ReviewService;
use App\Services\SearchService;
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
        $query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, SearchService::MAX_QUERY_LENGTH);
        $sort = (string) ($_GET['sort'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 9;
        $didYouMean = [];

        if ($query !== '') {
            // Relevance search: rank the candidate set in PHP (field
            // weights + typo tolerance). Relevance is the default order
            // for a search; an explicit price/name sort still wins.
            if (!in_array($sort, ['relevance', 'price_asc', 'price_desc', 'name_asc'], true)) {
                $sort = 'relevance';
            }
            $candidates = $this->products->candidates($categoryId);
            $ranked = SearchService::rank($candidates, $query);
            if ($ranked === []) {
                $didYouMean = SearchService::closestQueries($candidates, $query);
            }
            if ($sort !== 'relevance') {
                usort($ranked, static fn(array $a, array $b): int => match ($sort) {
                    'price_asc' => (float) $a['price'] <=> (float) $b['price'],
                    'price_desc' => (float) $b['price'] <=> (float) $a['price'],
                    default => strcasecmp((string) $a['name'], (string) $b['name']),
                });
            }
            $total = count($ranked);
            $items = array_slice($ranked, ($page - 1) * $perPage, $perPage);
            $_SESSION['recent_searches'] = SearchService::pushRecent(
                is_array($_SESSION['recent_searches'] ?? null) ? $_SESSION['recent_searches'] : [],
                $query
            );
        } else {
            if (!in_array($sort, ['featured', 'price_asc', 'price_desc', 'name_asc'], true)) {
                $sort = 'featured';
            }
            $result = $this->products->search($categoryId, '', $sort, $page, $perPage);
            $items = $result['items'];
            $total = $result['total'];
        }

        view('catalog', [
            'title' => 'Catalog — E-Shop Portal',
            'items' => $items,
            'total' => $total,
            'categories' => $this->products->categories(),
            'categoryId' => $categoryId,
            'query' => $query,
            'sort' => $sort,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'didYouMean' => $didYouMean,
            'recentSearches' => is_array($_SESSION['recent_searches'] ?? null) ? $_SESSION['recent_searches'] : [],
        ]);
    }

    /** JSON search-box suggestions: GET /search/suggestions?q=iph */
    public function searchSuggestions(): void
    {
        $query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, SearchService::MAX_QUERY_LENGTH);
        $suggestions = $query === ''
            ? []
            : SearchService::suggestions($this->products->candidates(null), $query);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['query' => $query, 'suggestions' => $suggestions], JSON_UNESCAPED_UNICODE);
    }

    public function clearRecentSearches(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        unset($_SESSION['recent_searches']);
        redirect('/catalog');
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
