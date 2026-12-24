<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\QueryRepository;
use App\Repositories\UserRepository;
use App\Security\Csrf;
use App\Services\Validator;

final class AdminController
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private UserRepository $users,
        private QueryRepository $queries,
    ) {}

    public function dashboard(): void
    {
        $this->requireAdmin();
        $stats = $this->orders->stats();
        view('admin/dashboard', [
            'title' => 'Admin — E-Shop Portal',
            'stats' => $stats,
            'productCount' => $this->products->count(),
            'userCount' => $this->users->count(),
            'queryCount' => $this->queries->count(),
            'recentOrders' => array_slice($this->orders->allWithCustomer(), 0, 5),
        ]);
    }

    public function products(): void
    {
        $this->requireAdmin();
        $result = $this->products->search(null, '', 'name_asc', 1, 100);
        view('admin/products', ['title' => 'Admin products', 'items' => $result['items']]);
    }

    public function productForm(?int $id = null): void
    {
        $this->requireAdmin();
        $product = $id !== null ? $this->products->find($id) : null;
        if ($id !== null && $product === null) {
            http_response_code(404);
            view('errors/404', ['title' => 'Not found']);
            return;
        }
        view('admin/product_form', [
            'title' => $product ? 'Edit product' : 'New product',
            'product' => $product,
            'categories' => $this->products->categories(),
            'errors' => [],
        ]);
    }

    public function productSave(?int $id = null): void
    {
        $this->requireAdmin();
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $errors = Validator::product($_POST);
        if ($errors !== []) {
            view('admin/product_form', [
                'title' => $id ? 'Edit product' : 'New product',
                'product' => $id !== null ? $this->products->find($id) : null,
                'categories' => $this->products->categories(),
                'errors' => $errors,
            ]);
            return;
        }
        $data = [
            'category_id' => (int) $_POST['category_id'],
            'name' => trim((string) $_POST['name']),
            'brand' => trim((string) ($_POST['brand'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'price' => (float) $_POST['price'],
            'stock' => (int) $_POST['stock'],
            'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
        ];
        if ($id === null) {
            $this->products->create($data);
            flash('success', 'Product created.');
        } else {
            $this->products->update($id, $data);
            flash('success', 'Product updated.');
        }
        redirect('/admin/products');
    }

    public function productDelete(int $id): void
    {
        $this->requireAdmin();
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $this->products->delete($id);
        flash('success', 'Product deleted.');
        redirect('/admin/products');
    }

    public function orders(): void
    {
        $this->requireAdmin();
        view('admin/orders', [
            'title' => 'Admin orders',
            'orders' => $this->orders->allWithCustomer(),
            'statuses' => OrderRepository::STATUSES,
        ]);
    }

    public function orderStatus(int $id): void
    {
        $this->requireAdmin();
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $this->orders->updateStatus($id, (string) ($_POST['status'] ?? ''));
        flash('success', 'Order status updated.');
        redirect('/admin/orders');
    }

    public function users(): void
    {
        $this->requireAdmin();
        view('admin/users', ['title' => 'Admin users', 'users' => $this->users->all()]);
    }

    public function queries(): void
    {
        $this->requireAdmin();
        view('admin/queries', ['title' => 'Admin queries', 'queries' => $this->queries->all()]);
    }

    private function requireAdmin(): void
    {
        if (!is_admin()) {
            http_response_code(403);
            flash('error', 'Admin access required.');
            redirect(current_user() === null ? '/login' : '/');
        }
    }
}
