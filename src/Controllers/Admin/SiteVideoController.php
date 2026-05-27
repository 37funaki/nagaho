<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class SiteVideoController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
    }

    public function index(): void
    {
        $this->requireEditor();

        $videos = $this->db->select('site_videos', '*', [
            'ORDER' => ['sort_order' => 'ASC', 'id' => 'ASC'],
        ]) ?: [];

        echo $this->twig->render('admin/site_videos/index.twig', [
            'videos' => $videos,
            'flash'  => $this->getFlash(),
        ]);
    }

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $url   = trim($_POST['youtube_url'] ?? '');
        $title = trim($_POST['title'] ?? '');

        if (!$url) {
            $_SESSION['flash']['error'] = 'YouTube URL を入力してください。';
            header('Location: ' . $this->config['base_path'] . '/admin/site-videos');
            exit;
        }

        $max = $this->db->max('site_videos', 'sort_order') ?? 0;

        $this->db->insert('site_videos', [
            'title'       => $title ?: null,
            'youtube_url' => $url,
            'sort_order'  => (int)$max + 1,
            'is_active'   => 1,
        ]);

        $_SESSION['flash']['success'] = '動画を追加しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/site-videos');
        exit;
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $method = strtoupper($_POST['_method'] ?? '');

        if ($method === 'DELETE') {
            $this->db->delete('site_videos', ['id' => $id]);
            $_SESSION['flash']['success'] = '動画を削除しました。';
            header('Location: ' . $this->config['base_path'] . '/admin/site-videos');
            exit;
        }

        // PATCH: toggle active / update title
        $title     = trim($_POST['title'] ?? '');
        $isActive  = !empty($_POST['is_active']) ? 1 : 0;
        $url       = trim($_POST['youtube_url'] ?? '');

        $data = ['is_active' => $isActive];
        if ($title !== '') $data['title'] = $title;
        if ($url !== '')   $data['youtube_url'] = $url;

        $this->db->update('site_videos', $data, ['id' => $id]);

        $_SESSION['flash']['success'] = '保存しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/site-videos');
        exit;
    }

    public function reorder(): void
    {
        $this->requireEditor();

        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf_token'] ?? '');
        if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF']);
            exit;
        }

        $ids = json_decode(file_get_contents('php://input'), true)['ids'] ?? [];
        foreach ($ids as $order => $id) {
            $this->db->update('site_videos', ['sort_order' => $order + 1], ['id' => (int)$id]);
        }

        echo json_encode(['ok' => true]);
        exit;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
