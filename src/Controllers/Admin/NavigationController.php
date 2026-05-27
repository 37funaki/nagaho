<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class NavigationController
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

    private function pickLocation(): string
    {
        $loc = $_GET['location'] ?? $_POST['location'] ?? 'header';
        return $loc === 'footer' ? 'footer' : 'header';
    }

    public function index(): void
    {
        $this->requireEditor();

        $location = $this->pickLocation();

        try {
            $items = $this->db->select('navigation', '*', [
                'location' => $location,
                'ORDER'    => ['sort_order' => 'ASC', 'id' => 'ASC'],
            ]) ?: [];
        } catch (\Exception $e) {
            $items = [];
        }

        // 親子構造
        $roots    = [];
        $children = [];
        foreach ($items as $item) {
            if ($item['parent_id']) {
                $children[$item['parent_id']][] = $item;
            } else {
                $roots[] = $item;
            }
        }
        foreach ($roots as &$root) {
            $root['children'] = $children[$root['id']] ?? [];
        }
        unset($root);

        // 固定ページ一覧（リンク候補）
        try {
            $pages = $this->db->select('pages', ['id', 'title', 'slug'], [
                'status' => 'published',
                'ORDER'  => ['sort_order' => 'ASC'],
            ]) ?: [];
        } catch (\Exception $e) {
            $pages = [];
        }

        echo $this->twig->render('admin/navigation/index.twig', [
            'items'    => $roots,
            'pages'    => $pages,
            'flash'    => $this->flash(),
            'location' => $location,
        ]);
    }

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $location = $this->pickLocation();

        $label    = trim($_POST['label'] ?? '');
        $url      = trim($_POST['url'] ?? '');
        $pageId   = (int)($_POST['page_id'] ?? 0);
        $parentId = (int)($_POST['parent_id'] ?? 0);
        $target   = $_POST['target'] === '_blank' ? '_blank' : '_self';

        // 親が指定されている場合は location を親に合わせる
        if ($parentId) {
            $parent = $this->db->get('navigation', ['location'], ['id' => $parentId]);
            if ($parent && in_array($parent['location'], ['header', 'footer'], true)) {
                $location = $parent['location'];
            }
        }

        // ページIDが指定されている場合はURLを自動生成
        if ($pageId) {
            $page = $this->db->get('pages', ['slug'], ['id' => $pageId]);
            if ($page) $url = '/' . $page['slug'];
        }

        if (!$label) {
            $_SESSION['flash']['error'] = 'ラベルは必須です。';
            header('Location: ' . $this->config['base_path'] . '/admin/navigation?location=' . $location);
            exit;
        }

        $maxOrder = (int)($this->db->max('navigation', 'sort_order', ['location' => $location]) ?? 0);

        $this->db->insert('navigation', [
            'label'      => $label,
            'url'        => $url ?: null,
            'page_id'    => $pageId ?: null,
            'parent_id'  => $parentId ?: null,
            'target'     => $target,
            'location'   => $location,
            'sort_order' => $maxOrder + 1,
            'is_active'  => 1,
        ]);

        $_SESSION['flash']['success'] = 'ナビゲーション項目を追加しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/navigation?location=' . $location);
        exit;
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $label    = trim($_POST['label'] ?? '');
        $url      = trim($_POST['url'] ?? '');
        $pageId   = (int)($_POST['page_id'] ?? 0);
        $target   = $_POST['target'] === '_blank' ? '_blank' : '_self';
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($pageId) {
            $page = $this->db->get('pages', ['slug'], ['id' => $pageId]);
            if ($page) $url = '/' . $page['slug'];
        }

        $this->db->update('navigation', [
            'label'     => $label,
            'url'       => $url ?: null,
            'page_id'   => $pageId ?: null,
            'target'    => $target,
            'is_active' => $isActive,
        ], ['id' => $id]);

        $current = $this->db->get('navigation', ['location'], ['id' => $id]);
        $loc = ($current['location'] ?? 'header') === 'footer' ? 'footer' : 'header';

        $_SESSION['flash']['success'] = '更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/navigation?location=' . $loc);
        exit;
    }

    public function destroy(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $current = $this->db->get('navigation', ['location'], ['id' => $id]);
        $loc = ($current['location'] ?? 'header') === 'footer' ? 'footer' : 'header';

        $this->db->delete('navigation', ['id' => $id]);
        // 子も削除
        $this->db->delete('navigation', ['parent_id' => $id]);

        $_SESSION['flash']['success'] = '削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/navigation?location=' . $loc);
        exit;
    }

    public function reorder(): void
    {
        $this->requireEditor();
        header('Content-Type: application/json; charset=utf-8');

        $data  = json_decode(file_get_contents('php://input'), true) ?? [];
        $token = $data['_csrf_token'] ?? '';

        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            echo json_encode(['success' => false]);
            exit;
        }

        foreach (($data['order'] ?? []) as $i => $itemId) {
            $this->db->update('navigation', ['sort_order' => $i + 1], ['id' => (int)$itemId]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
