<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\UserRepository;
use App\Security\Csrf;
use App\Services\Validator;

final class AuthController
{
    public function __construct(private UserRepository $users) {}

    public function registerForm(): void
    {
        view('register', ['title' => 'Create account — E-Shop Portal', 'errors' => []]);
    }

    public function register(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $errors = Validator::registration($_POST);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if ($errors === [] && $this->users->findByEmail($email) !== null) {
            $errors['email'] = 'An account with this email already exists.';
        }
        if ($errors !== []) {
            view('register', ['title' => 'Create account — E-Shop Portal', 'errors' => $errors]);
            return;
        }
        $id = $this->users->create(
            trim((string) $_POST['name']),
            $email,
            password_hash((string) $_POST['password'], PASSWORD_DEFAULT),
            preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? '')) ?: ''
        );
        $this->signIn(['id' => $id, 'name' => trim((string) $_POST['name']), 'email' => $email, 'role' => 'customer']);
        flash('success', 'Welcome to E-Shop Portal!');
        redirect('/');
    }

    public function loginForm(): void
    {
        view('login', ['title' => 'Sign in — E-Shop Portal', 'errors' => []]);
    }

    public function login(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $user = $this->users->findByEmail($email);
        if ($user === null || !password_verify((string) ($_POST['password'] ?? ''), (string) $user['password_hash'])) {
            view('login', [
                'title' => 'Sign in — E-Shop Portal',
                'errors' => ['email' => 'Invalid email or password.'],
            ]);
            return;
        }
        $this->signIn($user);
        flash('success', 'Welcome back, ' . $user['name'] . '!');
        redirect($user['role'] === 'admin' ? '/admin' : '/');
    }

    public function logout(): void
    {
        Csrf::assertValid($_POST['_csrf'] ?? null);
        $_SESSION = [];
        session_destroy();
        redirect('/');
    }

    private function signIn(array $user): void
    {
        session_regenerate_id(true);
        // Points belong to an account; never carry a redemption
        // selection across a sign-in.
        unset($_SESSION['loyalty_points']);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
    }
}
