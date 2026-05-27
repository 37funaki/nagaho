<?php

declare(strict_types=1);

use Dotenv\Dotenv;

// .env 読み込み
$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

// 必須変数チェック
$dotenv->required(['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'BASE_PATH']);

return [
    'env'      => $_ENV['APP_ENV'] ?? 'production',
    'debug'    => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'url'      => rtrim($_ENV['APP_URL'] ?? '', '/'),
    'base_path'=> rtrim($_ENV['BASE_PATH'] ?? '', '/'),

    'db' => [
        'host'    => $_ENV['DB_HOST'],
        'port'    => (int)($_ENV['DB_PORT'] ?? 3306),
        'database'=> $_ENV['DB_NAME'],
        'username'=> $_ENV['DB_USER'],
        'password'=> $_ENV['DB_PASS'],
        'charset' => $_ENV['DB_CHARSET'] ?? 'utf8mb4',
    ],

    'session' => [
        'name'     => $_ENV['SESSION_NAME'] ?? 'nagaho_session',
        'lifetime' => (int)($_ENV['SESSION_LIFETIME'] ?? 7200),
    ],

    'upload' => [
        'max_size'     => (int)($_ENV['UPLOAD_MAX_SIZE'] ?? 5242880),
        'allowed_types'=> explode(',', $_ENV['UPLOAD_ALLOWED_TYPES'] ?? 'image/jpeg,image/png,image/gif,image/webp'),
        'dir'          => dirname(__DIR__) . '/public/uploads/',
    ],

    'media' => [
        'max_size'      => (int)($_ENV['MEDIA_MAX_SIZE'] ?? 10485760),  // 10MB
        'allowed_mimes' => [
            'image/jpeg', 'image/png', 'image/gif', 'image/webp',
            'application/pdf',
            'application/zip', 'application/x-zip-compressed', 'application/x-zip',
            'video/mp4', 'video/webm',
        ],
        'allowed_exts'  => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'zip', 'mp4', 'webm'],
        'thumb_size'    => 300,
    ],

    'ranking' => [
        'ps_min_attempts'    => (int)($_ENV['PS_MIN_ATTEMPTS'] ?? 2),
        'ladies_limit'       => (int)($_ENV['LADIES_RANKING_LIMIT'] ?? 3),
    ],

    'ticker' => [
        'duration'       => (int)($_ENV['TICKER_DURATION']        ?? 24),  // seconds
        'pause_on_hover' => filter_var($_ENV['TICKER_PAUSE_ON_HOVER'] ?? true, FILTER_VALIDATE_BOOLEAN),
        'max_items'      => (int)($_ENV['TICKER_MAX_ITEMS']        ?? 5),
    ],

    'magazine' => [
        'per_page' => (int)($_ENV['MAGAZINE_PER_PAGE'] ?? 12),
    ],

    'news' => [
        'per_page'        => (int)($_ENV['NEWS_PER_PAGE']        ?? 20),
        'important_limit' => (int)($_ENV['NEWS_IMPORTANT_LIMIT'] ?? 3),
    ],

    'paths' => [
        'root'      => dirname(__DIR__),
        'templates' => dirname(__DIR__) . '/templates',
        'cache'     => dirname(__DIR__) . '/var/cache/twig',
        'uploads'   => dirname(__DIR__) . '/public/uploads',
    ],

    'seo' => [
        'publisher' => $_ENV['SEO_PUBLISHER'] ?? '秋田県ながぐつアイスホッケー連盟',
    ],

    'reserved_slugs' => [
        'admin', 'api', 'magazine', 'news', 'ranking',
        'standings', 'teams', 'players', 'matches', 'uploads',
        'assets', 'login', 'logout', 'results', 'media',
    ],
];
