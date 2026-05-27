<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class TournamentController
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
        $tournaments = $this->db->select('tournaments', '*', [
            'ORDER' => ['held_on_start' => 'DESC', 'id' => 'DESC'],
        ]) ?: [];
        foreach ($tournaments as &$t) {
            $t['tournament_status'] = $this->computeTournamentStatus($t);
        }
        unset($t);
        echo $this->twig->render('admin/tournaments/index.twig', [
            'tournaments' => $tournaments,
            'flash'       => $this->flash(),
        ]);
    }

    public function create(): void
    {
        $this->requireEditor();
        echo $this->twig->render('admin/tournaments/form.twig', [
            'tournament' => null,
            'documents'  => $this->defaultDocuments(),
            'photos'     => [],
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
            echo $this->twig->render('admin/tournaments/form.twig', [
                'tournament' => $data,
                'documents'  => $this->buildDocRows($_POST),
                'photos'     => [],
                'errors'     => $errors,
            ]);
            return;
        }

        $this->db->insert('tournaments', [
            'title'             => $data['title'],
            'held_on_start'     => $data['held_on_start'],
            'held_on_end'       => $data['held_on_end'] ?: null,
            'entry_deadline'    => $data['entry_deadline'] ?: null,
            'venue_name'        => $data['venue_name']    ?: null,
            'venue_address'     => $data['venue_address'] ?: null,
            'format_note'       => $data['format_note']   ?: null,
            'description'       => $data['description']   ?: null,
            'description_delta' => $data['description_delta'] ?: null,
            'eyecatch_url'      => $data['eyecatch_url']  ?: null,
            'rank1'             => $data['rank1'] ?: null,
            'rank2'             => $data['rank2'] ?: null,
            'rank3'             => $data['rank3'] ?: null,
            'status'            => $data['status'],
            'show_on_news'      => $data['show_on_news'],
        ]);
        $id = (int)$this->db->id();
        $this->saveDocuments($id, $_POST);
        $this->savePhotos($id, $_POST);

        $_SESSION['flash']['success'] = '大会情報を登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/tournaments');
        exit;
    }

    public function edit(int $id): void
    {
        $this->requireEditor();
        $tournament = $this->findOrFail($id);
        $documents  = $this->db->select('tournament_documents', '*', [
            'tournament_id' => $id,
            'ORDER' => ['sort_order' => 'ASC', 'id' => 'ASC'],
        ]) ?: [];
        $photos = $this->db->select('tournament_photos', [
            '[>]media' => ['media_id' => 'id'],
        ], [
            'tournament_photos.id',
            'tournament_photos.media_id',
            'tournament_photos.caption',
            'tournament_photos.sort_order',
            'media.public_url',
            'media.original_filename',
        ], [
            'tournament_photos.tournament_id' => $id,
            'ORDER' => ['tournament_photos.sort_order' => 'ASC', 'tournament_photos.id' => 'ASC'],
        ]) ?: [];

        echo $this->twig->render('admin/tournaments/form.twig', [
            'tournament' => $tournament,
            'documents'  => $documents ?: $this->defaultDocuments(),
            'photos'     => $photos,
            'errors'     => [],
        ]);
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);
        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $photos = $this->db->select('tournament_photos', [
                '[>]media' => ['media_id' => 'id'],
            ], [
                'tournament_photos.id', 'tournament_photos.media_id',
                'tournament_photos.caption', 'tournament_photos.sort_order',
                'media.public_url', 'media.original_filename',
            ], [
                'tournament_photos.tournament_id' => $id,
                'ORDER' => ['tournament_photos.sort_order' => 'ASC'],
            ]) ?: [];
            $data['id'] = $id;
            echo $this->twig->render('admin/tournaments/form.twig', [
                'tournament' => $data,
                'documents'  => $this->buildDocRows($_POST),
                'photos'     => $photos,
                'errors'     => $errors,
            ]);
            return;
        }

        $this->db->update('tournaments', [
            'title'             => $data['title'],
            'held_on_start'     => $data['held_on_start'],
            'held_on_end'       => $data['held_on_end'] ?: null,
            'entry_deadline'    => $data['entry_deadline'] ?: null,
            'venue_name'        => $data['venue_name']    ?: null,
            'venue_address'     => $data['venue_address'] ?: null,
            'format_note'       => $data['format_note']   ?: null,
            'description'       => $data['description']   ?: null,
            'description_delta' => $data['description_delta'] ?: null,
            'eyecatch_url'      => $data['eyecatch_url']  ?: null,
            'rank1'             => $data['rank1'] ?: null,
            'rank2'             => $data['rank2'] ?: null,
            'rank3'             => $data['rank3'] ?: null,
            'status'            => $data['status'],
            'show_on_news'      => $data['show_on_news'],
        ], ['id' => $id]);
        $this->saveDocuments($id, $_POST);
        $this->savePhotos($id, $_POST);

        $_SESSION['flash']['success'] = '大会情報を更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/tournaments');
        exit;
    }

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);
        $this->db->delete('tournaments', ['id' => $id]);
        $_SESSION['flash']['success'] = '大会情報を削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/tournaments');
        exit;
    }

    // ── Private helpers ──────────────────────────────────────────────

    private function saveDocuments(int $tournamentId, array $post): void
    {
        $this->db->delete('tournament_documents', ['tournament_id' => $tournamentId]);
        $labels = $post['doc_labels'] ?? [];
        $urls   = $post['doc_urls']   ?? [];
        $order  = 0;
        foreach ($labels as $i => $label) {
            $url = trim($urls[$i] ?? '');
            if ($url === '') continue;
            $this->db->insert('tournament_documents', [
                'tournament_id' => $tournamentId,
                'label'         => trim($label) ?: '資料',
                'url'           => $url,
                'sort_order'    => $order++,
            ]);
        }
    }

    private function savePhotos(int $tournamentId, array $post): void
    {
        $this->db->delete('tournament_photos', ['tournament_id' => $tournamentId]);
        $mediaIds = $post['photo_media_ids'] ?? [];
        $captions = $post['photo_captions']  ?? [];
        $order = 0;
        foreach ($mediaIds as $i => $mediaId) {
            $mediaId = (int)$mediaId;
            if ($mediaId <= 0) continue;
            $this->db->insert('tournament_photos', [
                'tournament_id' => $tournamentId,
                'media_id'      => $mediaId,
                'caption'       => trim($captions[$i] ?? '') ?: null,
                'sort_order'    => $order++,
            ]);
        }
    }

    private function buildDocRows(array $post): array
    {
        $labels = $post['doc_labels'] ?? [];
        $urls   = $post['doc_urls']   ?? [];
        $rows = [];
        foreach ($labels as $i => $label) {
            $rows[] = ['label' => $label, 'url' => $urls[$i] ?? ''];
        }
        return $rows;
    }

    private function defaultDocuments(): array
    {
        $defaults = ['決勝トーナメント結果', '全試合結果', '開催案内', '開催要項', 'プログラム'];
        return array_map(fn($label) => ['label' => $label, 'url' => ''], $defaults);
    }

    private function validate(array $d): array
    {
        $e = [];
        if (empty($d['title']))         $e['title']        = '大会名は必須です。';
        if (empty($d['held_on_start']))  $e['held_on_start'] = '開催日は必須です。';
        return $e;
    }

    private function sanitize(array $p): array
    {
        return [
            'title'             => trim($p['title']         ?? ''),
            'held_on_start'     => trim($p['held_on_start'] ?? ''),
            'held_on_end'       => trim($p['held_on_end']   ?? ''),
            'entry_deadline'    => trim($p['entry_deadline'] ?? ''),
            'venue_name'        => trim($p['venue_name']    ?? ''),
            'venue_address'     => trim($p['venue_address'] ?? ''),
            'format_note'       => trim($p['format_note']   ?? ''),
            'description'       => $p['description']        ?? '',
            'description_delta' => $p['description_delta']  ?? '',
            'eyecatch_url'      => trim($p['eyecatch_url']  ?? ''),
            'rank1'             => trim($p['rank1'] ?? ''),
            'rank2'             => trim($p['rank2'] ?? ''),
            'rank3'             => trim($p['rank3'] ?? ''),
            'status'            => in_array($p['status'] ?? '', ['draft', 'published']) ? $p['status'] : 'draft',
            'show_on_news'      => isset($p['show_on_news']) ? 1 : 0,
        ];
    }

    private function findOrFail(int $id): array
    {
        $r = $this->db->get('tournaments', '*', ['id' => $id]);
        if (!$r) { http_response_code(404); echo '見つかりません。'; exit; }
        return $r;
    }

    private function computeTournamentStatus(array $t): string
    {
        $today = date('Y-m-d');
        $end   = ($t['held_on_end'] && $t['held_on_end'] !== '0000-00-00') ? $t['held_on_end'] : $t['held_on_start'];
        if ($end < $today) return 'ended';
        if (!empty($t['entry_deadline']) && $t['entry_deadline'] >= $today) return 'entry_open';
        return 'upcoming';
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
