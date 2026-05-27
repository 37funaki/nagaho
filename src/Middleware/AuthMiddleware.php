<?php

declare(strict_types=1);

namespace App\Middleware;

class AuthMiddleware
{
    public static function requireLogin(string $loginUrl): void
    {
        if (empty($_SESSION['auth_user'])) {
            $_SESSION['flash']['error'] = 'ログインが必要です。';
            header('Location: ' . $loginUrl);
            exit;
        }
    }

    public static function requireRole(array $roles, string $loginUrl): void
    {
        self::requireLogin($loginUrl);

        $user = $_SESSION['auth_user'];
        if (!in_array($user['role'], $roles, true)) {
            http_response_code(403);
            echo '権限がありません。';
            exit;
        }
    }

    public static function verifyCsrf(): void
    {
        $token = $_POST['_csrf_token'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            echo 'セキュリティトークンが無効です。';
            exit;
        }
    }

    public static function isLoggedIn(): bool
    {
        return !empty($_SESSION['auth_user']);
    }

    public static function currentUser(): ?array
    {
        return $_SESSION['auth_user'] ?? null;
    }

    public static function hasRole(string ...$roles): bool
    {
        $user = self::currentUser();
        if (!$user) return false;
        return in_array($user['role'], $roles, true);
    }
}
