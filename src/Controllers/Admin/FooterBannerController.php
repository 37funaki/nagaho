<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class FooterBannerController
{
    private const SLOT_COUNT = 2;

    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
    }

    public function index(): void
    {
        $this->requireEditor();

        $slots = [];
        for ($i = 1; $i <= self::SLOT_COUNT; $i++) {
            $slots[$i] = $this->loadSlot($i);
        }

        echo $this->twig->render('admin/footer_banners/index.twig', [
            'slots' => $slots,
            'flash' => $this->getFlash(),
        ]);
    }

    public function updateSlot(int $slot): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        if ($slot < 1 || $slot > self::SLOT_COUNT) {
            header('Location: ' . $this->config['base_path'] . '/admin/footer-banners');
            exit;
        }

        // 画像：アップロード優先、次に外部URL入力、なければ現在値を保持
        $imagePath = $this->handleImageUpload($slot);
        if ($imagePath === null) {
            $imageUrl = trim($_POST['image_url'] ?? '');
            if ($imageUrl !== '') {
                $imagePath = $imageUrl;
            } elseif (empty($_POST['_clear_image'])) {
                $current   = $this->db->get('footer_banners', 'image_path', ['slot' => $slot]);
                $imagePath = $current ?: null;
            }
        }

        $data = [
            'slot'       => $slot,
            'image_path' => $imagePath,
            'link_url'   => trim($_POST['link_url'] ?? '') ?: null,
            'label'      => trim($_POST['label']    ?? '') ?: null,
            'is_active'  => !empty($_POST['is_active']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($this->db->has('footer_banners', ['slot' => $slot])) {
            $this->db->update('footer_banners', $data, ['slot' => $slot]);
        } else {
            $this->db->insert('footer_banners', $data);
        }

        $_SESSION['flash']['success'] = 'バナー ' . $slot . ' を保存しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/footer-banners');
        exit;
    }

    private function loadSlot(int $slot): array
    {
        $defaults = [
            'slot'       => $slot,
            'image_path' => null,
            'link_url'   => null,
            'label'      => null,
            'is_active'  => 1,
        ];

        try {
            $row = $this->db->get('footer_banners', '*', ['slot' => $slot]);
            return $row ? array_merge($defaults, $row) : $defaults;
        } catch (\Exception $e) {
            return $defaults;
        }
    }

    private function handleImageUpload(int $slot): ?string
    {
        if (empty($_FILES['image_file']['name'])) return null;

        $file      = $_FILES['image_file'];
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
        $filename = 'footer_banner_' . $slot . '_' . uniqid() . '.' . strtolower($ext);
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
