<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class SponsorController
{
    private string $uploadDir;

    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {
        $this->uploadDir = ROOT_DIR . '/public/uploads/sponsors/';
    }

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
    }

    /** スポンサー管理トップ */
    public function index(): void
    {
        $this->requireEditor();

        $tiers    = $this->db->select('sponsor_tiers', '*', ['ORDER' => ['sort_order' => 'ASC']]) ?: [];
        $sponsors = $this->db->select('sponsors', '*', ['ORDER' => ['tier_id' => 'ASC', 'sort_order' => 'ASC', 'id' => 'ASC']]) ?: [];

        // tier_id でグループ化
        $byTier = [];
        foreach ($sponsors as $s) {
            $byTier[(int)$s['tier_id']][] = $s;
        }

        echo $this->twig->render('admin/sponsors/index.twig', [
            'tiers'  => $tiers,
            'byTier' => $byTier,
            'flash'  => $this->getFlash(),
        ]);
    }

    /** ティア名編集 */
    public function updateTier(int $tierId): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $name = trim($_POST['name'] ?? '');
        if ($name !== '') {
            $this->db->update('sponsor_tiers', ['name' => $name], ['id' => $tierId]);
        }

        $_SESSION['flash']['success'] = 'ティア名を更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/sponsors');
        exit;
    }

    /** スポンサー新規作成 */
    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $tierId  = (int)($_POST['tier_id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $linkUrl = trim($_POST['link_url'] ?? '');

        if (!$tierId) {
            $_SESSION['flash']['error'] = 'ティアを選択してください。';
            header('Location: ' . $this->config['base_path'] . '/admin/sponsors');
            exit;
        }

        $logoPath = '';
        if (!empty($_FILES['logo']['name'])) {
            $result = $this->handleLogoUpload($_FILES['logo']);
            if ($result === false) {
                $_SESSION['flash']['error'] = '画像のアップロードに失敗しました。';
                header('Location: ' . $this->config['base_path'] . '/admin/sponsors');
                exit;
            }
            $logoPath = $result;
        }

        $maxOrder = (int)($this->db->max('sponsors', 'sort_order', ['tier_id' => $tierId]) ?: 0);

        $this->db->insert('sponsors', [
            'tier_id'    => $tierId,
            'name'       => $name,
            'logo_path'  => $logoPath,
            'link_url'   => $linkUrl,
            'sort_order' => $maxOrder + 1,
            'is_active'  => 1,
        ]);

        $_SESSION['flash']['success'] = 'スポンサーを追加しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/sponsors');
        exit;
    }

    /** スポンサー更新 */
    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $method = strtoupper($_POST['_method'] ?? 'POST');
        if ($method === 'DELETE') {
            $this->destroy($id);
            return;
        }

        $sponsor = $this->db->get('sponsors', '*', ['id' => $id]);
        if (!$sponsor) {
            header('Location: ' . $this->config['base_path'] . '/admin/sponsors');
            exit;
        }

        $data = [
            'tier_id'   => (int)($_POST['tier_id'] ?? $sponsor['tier_id']),
            'name'      => trim($_POST['name'] ?? ''),
            'link_url'  => trim($_POST['link_url'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];

        if (!empty($_FILES['logo']['name'])) {
            $result = $this->handleLogoUpload($_FILES['logo']);
            if ($result !== false) {
                // 旧ファイル削除
                if ($sponsor['logo_path']) {
                    $old = ROOT_DIR . '/public' . $sponsor['logo_path'];
                    if (file_exists($old)) @unlink($old);
                }
                $data['logo_path'] = $result;
            }
        }

        $this->db->update('sponsors', $data, ['id' => $id]);

        $_SESSION['flash']['success'] = 'スポンサーを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/sponsors');
        exit;
    }

    /** スポンサー削除 */
    public function destroy(int $id): void
    {
        $this->requireEditor();

        $sponsor = $this->db->get('sponsors', '*', ['id' => $id]);
        if ($sponsor && $sponsor['logo_path']) {
            $path = ROOT_DIR . '/public' . $sponsor['logo_path'];
            if (file_exists($path)) @unlink($path);
        }
        $this->db->delete('sponsors', ['id' => $id]);

        $_SESSION['flash']['success'] = 'スポンサーを削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/sponsors');
        exit;
    }

    /** 並び替え（JSON POST） */
    public function reorder(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $order = $_POST['order'] ?? [];
        foreach ($order as $i => $id) {
            $this->db->update('sponsors', ['sort_order' => (int)$i], ['id' => (int)$id]);
        }

        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }

    /** ロゴ画像アップロード。成功時は相対パス文字列、失敗時は false */
    private function handleLogoUpload(array $file): string|false
    {
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
        $mime    = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed, true)) return false;
        if ($file['size'] > 2 * 1024 * 1024) return false;

        if (!is_dir($this->uploadDir)) {
            mkdir($this->uploadDir, 0755, true);
        }

        $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = uniqid('sponsor_', true) . '.' . $ext;
        $dest     = $this->uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) return false;
        return '/uploads/sponsors/' . $filename;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
