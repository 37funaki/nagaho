<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class AnnouncementController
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
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $announcements = $this->db->select('announcements', [
            '[>]announcement_categories' => ['category_id' => 'id'],
        ], [
            'announcements.id',
            'announcements.title',
            'announcements.is_important',
            'announcements.is_ticker',
            'announcements.status',
            'announcements.published_at',
            'announcement_categories.name(category_name)',
        ], [
            'ORDER' => ['announcements.published_at' => 'DESC', 'announcements.created_at' => 'DESC'],
        ]);

        echo $this->twig->render('admin/announcements/index.twig', [
            'announcements' => $announcements,
            'flash'         => $this->flash(),
        ]);
    }

    public function create(): void
    {
        $this->requireEditor();
        $cats = $this->db->select('announcement_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
        echo $this->twig->render('admin/announcements/form.twig', [
            'announcement' => null,
            'categories'   => $cats,
            'errors'       => [],
        ]);
    }

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $cats = $this->db->select('announcement_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
            echo $this->twig->render('admin/announcements/form.twig', [
                'announcement' => $data, 'categories' => $cats, 'errors' => $errors,
            ]);
            return;
        }

        $eyecatch = $this->handleUpload('eyecatch', 'announcements')
                 ?? (trim($_POST['eyecatch_url'] ?? '') ?: null);

        $this->db->insert('announcements', [
            'category_id'  => $data['category_id'] ?: null,
            'title'        => $data['title'],
            'body'         => $data['body'],
            'body_delta'   => $data['body_delta'] ?: null,
            'eyecatch_url' => $eyecatch,
            'is_important' => $data['is_important'],
            'is_ticker'    => $data['is_ticker'],
            'ticker_text'  => $data['ticker_text'] ?: null,
            'status'       => $data['status'],
            'published_at' => $data['status'] === 'published' ? ($data['published_at'] ?: date('Y-m-d H:i:s')) : null,
        ]);

        $_SESSION['flash']['success'] = 'お知らせを登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/announcements');
        exit;
    }

    public function edit(int $id): void
    {
        $this->requireEditor();
        $item = $this->findOrFail($id);
        $cats = $this->db->select('announcement_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
        echo $this->twig->render('admin/announcements/form.twig', [
            'announcement' => $item, 'categories' => $cats, 'errors' => [],
        ]);
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $old    = $this->findOrFail($id);
        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $cats = $this->db->select('announcement_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
            $data['id'] = $id;
            echo $this->twig->render('admin/announcements/form.twig', [
                'announcement' => $data, 'categories' => $cats, 'errors' => $errors,
            ]);
            return;
        }

        $eyecatch = $this->handleUpload('eyecatch', 'announcements')
                 ?? (trim($_POST['eyecatch_url'] ?? '') ?: $old['eyecatch_url']);

        $wasPublished = $old['status'] === 'published';
        $nowPublished = $data['status'] === 'published';

        $this->db->update('announcements', [
            'category_id'  => $data['category_id'] ?: null,
            'title'        => $data['title'],
            'body'         => $data['body'],
            'body_delta'   => $data['body_delta'] ?: null,
            'eyecatch_url' => $eyecatch,
            'is_important' => $data['is_important'],
            'is_ticker'    => $data['is_ticker'],
            'ticker_text'  => $data['ticker_text'] ?: null,
            'status'       => $data['status'],
            'published_at' => $nowPublished ? ($old['published_at'] ?? ($data['published_at'] ?: date('Y-m-d H:i:s'))) : null,
        ], ['id' => $id]);

        $_SESSION['flash']['success'] = 'お知らせを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/announcements');
        exit;
    }

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);
        $this->db->delete('announcements', ['id' => $id]);
        $_SESSION['flash']['success'] = 'お知らせを削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/announcements');
        exit;
    }

    private function validate(array $d): array
    {
        $e = [];
        if (empty($d['title'])) $e['title'] = 'タイトルは必須です。';
        return $e;
    }

    private function sanitize(array $p): array
    {
        return [
            'category_id'  => (int)($p['category_id'] ?? 0),
            'title'        => trim($p['title'] ?? ''),
            'body'         => $p['body'] ?? '',
            'body_delta'   => $p['body_delta'] ?? '',
            'is_important' => isset($p['is_important']) ? 1 : 0,
            'is_ticker'    => isset($p['is_ticker'])    ? 1 : 0,
            'ticker_text'  => trim($p['ticker_text'] ?? ''),
            'status'       => in_array($p['status'] ?? '', ['draft', 'published']) ? $p['status'] : 'draft',
            'published_at' => trim($p['published_at'] ?? ''),
        ];
    }

    private function handleUpload(string $field, string $subdir): ?string
    {
        if (empty($_FILES[$field]['name'])) return null;
        $file = $_FILES[$field];
        $dir  = $this->config['paths']['uploads'] . '/' . $subdir . '/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        if (!in_array($mime, $this->config['upload']['allowed_types'], true)) return null;
        if ($file['size'] > $this->config['upload']['max_size']) return null;
        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $name = $subdir . '_' . uniqid() . '.' . $ext;
        if (move_uploaded_file($file['tmp_name'], $dir . $name)) {
            return 'uploads/' . $subdir . '/' . $name;
        }
        return null;
    }

    private function findOrFail(int $id): array
    {
        $r = $this->db->get('announcements', '*', ['id' => $id]);
        if (!$r) { http_response_code(404); echo '見つかりません。'; exit; }
        return $r;
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
