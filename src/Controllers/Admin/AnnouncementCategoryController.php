<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class AnnouncementCategoryController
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
        $cats = $this->db->select('announcement_categories', '*', ['ORDER' => ['sort_order' => 'ASC', 'id' => 'ASC']]);
        echo $this->twig->render('admin/announcement_categories/index.twig', [
            'categories' => $cats,
            'flash'      => $this->flash(),
        ]);
    }

    public function create(): void
    {
        $this->requireEditor();
        echo $this->twig->render('admin/announcement_categories/form.twig', ['cat' => null, 'errors' => []]);
    }

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $data = $this->sanitize($_POST);
        $errors = $this->validate($data);
        if ($errors) {
            echo $this->twig->render('admin/announcement_categories/form.twig', ['cat' => $data, 'errors' => $errors]);
            return;
        }
        $this->db->insert('announcement_categories', $data);
        $_SESSION['flash']['success'] = 'カテゴリを登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/announcement-categories');
        exit;
    }

    public function edit(int $id): void
    {
        $this->requireEditor();
        $cat = $this->findOrFail($id);
        echo $this->twig->render('admin/announcement_categories/form.twig', ['cat' => $cat, 'errors' => []]);
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);
        $data = $this->sanitize($_POST);
        $errors = $this->validate($data, $id);
        if ($errors) {
            $data['id'] = $id;
            echo $this->twig->render('admin/announcement_categories/form.twig', ['cat' => $data, 'errors' => $errors]);
            return;
        }
        $this->db->update('announcement_categories', $data, ['id' => $id]);
        $_SESSION['flash']['success'] = 'カテゴリを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/announcement-categories');
        exit;
    }

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);
        $this->db->update('announcements', ['category_id' => null], ['category_id' => $id]);
        $this->db->delete('announcement_categories', ['id' => $id]);
        $_SESSION['flash']['success'] = 'カテゴリを削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/announcement-categories');
        exit;
    }

    private function validate(array $d, ?int $excludeId = null): array
    {
        $e = [];
        if (empty($d['name'])) $e['name'] = '名前は必須です。';
        if (empty($d['slug'])) $e['slug'] = 'スラッグは必須です。';
        if (!empty($d['slug'])) {
            $cond = ['slug' => $d['slug']];
            if ($excludeId) $cond['id[!]'] = $excludeId;
            if ($this->db->has('announcement_categories', $cond)) $e['slug'] = 'このスラッグはすでに使用されています。';
        }
        return $e;
    }

    private function sanitize(array $p): array
    {
        return [
            'name'       => trim($p['name'] ?? ''),
            'slug'       => trim(strtolower($p['slug'] ?? '')),
            'sort_order' => (int)($p['sort_order'] ?? 0),
        ];
    }

    private function findOrFail(int $id): array
    {
        $r = $this->db->get('announcement_categories', '*', ['id' => $id]);
        if (!$r) { http_response_code(404); echo '見つかりません。'; exit; }
        return $r;
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
