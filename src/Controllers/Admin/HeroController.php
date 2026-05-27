<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class HeroController
{
    private const VALID_STYLES = ['primary', 'ghost', 'cyan', 'none'];
    private const SETTING_KEYS = [
        'headline_main', 'headline_accent', 'subtext',
        'cta_1_text', 'cta_1_url', 'cta_1_style',
        'cta_2_text', 'cta_2_url', 'cta_2_style',
        'cta_3_text', 'cta_3_url', 'cta_3_style',
    ];

    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
    }

    // ─── 一覧（スライド + 設定） ───────────────────────────────────

    public function index(): void
    {
        $this->requireEditor();

        try {
            $slides = $this->db->select('hero_slides', '*', [
                'ORDER' => ['sort_order' => 'ASC', 'id' => 'ASC'],
            ]) ?: [];
        } catch (\Exception $e) {
            $slides = [];
        }

        echo $this->twig->render('admin/hero/index.twig', [
            'slides'   => $slides,
            'settings' => $this->loadSettings(),
            'flash'    => $this->flash(),
        ]);
    }

    // ─── スライド追加 ─────────────────────────────────────────────

    public function storeSlide(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $url  = trim($_POST['media_url'] ?? '');
        $type = in_array($_POST['media_type'] ?? '', ['image', 'video'], true) ? $_POST['media_type'] : 'image';

        if (!$url) {
            $_SESSION['flash']['error'] = 'URLを入力してください。';
            header('Location: ' . $this->config['base_path'] . '/admin/hero');
            exit;
        }

        $duration = max(1, min(60, (int)($_POST['duration_sec'] ?? 5)));
        $max = (int)($this->db->max('hero_slides', 'sort_order') ?? 0);
        $this->db->insert('hero_slides', [
            'media_type'   => $type,
            'media_url'    => $url,
            'sort_order'   => $max + 1,
            'is_active'    => 1,
            'duration_sec' => $duration,
        ]);

        $_SESSION['flash']['success'] = 'スライドを追加しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/hero');
        exit;
    }

    // ─── スライド更新・削除 ───────────────────────────────────────

    public function updateSlide(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $method = strtoupper($_POST['_method'] ?? 'POST');

        if ($method === 'DELETE') {
            $this->db->delete('hero_slides', ['id' => $id]);
            $_SESSION['flash']['success'] = 'スライドを削除しました。';
            header('Location: ' . $this->config['base_path'] . '/admin/hero');
            exit;
        }

        $url      = trim($_POST['media_url'] ?? '');
        $type     = in_array($_POST['media_type'] ?? '', ['image', 'video'], true) ? $_POST['media_type'] : 'image';
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $duration = max(1, min(60, (int)($_POST['duration_sec'] ?? 5)));

        $this->db->update('hero_slides', [
            'media_url'    => $url,
            'media_type'   => $type,
            'is_active'    => $isActive,
            'duration_sec' => $duration,
        ], ['id' => $id]);

        $_SESSION['flash']['success'] = 'スライドを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/hero');
        exit;
    }

    // ─── スライド並び順（JSON API） ───────────────────────────────

    public function reorderSlides(): void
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

        foreach (($data['order'] ?? []) as $i => $slideId) {
            $this->db->update('hero_slides', ['sort_order' => $i + 1], ['id' => (int)$slideId]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    // ─── テキスト・CTA設定保存 ────────────────────────────────────

    public function updateSettings(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        foreach (self::SETTING_KEYS as $key) {
            $value = trim($_POST[$key] ?? '');
            if (str_ends_with($key, '_style')) {
                $value = in_array($value, self::VALID_STYLES, true) ? $value : 'ghost';
            }
            if ($this->db->has('hero_settings', ['setting_key' => $key])) {
                $this->db->update('hero_settings', ['setting_value' => $value], ['setting_key' => $key]);
            } else {
                $this->db->insert('hero_settings', ['setting_key' => $key, 'setting_value' => $value]);
            }
        }

        $_SESSION['flash']['success'] = 'ヒーロー設定を保存しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/hero');
        exit;
    }

    // ─── プライベート ─────────────────────────────────────────────

    public function loadSettings(): array
    {
        $defaults = [
            'headline_main'   => '氷上で、',
            'headline_accent' => '誰でも熱狂できる。',
            'subtext'         => '秋田県ながぐつアイスホッケーリーグ。試合結果・順位表・個人成績をリアルタイムで確認できる公式サイト。',
            'cta_1_text'  => '試合結果を見る',
            'cta_1_url'   => '/results',
            'cta_1_style' => 'primary',
            'cta_2_text'  => '順位表',
            'cta_2_url'   => '/standings',
            'cta_2_style' => 'ghost',
            'cta_3_text'  => '個人ランキング',
            'cta_3_url'   => '/ranking',
            'cta_3_style' => 'cyan',
        ];

        try {
            $rows = $this->db->select('hero_settings', ['setting_key', 'setting_value']) ?: [];
            $db = [];
            foreach ($rows as $r) {
                $db[$r['setting_key']] = $r['setting_value'];
            }
            return array_merge($defaults, $db);
        } catch (\Exception $e) {
            return $defaults;
        }
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
