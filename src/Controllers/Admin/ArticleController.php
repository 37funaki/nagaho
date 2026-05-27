<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class ArticleController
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

        $articles = $this->db->select('articles', [
            '[>]article_categories' => ['category_id' => 'id'],
        ], [
            'articles.id',
            'articles.title',
            'articles.slug',
            'articles.status',
            'articles.published_at',
            'article_categories.name(category_name)',
        ], [
            'ORDER' => ['articles.published_at' => 'DESC', 'articles.created_at' => 'DESC'],
        ]);

        echo $this->twig->render('admin/articles/index.twig', [
            'articles' => $articles,
            'flash'    => $this->flash(),
        ]);
    }

    public function create(): void
    {
        $this->requireEditor();
        $cats = $this->db->select('article_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
        echo $this->twig->render('admin/articles/form.twig', [
            'article'    => null,
            'categories' => $cats,
            'errors'     => [],
        ]);
    }

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $cats = $this->db->select('article_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
            echo $this->twig->render('admin/articles/form.twig', [
                'article' => $data, 'categories' => $cats, 'errors' => $errors,
            ]);
            return;
        }

        $eyecatch = $this->handleUpload('eyecatch', 'articles')
                 ?? (trim($_POST['eyecatch_url'] ?? '') ?: null);

        $authorId = (int)($_SESSION['auth_user']['id'] ?? 0);
        if (!$authorId) {
            header('Location: ' . $this->config['base_path'] . '/admin/login');
            exit;
        }

        $this->db->insert('articles', [
            'category_id'       => $data['category_id'] ?: null,
            'author_id'         => $authorId,
            'title'             => $data['title'],
            'slug'              => $data['slug'],
            'body'              => $data['body'],
            'body_delta'        => $data['body_delta'] ?: null,
            'eyecatch_url'      => $eyecatch,
            'excerpt'           => $data['excerpt'] ?: null,
            'meta_title'        => $data['meta_title'] ?: null,
            'meta_description'  => $data['meta_description'] ?: null,
            'og_image_url'      => $data['og_image_url'] ?: null,
            'status'            => $data['status'],
            'published_at'      => $data['status'] === 'published' ? ($data['published_at'] ?: date('Y-m-d H:i:s')) : null,
        ]);

        $_SESSION['flash']['success'] = '記事を登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/articles');
        exit;
    }

    public function edit(int $id): void
    {
        $this->requireEditor();
        $item = $this->findOrFail($id);
        $cats = $this->db->select('article_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
        echo $this->twig->render('admin/articles/form.twig', [
            'article' => $item, 'categories' => $cats, 'errors' => [],
        ]);
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $old    = $this->findOrFail($id);
        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data, $id);

        if ($errors) {
            $cats = $this->db->select('article_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);
            $data['id'] = $id;
            echo $this->twig->render('admin/articles/form.twig', [
                'article' => $data, 'categories' => $cats, 'errors' => $errors,
            ]);
            return;
        }

        $eyecatch = $this->handleUpload('eyecatch', 'articles')
                 ?? (trim($_POST['eyecatch_url'] ?? '') ?: $old['eyecatch_url']);

        $nowPublished = $data['status'] === 'published';

        $this->db->update('articles', [
            'category_id'       => $data['category_id'] ?: null,
            'title'             => $data['title'],
            'slug'              => $data['slug'],
            'body'              => $data['body'],
            'body_delta'        => $data['body_delta'] ?: null,
            'eyecatch_url'      => $eyecatch,
            'excerpt'           => $data['excerpt'] ?: null,
            'meta_title'        => $data['meta_title'] ?: null,
            'meta_description'  => $data['meta_description'] ?: null,
            'og_image_url'      => $data['og_image_url'] ?: null,
            'status'            => $data['status'],
            'published_at'      => $nowPublished ? ($old['published_at'] ?? ($data['published_at'] ?: date('Y-m-d H:i:s'))) : null,
        ], ['id' => $id]);

        $_SESSION['flash']['success'] = '記事を更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/articles');
        exit;
    }

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);
        $this->db->delete('articles', ['id' => $id]);
        $_SESSION['flash']['success'] = '記事を削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/articles');
        exit;
    }

    private function validate(array $d, ?int $excludeId = null): array
    {
        $e = [];
        if (empty($d['title'])) $e['title'] = 'タイトルは必須です。';
        if (empty($d['slug']))  $e['slug']  = 'スラッグは必須です。';
        if (!empty($d['slug'])) {
            if (!preg_match('/^[a-z0-9\-]+$/', $d['slug'])) {
                $e['slug'] = 'スラッグは英小文字・数字・ハイフンのみ使用できます。';
            } else {
                $cond = ['slug' => $d['slug']];
                if ($excludeId) $cond['id[!]'] = $excludeId;
                if ($this->db->has('articles', $cond)) $e['slug'] = 'このスラッグはすでに使用されています。';
            }
        }
        return $e;
    }

    private function sanitize(array $p): array
    {
        return [
            'category_id'      => (int)($p['category_id'] ?? 0),
            'title'            => trim($p['title'] ?? ''),
            'slug'             => trim(strtolower($p['slug'] ?? '')),
            'body'             => $p['body'] ?? '',
            'body_delta'       => $p['body_delta'] ?? '',
            'excerpt'          => trim($p['excerpt'] ?? ''),
            'meta_title'       => trim($p['meta_title'] ?? ''),
            'meta_description' => trim($p['meta_description'] ?? ''),
            'og_image_url'     => trim($p['og_image_url'] ?? ''),
            'status'           => in_array($p['status'] ?? '', ['draft', 'published']) ? $p['status'] : 'draft',
            'published_at'     => trim($p['published_at'] ?? ''),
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
            // テンプレートが url() を通さず直接使うためフルURLで保存する
            return rtrim($this->config['url'], '/') . '/uploads/' . $subdir . '/' . $name;
        }
        return null;
    }

    private function findOrFail(int $id): array
    {
        $r = $this->db->get('articles', '*', ['id' => $id]);
        if (!$r) { http_response_code(404); echo '見つかりません。'; exit; }
        return $r;
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
