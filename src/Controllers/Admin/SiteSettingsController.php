<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class SiteSettingsController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function index(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');

        $rows = $this->db->select('settings', ['key', 'value'], [
            'key' => ['site_title', 'site_name', 'site_subtitle', 'site_logo_url'],
        ]) ?: [];
        $settings = array_column($rows, 'value', 'key');

        echo $this->twig->render('admin/site-settings/index.twig', [
            'settings' => $settings,
            'flash'    => $this->flash(),
        ]);
    }

    public function update(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();

        $siteTitle    = trim($_POST['site_title']    ?? '');
        $siteName     = trim($_POST['site_name']     ?? '');
        $siteSubtitle = trim($_POST['site_subtitle'] ?? '');
        $siteLogoUrl  = trim($_POST['site_logo_url'] ?? '');

        if (!$siteTitle) {
            $_SESSION['flash']['error'] = 'サイトタイトルは必須です。';
            header('Location: ' . $this->config['base_path'] . '/admin/site-settings');
            exit;
        }

        $this->upsert('site_title',    $siteTitle);
        $this->upsert('site_name',     $siteName ?: 'NAGAHO');
        $this->upsert('site_subtitle', $siteSubtitle);
        $this->upsert('site_logo_url', $siteLogoUrl);

        $_SESSION['flash']['success'] = 'サイト設定を保存しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/site-settings');
        exit;
    }

    private function upsert(string $key, string $value): void
    {
        $exists = $this->db->has('settings', ['key' => $key]);
        if ($exists) {
            $this->db->update('settings', ['value' => $value], ['key' => $key]);
        } else {
            $this->db->insert('settings', ['key' => $key, 'value' => $value]);
        }
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
