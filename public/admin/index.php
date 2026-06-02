<?php

declare(strict_types=1);

define('ROOT_DIR', dirname(__DIR__, 2));

require ROOT_DIR . '/vendor/autoload.php';

// セッション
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

if ($config['debug']) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

$db     = \App\Helpers\DbFactory::create($config);
$twig   = \App\Helpers\TwigFactory::create($config);

// 管理画面用Twig変数追加
$twig->addGlobal('admin_base', $config['base_path'] . '/admin');

// サイト設定（グローバルTwig変数）
try {
    $_settings = $db->select('settings', ['key', 'value'], [
        'key' => ['site_title', 'site_name', 'site_logo_url'],
    ]) ?: [];
    $_settingsMap = array_column($_settings, 'value', 'key');
    if (!empty($_settingsMap['site_title'])) $twig->addGlobal('site_title', $_settingsMap['site_title']);
    $twig->addGlobal('site_name',     $_settingsMap['site_name']     ?? 'NAGAHO');
    $twig->addGlobal('site_logo_url', $_settingsMap['site_logo_url'] ?? '');
} catch (\Exception $_e) {
    $twig->addGlobal('site_name',     'NAGAHO');
    $twig->addGlobal('site_logo_url', '');
}

$router = new \Bramus\Router\Router();
$router->setBasePath($config['base_path'] . '/admin');

// ======== 認証 ========
$router->get('/login',  function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AuthController($db, $twig, $config))->loginForm();
});
$router->post('/login', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AuthController($db, $twig, $config))->login();
});
$router->get('/logout', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AuthController($db, $twig, $config))->logout();
});

// ======== ダッシュボード ========
$router->get('/',          function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\DashboardController($db, $twig, $config))->index();
});
$router->get('/dashboard', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\DashboardController($db, $twig, $config))->index();
});

// ======== シーズン管理 ========
$router->get('/seasons',           function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SeasonController($db, $twig, $config))->index();
});
$router->get('/seasons/create',    function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SeasonController($db, $twig, $config))->create();
});
$router->post('/seasons',          function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SeasonController($db, $twig, $config))->store();
});
$router->get('/seasons/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SeasonController($db, $twig, $config))->edit((int)$id);
});
$router->post('/seasons/(\d+)',    function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\SeasonController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== チーム管理 ========
$router->get('/teams',             function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->index();
});
$router->get('/teams/create',      function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->create();
});
$router->post('/teams',            function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->store();
});
$router->get('/teams/(\d+)/edit',  function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->edit((int)$id);
});
$router->post('/teams/(\d+)',      function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\TeamController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});
$router->post('/teams/(\d+)/players', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->storePlayer((int)$id);
});
$router->post('/teams/(\d+)/players/(\d+)', function (string $teamId, string $playerId) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'DELETE');
    $ctrl = new \App\Controllers\Admin\TeamController($db, $twig, $config);
    if ($method === 'TRANSFER') {
        $ctrl->transferPlayer((int)$teamId, (int)$playerId);
    } else {
        $ctrl->destroyPlayer((int)$teamId, (int)$playerId);
    }
});
$router->post('/teams/(\d+)/videos', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->saveVideos((int)$id);
});
$router->post('/teams/(\d+)/photos', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->addPhoto((int)$id);
});
$router->post('/teams/(\d+)/photos/(\d+)', function (string $teamId, string $photoId) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TeamController($db, $twig, $config))->destroyPhoto((int)$teamId, (int)$photoId);
});

// ======== 選手管理 ========
$router->get('/players',            function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerController($db, $twig, $config))->index();
});
$router->get('/players/export',          function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerImportController($db, $twig, $config))->export();
});
$router->get('/players/import',          function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerImportController($db, $twig, $config))->index();
});
$router->get('/players/import/template', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerImportController($db, $twig, $config))->template();
});
$router->post('/players/import/upload',  function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerImportController($db, $twig, $config))->upload();
});
$router->post('/players/import/confirm', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerImportController($db, $twig, $config))->confirm();
});
$router->get('/players/create',     function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerController($db, $twig, $config))->create();
});
$router->post('/players',           function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerController($db, $twig, $config))->store();
});
$router->get('/players/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PlayerController($db, $twig, $config))->edit((int)$id);
});
$router->post('/players/(\d+)',     function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\PlayerController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== 試合管理 ========
$router->get('/matches',            function () use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->index();
});
$router->get('/matches/create',     function () use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->create();
});
$router->post('/matches',           function () use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->store();
});
$router->post('/matches/copy-from-date', function () use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->copyFromDate();
});
$router->get('/matches/export/(\d+)', function (string $seasonId) use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->export((int)$seasonId);
});
$router->post('/matches/import', function () use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->importProcess();
});
$router->get('/matches/players-for-team', function () use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->playersForTeam();
});
$router->get('/matches/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->edit((int)$id);
});
$router->post('/matches/(\d+)',     function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});
$router->get('/matches/(\d+)/result',  function (string $id) use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->resultForm((int)$id);
});
$router->post('/matches/(\d+)/result', function (string $id) use ($db, $twig, $config) {
    $ctrl = new \App\Controllers\Admin\MatchController($db, $twig, $config, new \App\Services\ValidationService($db));
    $ctrl->saveResult((int)$id);
});

// ======== お知らせカテゴリ管理 ========
$router->get('/announcement-categories', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementCategoryController($db, $twig, $config))->index();
});
$router->get('/announcement-categories/create', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementCategoryController($db, $twig, $config))->create();
});
$router->post('/announcement-categories', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementCategoryController($db, $twig, $config))->store();
});
$router->get('/announcement-categories/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementCategoryController($db, $twig, $config))->edit((int)$id);
});
$router->post('/announcement-categories/(\d+)', function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\AnnouncementCategoryController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== お知らせ管理 ========
$router->get('/announcements', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementController($db, $twig, $config))->index();
});
$router->get('/announcements/create', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementController($db, $twig, $config))->create();
});
$router->post('/announcements', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementController($db, $twig, $config))->store();
});
$router->get('/announcements/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\AnnouncementController($db, $twig, $config))->edit((int)$id);
});
$router->post('/announcements/(\d+)', function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\AnnouncementController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== マガジンカテゴリ管理 ========
$router->get('/article-categories', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleCategoryController($db, $twig, $config))->index();
});
$router->get('/article-categories/create', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleCategoryController($db, $twig, $config))->create();
});
$router->post('/article-categories', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleCategoryController($db, $twig, $config))->store();
});
$router->get('/article-categories/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleCategoryController($db, $twig, $config))->edit((int)$id);
});
$router->post('/article-categories/(\d+)', function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\ArticleCategoryController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== マガジン（記事）管理 ========
$router->get('/articles', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleController($db, $twig, $config))->index();
});
$router->get('/articles/create', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleController($db, $twig, $config))->create();
});
$router->post('/articles', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleController($db, $twig, $config))->store();
});
$router->get('/articles/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\ArticleController($db, $twig, $config))->edit((int)$id);
});
$router->post('/articles/(\d+)', function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\ArticleController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== 固定ページ管理 ========
$router->get('/pages',                      function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PagesController($db, $twig, $config))->index();
});
$router->get('/pages/create',               function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PagesController($db, $twig, $config))->templateSelect();
});
$router->get('/pages/new',                  function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PagesController($db, $twig, $config))->createForm();
});
$router->post('/pages',                     function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PagesController($db, $twig, $config))->store();
});
$router->get('/pages/(\d+)/edit',           function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PagesController($db, $twig, $config))->edit((int)$id);
});
$router->post('/pages/reorder',             function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\PagesController($db, $twig, $config))->reorder();
});
$router->post('/pages/(\d+)',               function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\PagesController($db, $twig, $config);
    match ($method) {
        'DELETE'    => $ctrl->destroy((int)$id),
        'DUPLICATE' => $ctrl->duplicate((int)$id),
        default     => $ctrl->update((int)$id),
    };
});

// ======== トップページ FV 設定 ========
$router->get('/hero',                    function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HeroController($db, $twig, $config))->index();
});
$router->post('/hero/slides',            function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HeroController($db, $twig, $config))->storeSlide();
});
$router->post('/hero/slides/reorder',    function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HeroController($db, $twig, $config))->reorderSlides();
});
$router->post('/hero/slides/(\d+)',      function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HeroController($db, $twig, $config))->updateSlide((int)$id);
});
$router->post('/hero/settings',          function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HeroController($db, $twig, $config))->updateSettings();
});

// ======== おすすめ動画管理 ========
$router->get('/site-videos', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SiteVideoController($db, $twig, $config))->index();
});
$router->post('/site-videos', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SiteVideoController($db, $twig, $config))->store();
});
$router->post('/site-videos/reorder', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SiteVideoController($db, $twig, $config))->reorder();
});
$router->post('/site-videos/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SiteVideoController($db, $twig, $config))->update((int)$id);
});

// ======== おすすめコンテンツ（バナー）管理 ========
$router->get('/top-banners', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TopBannerController($db, $twig, $config))->index();
});
$router->post('/top-banners/slot/([1-4])', function (string $slot) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TopBannerController($db, $twig, $config))->updateSlot((int)$slot);
});

// ======== フッターツール（NAGAHO TOOLS）バナー管理 ========
$router->get('/footer-banners', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\FooterBannerController($db, $twig, $config))->index();
});
$router->post('/footer-banners/slot/([1-2])', function (string $slot) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\FooterBannerController($db, $twig, $config))->updateSlot((int)$slot);
});

// ======== スポンサー管理 ========
$router->get('/sponsors', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SponsorController($db, $twig, $config))->index();
});
$router->post('/sponsors', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SponsorController($db, $twig, $config))->store();
});
$router->post('/sponsors/reorder', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SponsorController($db, $twig, $config))->reorder();
});
$router->post('/sponsors/tiers/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SponsorController($db, $twig, $config))->updateTier((int)$id);
});
$router->post('/sponsors/(\d+)', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SponsorController($db, $twig, $config))->update((int)$id);
});

// ======== ナビゲーション管理 ========
$router->get('/navigation',          function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\NavigationController($db, $twig, $config))->index();
});
$router->post('/navigation',         function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\NavigationController($db, $twig, $config))->store();
});
$router->post('/navigation/reorder', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\NavigationController($db, $twig, $config))->reorder();
});
$router->post('/navigation/(\d+)',   function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\NavigationController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== 大会情報管理 ========
$router->get('/tournaments', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TournamentController($db, $twig, $config))->index();
});
$router->get('/tournaments/create', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TournamentController($db, $twig, $config))->create();
});
$router->post('/tournaments', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TournamentController($db, $twig, $config))->store();
});
$router->get('/tournaments/(\d+)/edit', function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\TournamentController($db, $twig, $config))->edit((int)$id);
});
$router->post('/tournaments/(\d+)', function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\TournamentController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

// ======== HISTORY管理 ========
$router->get('/history',              function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HistoryController($db, $twig, $config))->index();
});
$router->get('/history/create',       function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HistoryController($db, $twig, $config))->create();
});
$router->post('/history',             function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HistoryController($db, $twig, $config))->store();
});
$router->post('/history/reorder',     function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HistoryController($db, $twig, $config))->reorder();
});
$router->get('/history/(\d+)/edit',   function (string $id) use ($db, $twig, $config) {
    (new \App\Controllers\Admin\HistoryController($db, $twig, $config))->edit((int)$id);
});
$router->post('/history/(\d+)',       function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\HistoryController($db, $twig, $config);
    match ($method) {
        'DELETE'    => $ctrl->destroy((int)$id),
        'DUPLICATE' => $ctrl->duplicate((int)$id),
        default     => $ctrl->update((int)$id),
    };
});

// ======== サイト設定 ========
$router->get('/site-settings',  function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SiteSettingsController($db, $twig, $config))->index();
});
$router->post('/site-settings', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\SiteSettingsController($db, $twig, $config))->update();
});

// ======== リーグ情報設定 ========
$router->get('/league-info',  function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\LeagueInfoController($db, $twig, $config))->index();
});
$router->post('/league-info', function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\LeagueInfoController($db, $twig, $config))->update();
});

// ======== メディアライブラリ ========
$router->get('/media',            function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\MediaController($db, $twig, $config))->index();
});
$router->post('/media/upload',    function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\MediaController($db, $twig, $config))->upload();
});
$router->get('/media/api',        function () use ($db, $twig, $config) {
    (new \App\Controllers\Admin\MediaController($db, $twig, $config))->apiList();
});
$router->post('/media/(\d+)',     function (string $id) use ($db, $twig, $config) {
    $method = strtoupper($_POST['_method'] ?? 'POST');
    $ctrl   = new \App\Controllers\Admin\MediaController($db, $twig, $config);
    if ($method === 'DELETE') { $ctrl->destroy((int)$id); } else { $ctrl->update((int)$id); }
});

$router->set404(function () use ($twig) {
    http_response_code(404);
    echo $twig->render('admin/404.twig', []);
});

$router->run();
