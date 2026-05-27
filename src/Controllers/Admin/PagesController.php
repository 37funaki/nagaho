<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class PagesController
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

    // ─── 一覧 ──────────────────────────────────────────────────────

    public function index(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        try {
            $pages = $this->db->select('pages', [
                'id', 'title', 'slug', 'template', 'status', 'sort_order', 'updated_at', 'parent_id',
            ], ['ORDER' => ['sort_order' => 'ASC', 'id' => 'ASC']]) ?: [];
        } catch (\Exception $e) {
            $pages = [];
        }

        echo $this->twig->render('admin/pages/index.twig', [
            'pages' => $pages,
            'flash' => $this->flash(),
        ]);
    }

    // ─── テンプレート選択 ──────────────────────────────────────────

    public function templateSelect(): void
    {
        $this->requireEditor();
        echo $this->twig->render('admin/pages/template_select.twig', []);
    }

    // ─── 新規作成フォーム（テンプレート選択後） ───────────────────

    public function createForm(): void
    {
        $this->requireEditor();
        $template = in_array($_GET['template'] ?? '', ['generic', 'free']) ? $_GET['template'] : 'generic';
        $allPages = $this->db->select('pages', ['id', 'title'], ['ORDER' => ['sort_order' => 'ASC']]);

        echo $this->twig->render('admin/pages/form.twig', [
            'page'      => null,
            'template'  => $template,
            'all_pages' => $allPages,
            'errors'    => [],
        ]);
    }

    // ─── 保存 ──────────────────────────────────────────────────────

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $allPages = $this->db->select('pages', ['id', 'title'], ['ORDER' => ['sort_order' => 'ASC']]);
            echo $this->twig->render('admin/pages/form.twig', [
                'page'      => $data,
                'template'  => $data['template'],
                'all_pages' => $allPages,
                'errors'    => $errors,
            ]);
            return;
        }

        $this->db->insert('pages', [
            'parent_id'        => $data['parent_id'] ?: null,
            'template'         => $data['template'],
            'title'            => $data['title'],
            'slug'             => $data['slug'],
            'meta_title'       => $data['meta_title'] ?: null,
            'meta_description' => $data['meta_description'] ?: null,
            'og_image_url'     => $data['og_image_url'] ?: null,
            'fv_image_url'     => $data['fv_image_url'] ?: null,
            'body'             => $data['body'] ?: null,
            'body_delta'       => $data['body_delta'] ?: null,
            'custom_html'      => $data['custom_html'] ?: null,
            'status'           => $data['status'],
            'is_noindex'       => $data['is_noindex'],
            'sort_order'       => $this->nextSortOrder(),
        ]);

        $newId = (int)$this->db->id();

        $_SESSION['flash']['success'] = 'ページを登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/pages/' . $newId . '/edit');
        exit;
    }

    // ─── 編集フォーム ──────────────────────────────────────────────

    public function edit(int $id): void
    {
        $this->requireEditor();
        $page     = $this->findOrFail($id);
        $allPages = $this->db->select('pages', ['id', 'title'], [
            'id[!]' => $id,
            'ORDER' => ['sort_order' => 'ASC'],
        ]);

        echo $this->twig->render('admin/pages/form.twig', [
            'page'      => $page,
            'template'  => $page['template'],
            'all_pages' => $allPages,
            'errors'    => [],
        ]);
    }

    // ─── 更新 ──────────────────────────────────────────────────────

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $page   = $this->findOrFail($id);
        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data, $id);

        if ($errors) {
            $allPages = $this->db->select('pages', ['id', 'title'], [
                'id[!]' => $id,
                'ORDER' => ['sort_order' => 'ASC'],
            ]);
            $data['id'] = $id;
            echo $this->twig->render('admin/pages/form.twig', [
                'page'      => $data,
                'template'  => $data['template'],
                'all_pages' => $allPages,
                'errors'    => $errors,
            ]);
            return;
        }

        $this->db->update('pages', [
            'parent_id'        => $data['parent_id'] ?: null,
            'template'         => $data['template'],
            'title'            => $data['title'],
            'slug'             => $data['slug'],
            'meta_title'       => $data['meta_title'] ?: null,
            'meta_description' => $data['meta_description'] ?: null,
            'og_image_url'     => $data['og_image_url'] ?: null,
            'fv_image_url'     => $data['fv_image_url'] ?: null,
            'body'             => $data['body'] ?: null,
            'body_delta'       => $data['body_delta'] ?: null,
            'custom_html'      => $data['custom_html'] ?: null,
            'status'           => $data['status'],
            'is_noindex'       => $data['is_noindex'],
        ], ['id' => $id]);

        $_SESSION['flash']['success'] = 'ページを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/pages/' . $id . '/edit');
        exit;
    }

    // ─── 複製 ──────────────────────────────────────────────────────

    public function duplicate(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $orig = $this->findOrFail($id);

        $newSlug    = $orig['slug'] . '-copy';
        $counter    = 1;
        while ($this->db->has('pages', ['slug' => $newSlug])) {
            $newSlug = $orig['slug'] . '-copy-' . $counter++;
        }

        $this->db->insert('pages', [
            'parent_id'        => $orig['parent_id'],
            'template'         => $orig['template'],
            'title'            => $orig['title'] . 'のコピー',
            'slug'             => $newSlug,
            'meta_title'       => $orig['meta_title'],
            'meta_description' => $orig['meta_description'],
            'og_image_url'     => $orig['og_image_url'],
            'fv_image_url'     => $orig['fv_image_url'],
            'body'             => $orig['body'],
            'body_delta'       => $orig['body_delta'],
            'custom_html'      => $orig['custom_html'],
            'status'           => 'draft',
            'is_noindex'       => $orig['is_noindex'],
            'sort_order'       => $this->nextSortOrder(),
            'duplicated_from'  => $orig['id'],
        ]);

        $newId = (int)$this->db->id();

        $_SESSION['flash']['success'] = 'ページを複製しました（下書き）。';
        header('Location: ' . $this->config['base_path'] . '/admin/pages/' . $newId . '/edit');
        exit;
    }

    // ─── 削除 ──────────────────────────────────────────────────────

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();

        $this->findOrFail($id);
        $this->db->delete('pages', ['id' => $id]);

        $_SESSION['flash']['success'] = 'ページを削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/pages');
        exit;
    }

    // ─── 並び順更新（JSON API） ────────────────────────────────────

    public function reorder(): void
    {
        $this->requireEditor();
        header('Content-Type: application/json; charset=utf-8');

        $data  = json_decode(file_get_contents('php://input'), true) ?? [];
        $token = $data['_csrf_token'] ?? '';

        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'CSRF']);
            exit;
        }

        $order = $data['order'] ?? [];
        foreach ($order as $i => $pageId) {
            $this->db->update('pages', ['sort_order' => $i + 1], ['id' => (int)$pageId]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    // ─── バリデーション・サニタイズ ───────────────────────────────

    private function validate(array $d, ?int $excludeId = null): array
    {
        $e = [];
        if (empty($d['title'])) $e['title'] = 'タイトルは必須です。';
        if (empty($d['slug']))  $e['slug']  = 'スラッグは必須です。';

        if (!empty($d['slug'])) {
            if (!preg_match('/^[a-z0-9\-]+$/', $d['slug'])) {
                $e['slug'] = 'スラッグは英小文字・数字・ハイフンのみ使用できます。';
            } elseif (in_array($d['slug'], $this->config['reserved_slugs'] ?? [], true)) {
                $e['slug'] = 'このスラッグは予約済みのため使用できません。';
            } else {
                $cond = ['slug' => $d['slug']];
                if ($excludeId) $cond['id[!]'] = $excludeId;
                if ($this->db->has('pages', $cond)) $e['slug'] = 'このスラッグはすでに使用されています。';
            }
        }
        return $e;
    }

    private function sanitize(array $p): array
    {
        return [
            'parent_id'        => (int)($p['parent_id'] ?? 0),
            'template'         => in_array($p['template'] ?? '', ['generic', 'free']) ? $p['template'] : 'generic',
            'title'            => trim($p['title'] ?? ''),
            'slug'             => trim(strtolower($p['slug'] ?? '')),
            'meta_title'       => trim($p['meta_title'] ?? ''),
            'meta_description' => trim($p['meta_description'] ?? ''),
            'og_image_url'     => trim($p['og_image_url'] ?? ''),
            'fv_image_url'     => trim($p['fv_image_url'] ?? ''),
            'body'             => $p['body'] ?? '',
            'body_delta'       => $p['body_delta'] ?? '',
            'custom_html'      => $p['custom_html'] ?? '',
            'status'           => in_array($p['status'] ?? '', ['draft', 'published']) ? $p['status'] : 'draft',
            'is_noindex'       => isset($p['is_noindex']) ? 1 : 0,
        ];
    }

    private function nextSortOrder(): int
    {
        $max = $this->db->max('pages', 'sort_order') ?? 0;
        return (int)$max + 1;
    }

    private function findOrFail(int $id): array
    {
        $r = $this->db->get('pages', '*', ['id' => $id]);
        if (!$r) { http_response_code(404); echo '見つかりません。'; exit; }
        return $r;
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
