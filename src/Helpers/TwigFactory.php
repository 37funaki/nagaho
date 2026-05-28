<?php

declare(strict_types=1);

namespace App\Helpers;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class TwigFactory
{
    public static function create(array $config): Environment
    {
        $loader = new FilesystemLoader($config['paths']['templates']);

        $debug = $config['debug'] ?? false;

        $twig = new Environment($loader, [
            'cache'       => $debug ? false : $config['paths']['cache'],
            'debug'       => $debug,
            'auto_reload' => true,
        ]);

        // グローバル変数
        $twig->addGlobal('base_path', $config['base_path']);
        $twig->addGlobal('app_url',   $config['url']);
        $twig->addGlobal('site_title', '秋田県ながぐつアイスホッケー連盟'); // DB値で上書き可能なデフォルト

        // SEO: canonical URL / site URL（動的生成）
        $scheme      = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host        = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $requestPath = strtok($_SERVER['REQUEST_URI'] ?? '/', '?'); // クエリストリング除去
        $appUrl      = rtrim($config['url'] ?? '', '/');
        // site_url = スキーム+ホスト+ポートのみ（base_path を含まない）
        if ($appUrl) {
            $parsed  = parse_url($appUrl);
            $siteUrl = $parsed['scheme'] . '://' . $parsed['host']
                . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        } else {
            $siteUrl = $scheme . '://' . $host;
        }
        $twig->addGlobal('site_url',      $siteUrl);
        $twig->addGlobal('canonical_url', $siteUrl . $requestPath);

        // url() ヘルパー関数
        $basePath = $config['base_path'];
        $twig->addFunction(new TwigFunction('url', function (string $path = '') use ($basePath): string {
            return rtrim($basePath, '/') . '/' . ltrim($path, '/');
        }));

        // asset() ヘルパー関数
        $twig->addFunction(new TwigFunction('asset', function (string $path = '') use ($basePath): string {
            return rtrim($basePath, '/') . '/assets/' . ltrim($path, '/');
        }));

        // youtube_embed() — YouTube URL を embed URL に変換
        $twig->addFunction(new TwigFunction('youtube_embed', function (string $url): string {
            return \App\Helpers\YouTubeHelper::embedUrl($url);
        }));

        // session flash
        $twig->addFunction(new TwigFunction('flash', function (string $key): mixed {
            $value = $_SESSION['flash'][$key] ?? null;
            unset($_SESSION['flash'][$key]);
            return $value;
        }));

        // csrf token
        $twig->addFunction(new TwigFunction('csrf_token', function (): string {
            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            return $_SESSION['csrf_token'];
        }));

        // csrf input (hidden field)
        $twig->addFunction(new TwigFunction('csrf_field', function (): string {
            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES) . '">';
        }, ['is_safe' => ['html']]));

        // auth user
        $twig->addFunction(new TwigFunction('auth_user', function (): ?array {
            return $_SESSION['auth_user'] ?? null;
        }));

        // has role
        $twig->addFunction(new TwigFunction('has_role', function (string ...$roles): bool {
            $user = $_SESSION['auth_user'] ?? null;
            if (!$user) return false;
            return in_array($user['role'], $roles, true);
        }));

        return $twig;
    }
}
