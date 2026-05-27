<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class TopBannerController
{
    private const PATTERNS = ['hero', 'title', 'image'];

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

        $slots = [];
        for ($i = 1; $i <= 4; $i++) {
            $slots[$i] = $this->loadSlot($i);
        }

        $activeSlot = max(1, min(4, (int)($_GET['slot'] ?? 1)));

        echo $this->twig->render('admin/top_banners/index.twig', [
            'slots'       => $slots,
            'active_slot' => $activeSlot,
            'flash'       => $this->getFlash(),
        ]);
    }

    public function updateSlot(int $slot): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        if ($slot < 1 || $slot > 4) {
            header('Location: ' . $this->config['base_path'] . '/admin/top-banners');
            exit;
        }

        $pattern = $_POST['pattern'] ?? 'title';
        if (!in_array($pattern, self::PATTERNS, true)) {
            $pattern = 'title';
        }

        // 背景画像：アップロード優先、次に外部URL入力、なければ現在値を保持
        $bgPath = $this->handleBgUpload($slot);
        if ($bgPath === null) {
            $bgUrl = trim($_POST['bg_url'] ?? '');
            if ($bgUrl !== '') {
                $bgPath = $bgUrl;
            } else {
                // 現在値を保持（クリアボタンが押されていなければ）
                if (empty($_POST['_clear_bg'])) {
                    $current = $this->db->get('top_banners', 'bg_path', ['slot' => $slot]);
                    $bgPath = $current ?: null;
                }
            }
        }

        $data = [
            'slot'        => $slot,
            'pattern'     => $pattern,
            'bg_path'     => $bgPath,
            'link_url'    => trim($_POST['link_url']    ?? '') ?: null,
            'label'       => trim($_POST['label']       ?? '') ?: null,
            'title'       => trim($_POST['title']       ?? '') ?: null,
            'subtitle'    => trim($_POST['subtitle']    ?? '') ?: null,
            'description' => trim($_POST['description'] ?? '') ?: null,
            'is_active'   => !empty($_POST['is_active']) ? 1 : 0,
            'updated_at'  => date('Y-m-d H:i:s'),
        ];

        if ($this->db->has('top_banners', ['slot' => $slot])) {
            $this->db->update('top_banners', $data, ['slot' => $slot]);
        } else {
            $this->db->insert('top_banners', $data);
        }

        $_SESSION['flash']['success'] = 'スロット ' . $slot . ' を保存しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/top-banners?slot=' . $slot);
        exit;
    }

    private function loadSlot(int $slot): array
    {
        $defaults = [
            'slot'        => $slot,
            'pattern'     => $slot === 1 ? 'hero' : 'title',
            'bg_path'     => null,
            'link_url'    => null,
            'label'       => null,
            'title'       => null,
            'subtitle'    => null,
            'description' => null,
            'is_active'   => 1,
        ];

        try {
            $row = $this->db->get('top_banners', '*', ['slot' => $slot]);
            return $row ? array_merge($defaults, $row) : $defaults;
        } catch (\Exception $e) {
            return $defaults;
        }
    }

    private function handleBgUpload(int $slot): ?string
    {
        if (empty($_FILES['bg_image']['name'])) return null;

        $file      = $_FILES['bg_image'];
        $uploadDir = $this->config['paths']['uploads'] . '/banners/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $allowed = $this->config['upload']['allowed_types'];
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($file['tmp_name']);

        if (!in_array($mime, $allowed, true)) return null;
        if ($file['size'] > $this->config['upload']['max_size']) return null;

        $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'banner_' . $slot . '_' . uniqid() . '.' . strtolower($ext);
        $destPath = $uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $destPath)) {
            return 'uploads/banners/' . $filename;
        }
        return null;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
