<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class AuthController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function loginForm(): void
    {
        if (AuthMiddleware::isLoggedIn()) {
            header('Location: ' . $this->config['base_path'] . '/admin/dashboard');
            exit;
        }
        echo $this->twig->render('admin/login.twig', [
            'error' => $_SESSION['flash']['error'] ?? null,
        ]);
        unset($_SESSION['flash']['error']);
    }

    public function login(): void
    {
        AuthMiddleware::verifyCsrf();

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $this->redirectWithError('ユーザー名とパスワードを入力してください。');
            return;
        }

        $user = $this->db->get('users', '*', [
            'username'  => $username,
            'is_active' => 1,
        ]);

        if (!$user || !password_verify($password, $user['password'])) {
            $this->redirectWithError('ユーザー名またはパスワードが正しくありません。');
            return;
        }

        // セッション固定化防止
        session_regenerate_id(true);

        $_SESSION['auth_user'] = [
            'id'           => $user['id'],
            'username'     => $user['username'],
            'display_name' => $user['display_name'],
            'role'         => $user['role'],
        ];

        $this->db->update('users', ['last_login' => date('Y-m-d H:i:s')], ['id' => $user['id']]);

        header('Location: ' . $this->config['base_path'] . '/admin/dashboard');
        exit;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        session_destroy();
        header('Location: ' . $this->config['base_path'] . '/admin/login');
        exit;
    }

    private function redirectWithError(string $message): void
    {
        $_SESSION['flash']['error'] = $message;
        header('Location: ' . $this->config['base_path'] . '/admin/login');
        exit;
    }
}
