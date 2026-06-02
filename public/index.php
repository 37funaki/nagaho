<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);


define('ROOT_DIR', dirname(__DIR__));

require ROOT_DIR . '/vendor/autoload.php';

// セッション開始
$sessionConfig = require ROOT_DIR . '/config/app.php';
session_name($sessionConfig['session']['name']);
session_set_cookie_params([
    'lifetime' => $sessionConfig['session']['lifetime'],
    'path'     => $sessionConfig['base_path'] ?: '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$config = $sessionConfig;

// DI
$db     = \App\Helpers\DbFactory::create($config);
$twig   = \App\Helpers\TwigFactory::create($config);

// サイト設定（グローバルTwig変数）
try {
    $_settings = $db->select('settings', ['key', 'value'], [
        'key' => ['site_title', 'site_name', 'site_subtitle', 'site_logo_url'],
    ]) ?: [];
    $_settingsMap = array_column($_settings, 'value', 'key');
    if (!empty($_settingsMap['site_title'])) $twig->addGlobal('site_title', $_settingsMap['site_title']);
    $twig->addGlobal('site_name',     $_settingsMap['site_name']     ?? 'NAGAHO');
    $twig->addGlobal('site_subtitle', $_settingsMap['site_subtitle'] ?? 'Ice Hockey League');
    $twig->addGlobal('site_logo_url', $_settingsMap['site_logo_url'] ?? '');
} catch (\Exception $_e) {
    $twig->addGlobal('site_name',     'NAGAHO');
    $twig->addGlobal('site_subtitle', 'Ice Hockey League');
    $twig->addGlobal('site_logo_url', '');
}

// ナビゲーション（グローバルTwig変数）
try {
    $navRoots = $db->select('navigation', '*', [
        'is_active' => 1,
        'parent_id' => null,
        'location'  => 'header',
        'ORDER'     => ['sort_order' => 'ASC'],
    ]) ?: [];
    foreach ($navRoots as &$_nav) {
        $_nav['children'] = $db->select('navigation', '*', [
            'is_active' => 1,
            'parent_id' => $_nav['id'],
            'ORDER'     => ['sort_order' => 'ASC'],
        ]) ?: [];
    }
    unset($_nav);
    $twig->addGlobal('nav_items', $navRoots);

    $footerNav = $db->select('navigation', '*', [
        'is_active' => 1,
        'parent_id' => null,
        'location'  => 'footer',
        'ORDER'     => ['sort_order' => 'ASC'],
    ]) ?: [];
    $twig->addGlobal('footer_nav_items', $footerNav);
} catch (\Exception $_e) {
    $twig->addGlobal('nav_items', []);
    $twig->addGlobal('footer_nav_items', []);
}

// スポンサー（グローバルTwig変数）
try {
    $_sponsorTiers = $db->select('sponsor_tiers', '*', ['ORDER' => ['sort_order' => 'ASC']]) ?: [];
    $_sponsorList  = $db->select('sponsors', '*', ['is_active' => 1, 'ORDER' => ['tier_id' => 'ASC', 'sort_order' => 'ASC', 'id' => 'ASC']]) ?: [];
    $_sponsorsByTier = [];
    foreach ($_sponsorList as $_s) {
        $_sponsorsByTier[(int)$_s['tier_id']][] = $_s;
    }
    $twig->addGlobal('sponsor_tiers',    $_sponsorTiers);
    $twig->addGlobal('sponsors_by_tier', $_sponsorsByTier);
} catch (\Exception $_e) {
    $twig->addGlobal('sponsor_tiers',    []);
    $twig->addGlobal('sponsors_by_tier', []);
}

// フッター「NAGAHO TOOLS」バナー（グローバルTwig変数）
try {
    $_footerBanners = $db->select('footer_banners', '*', [
        'is_active' => 1,
        'ORDER'     => ['slot' => 'ASC'],
    ]) ?: [];
    $twig->addGlobal('footer_banners', $_footerBanners);
} catch (\Exception $_e) {
    $twig->addGlobal('footer_banners', []);
}

// ルーター
$router = new \Bramus\Router\Router();
$router->setBasePath($config['base_path']);

// エラーハンドリング
if ($config['debug']) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// ======== 公開ルート ========

$router->get('/', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\TopController($db, $twig, $config,
        new \App\Services\StandingsService($db),
        new \App\Services\RankingService($db)
    ))->index();
});

$router->get('/standings', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\StandingsController($db, $twig, $config,
        new \App\Services\StandingsService($db)
    ))->index();
});

$router->get('/results', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\ResultsController($db, $twig, $config))->index();
});

$router->get('/results/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Public\ResultsController($db, $twig, $config))->detail((int)$id);
});

$router->get('/teams', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\TeamPublicController($db, $twig, $config,
        new \App\Services\RankingService($db)
    ))->index();
});

$router->get('/teams/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Public\TeamPublicController($db, $twig, $config,
        new \App\Services\RankingService($db)
    ))->detail((int)$id);
});

$router->get('/players', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\PlayerPublicController($db, $twig, $config,
        new \App\Services\RankingService($db)
    ))->index();
});

$router->get('/players/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Public\PlayerPublicController($db, $twig, $config,
        new \App\Services\RankingService($db)
    ))->detail((int)$id);
});

$router->get('/ranking', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\RankingController($db, $twig, $config,
        new \App\Services\RankingService($db)
    ))->index();
});

// ======== お知らせ ========
$router->get('/news', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\NewsController($db, $twig, $config))->index();
});
$router->get('/news/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Public\NewsController($db, $twig, $config))->detail((int)$id);
});

// ======== マガジン ========
$router->get('/magazine', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\MagazineController($db, $twig, $config))->index();
});
$router->get('/magazine/([a-z0-9\-]+)', function (string $slug) use ($db, $twig, $config) {
    (new \App\Controllers\Public\MagazineController($db, $twig, $config))->detail($slug);
});

// ======== 大会情報 ========
$router->get('/tournaments', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\TournamentController($db, $twig, $config))->index();
});
$router->get('/tournaments/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Public\TournamentController($db, $twig, $config))->detail((int)$id);
});

// ======== HISTORY ========
$router->get('/history', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\HistoryController($db, $twig, $config))->index();
});

// ======== ARCHIVES ========
$router->get('/archives', function () use ($db, $twig, $config) {
    (new \App\Controllers\Public\ArchiveController($db, $twig, $config))->index();
});

// ======== メディア向けページ ========
$router->get('/media', function () use ($twig) {
    echo $twig->render('public/media.twig');
});

// ======== 固定ページ（スラッグルート・最後に定義） ========
$router->get('/([a-z0-9\-]+)', function (string $slug) use ($db, $twig, $config) {
    (new \App\Controllers\Public\PageController($db, $twig, $config))->show($slug);
});

$router->set404(function () use ($twig) {
    http_response_code(404);
    echo $twig->render('public/404.twig', []);
});

$router->run();
