<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class LeagueInfoController
{
    private const SETTINGS_KEYS = [
        'league_info_body',
        'league_info_stat1_label', 'league_info_stat1_value', 'league_info_stat1_desc',
        'league_info_stat2_label', 'league_info_stat2_value', 'league_info_stat2_desc',
        'league_info_stat3_label', 'league_info_stat3_value', 'league_info_stat3_desc',
        'league_btn1_label', 'league_btn1_url',
        'league_btn2_label', 'league_btn2_url',
        'league_btn3_label', 'league_btn3_url',
        'rulebook_pdf_path',
    ];

    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function index(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');

        $rows     = $this->db->select('settings', ['key', 'value'], ['key' => self::SETTINGS_KEYS]) ?: [];
        $settings = array_column($rows, 'value', 'key');

        echo $this->twig->render('admin/league-info/index.twig', [
            'settings' => $settings,
            'flash'    => $this->flash(),
        ]);
    }

    public function update(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();

        $textKeys = [
            'league_info_body',
            'league_info_stat1_label', 'league_info_stat1_value', 'league_info_stat1_desc',
            'league_info_stat2_label', 'league_info_stat2_value', 'league_info_stat2_desc',
            'league_info_stat3_label', 'league_info_stat3_value', 'league_info_stat3_desc',
            'league_btn1_label', 'league_btn1_url',
            'league_btn2_label', 'league_btn2_url',
            'league_btn3_label', 'league_btn3_url',
        ];
        foreach ($textKeys as $key) {
            $this->upsert($key, trim($_POST[$key] ?? ''));
        }

        // PDFアップロード
        if (!empty($_FILES['rulebook_pdf']['name'])) {
            $file = $_FILES['rulebook_pdf'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $_SESSION['flash']['error'] = 'ファイルのアップロードに失敗しました。';
                header('Location: ' . $this->config['base_path'] . '/admin/league-info');
                exit;
            }

            $mime = mime_content_type($file['tmp_name']);
            if ($mime !== 'application/pdf') {
                $_SESSION['flash']['error'] = 'PDFファイルのみアップロード可能です。';
                header('Location: ' . $this->config['base_path'] . '/admin/league-info');
                exit;
            }

            if ($file['size'] > 20 * 1024 * 1024) {
                $_SESSION['flash']['error'] = 'ファイルサイズは20MB以下にしてください。';
                header('Location: ' . $this->config['base_path'] . '/admin/league-info');
                exit;
            }

            $uploadDir = ROOT_DIR . '/public/uploads/rulebook/';
            $filename  = 'rulebook_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.pdf';
            $destPath  = $uploadDir . $filename;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                $_SESSION['flash']['error'] = 'ファイルの保存に失敗しました。';
                header('Location: ' . $this->config['base_path'] . '/admin/league-info');
                exit;
            }

            // 旧PDFを削除
            $oldPath = $this->db->get('settings', 'value', ['key' => 'rulebook_pdf_path']);
            if ($oldPath) {
                $oldFull = ROOT_DIR . '/public' . $oldPath;
                if (file_exists($oldFull)) {
                    @unlink($oldFull);
                }
            }

            $this->upsert('rulebook_pdf_path', '/uploads/rulebook/' . $filename);
        }

        // PDFを削除する場合
        if (isset($_POST['delete_rulebook']) && $_POST['delete_rulebook'] === '1') {
            $oldPath = $this->db->get('settings', 'value', ['key' => 'rulebook_pdf_path']);
            if ($oldPath) {
                $oldFull = ROOT_DIR . '/public' . $oldPath;
                if (file_exists($oldFull)) {
                    @unlink($oldFull);
                }
            }
            $this->upsert('rulebook_pdf_path', '');
        }

        $_SESSION['flash']['success'] = 'リーグ情報を保存しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/league-info');
        exit;
    }

    private function upsert(string $key, string $value): void
    {
        if ($this->db->has('settings', ['key' => $key])) {
            $this->db->update('settings', ['value' => $value], ['key' => $key]);
        } else {
            $this->db->insert('settings', ['key' => $key, 'value' => $value]);
        }
    }

    private function flash(): array
    {
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }
}
