<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class HistoryController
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

    // ── 一覧 ──────────────────────────────────────────────────────────
    public function index(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $records = $this->db->select('history_records', '*', [
            'ORDER' => ['sort_order' => 'ASC', 'id' => 'ASC'],
        ]) ?: [];

        echo $this->twig->render('admin/history/index.twig', [
            'records' => $records,
            'flash'   => $this->flash(),
        ]);
    }

    // ── 新規作成フォーム ──────────────────────────────────────────────
    public function create(): void
    {
        $this->requireEditor();
        echo $this->twig->render('admin/history/form.twig', [
            'record' => null,
            'errors' => [],
        ]);
    }

    // ── 保存 ──────────────────────────────────────────────────────────
    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            echo $this->twig->render('admin/history/form.twig', [
                'record' => $data,
                'errors' => $errors,
            ]);
            return;
        }

        $maxOrder = (int)($this->db->max('history_records', 'sort_order') ?? 0);

        $this->db->insert('history_records', [
            'event_date'         => $data['event_date'],
            'era'                => $data['era'],
            'era_year'           => $data['era_year'] ?: null,
            'western_year'       => $this->calcWesternYear($data['era'], $data['era_year']) ?: null,
            'title'              => $data['title'],
            'result_achievement' => $data['result_achievement'] ?: null,
            'result_note'        => $data['result_note'] ?: null,
            'result_free'        => $data['result_free'] ?: null,
            'status'             => $data['status'],
            'sort_order'         => $maxOrder + 1,
        ]);

        $_SESSION['flash']['success'] = 'HISTORYレコードを登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/history');
        exit;
    }

    // ── 編集フォーム ──────────────────────────────────────────────────
    public function edit(int $id): void
    {
        $this->requireEditor();
        $record = $this->findOrFail($id);

        echo $this->twig->render('admin/history/form.twig', [
            'record' => $record,
            'errors' => [],
        ]);
    }

    // ── 更新 ──────────────────────────────────────────────────────────
    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $data['id'] = $id;
            echo $this->twig->render('admin/history/form.twig', [
                'record' => $data,
                'errors' => $errors,
            ]);
            return;
        }

        $this->db->update('history_records', [
            'event_date'         => $data['event_date'],
            'era'                => $data['era'],
            'era_year'           => $data['era_year'] ?: null,
            'western_year'       => $this->calcWesternYear($data['era'], $data['era_year']) ?: null,
            'title'              => $data['title'],
            'result_achievement' => $data['result_achievement'] ?: null,
            'result_note'        => $data['result_note'] ?: null,
            'result_free'        => $data['result_free'] ?: null,
            'status'             => $data['status'],
        ], ['id' => $id]);

        $_SESSION['flash']['success'] = 'HISTORYレコードを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/history');
        exit;
    }

    // ── 複製 ──────────────────────────────────────────────────────────
    public function duplicate(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $src = $this->findOrFail($id);

        $maxOrder = (int)($this->db->max('history_records', 'sort_order') ?? 0);

        $this->db->insert('history_records', [
            'event_date'         => $src['event_date'],
            'era'                => $src['era'],
            'era_year'           => $src['era_year'],
            'western_year'       => $src['western_year'],
            'title'              => $src['title'],
            'result_achievement' => $src['result_achievement'],
            'result_note'        => $src['result_note'],
            'result_free'        => $src['result_free'],
            'status'             => $src['status'],
            'sort_order'         => $maxOrder + 1,
            'duplicated_from'    => $id,
        ]);

        $_SESSION['flash']['success'] = '「' . $src['title'] . '」を複製しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/history');
        exit;
    }

    // ── 削除 ──────────────────────────────────────────────────────────
    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);
        $this->db->delete('history_records', ['id' => $id]);

        $_SESSION['flash']['success'] = '削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/history');
        exit;
    }

    // ── 並び順更新（AJAX） ────────────────────────────────────────────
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
            $this->db->update('history_records', ['sort_order' => $i + 1], ['id' => (int)$itemId]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    // ── Private helpers ──────────────────────────────────────────────

    private function calcWesternYear(string $era, string $eraYear): ?int
    {
        $year = ($eraYear === '元') ? 1 : (int)$eraYear;
        if ($year <= 0) return null;
        return match($era) {
            '昭和' => 1925 + $year,
            '平成' => 1988 + $year,
            '令和' => 2018 + $year,
            default => null,
        };
    }

    private function sanitize(array $p): array
    {
        return [
            'event_date'         => trim($p['event_date']         ?? ''),
            'era'                => in_array($p['era'] ?? '', ['昭和','平成','令和','西暦','その他']) ? $p['era'] : 'その他',
            'era_year'           => trim($p['era_year']           ?? ''),
            'title'              => trim($p['title']              ?? ''),
            'result_achievement' => trim($p['result_achievement'] ?? ''),
            'result_note'        => trim($p['result_note']        ?? ''),
            'result_free'        => trim($p['result_free']        ?? ''),
            'status'             => in_array($p['status'] ?? '', ['draft','published']) ? $p['status'] : 'published',
        ];
    }

    private function validate(array $d): array
    {
        $e = [];
        if (empty($d['event_date'])) $e['event_date'] = '年月テキストは必須です。';
        if (empty($d['title']))      $e['title']      = '大会名・出来事は必須です。';
        return $e;
    }

    private function findOrFail(int $id): array
    {
        $r = $this->db->get('history_records', '*', ['id' => $id]);
        if (!$r) { http_response_code(404); echo '見つかりません。'; exit; }
        return $r;
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
