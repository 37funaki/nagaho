<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;

class TournamentController
{
    private const PER_PAGE = 12;

    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function index(): void
    {
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $perPage = self::PER_PAGE;

        $total      = $this->db->count('tournaments', ['status' => 'published']);
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page       = min($page, $totalPages);

        $tournaments = $this->db->select('tournaments', '*', [
            'status' => 'published',
            'ORDER'  => ['held_on_start' => 'DESC', 'id' => 'DESC'],
            'LIMIT'  => [($page - 1) * $perPage, $perPage],
        ]) ?: [];
        foreach ($tournaments as &$t) {
            $t['tournament_status'] = $this->computeTournamentStatus($t);
        }
        unset($t);

        echo $this->twig->render('public/tournaments/index.twig', [
            'tournaments' => $tournaments,
            'page'        => $page,
            'total_pages' => $totalPages,
            'total'       => $total,
        ]);
    }

    public function detail(int $id): void
    {
        $tournament = $this->db->get('tournaments', '*', [
            'id'     => $id,
            'status' => 'published',
        ]);

        if (!$tournament) {
            http_response_code(404);
            echo $this->twig->render('public/404.twig', []);
            return;
        }

        $documents = $this->db->select('tournament_documents', '*', [
            'tournament_id' => $id,
            'ORDER' => ['sort_order' => 'ASC', 'id' => 'ASC'],
        ]) ?: [];

        $photos = $this->db->select('tournament_photos', [
            '[>]media' => ['media_id' => 'id'],
        ], [
            'tournament_photos.id',
            'tournament_photos.caption',
            'media.public_url',
            'media.alt_text',
            'media.original_filename',
        ], [
            'tournament_photos.tournament_id' => $id,
            'ORDER' => ['tournament_photos.sort_order' => 'ASC', 'tournament_photos.id' => 'ASC'],
        ]) ?: [];

        $tournament['tournament_status'] = $this->computeTournamentStatus($tournament);
        $canonical  = $this->config['url'] . $this->config['base_path'] . '/tournaments/' . $id;
        $ogImage    = $tournament['eyecatch_url'] ?: null;
        $dateLabel  = $this->buildDateLabel($tournament);
        $metaDesc   = $tournament['venue_name']
            ? "{$dateLabel} {$tournament['venue_name']} 開催"
            : $dateLabel . ' 開催';

        echo $this->twig->render('public/tournaments/detail.twig', [
            'tournament' => $tournament,
            'documents'  => $documents,
            'photos'     => $photos,
            'canonical'  => $canonical,
            'og_image'   => $ogImage,
            'date_label' => $dateLabel,
            'meta_desc'  => $metaDesc,
        ]);
    }

    private function computeTournamentStatus(array $t): string
    {
        $today = date('Y-m-d');
        $end   = ($t['held_on_end'] && $t['held_on_end'] !== '0000-00-00') ? $t['held_on_end'] : $t['held_on_start'];
        if ($end < $today) return 'ended';
        if (!empty($t['entry_deadline']) && $t['entry_deadline'] >= $today) return 'entry_open';
        return 'upcoming';
    }

    private function buildDateLabel(array $t): string
    {
        $start = date_create($t['held_on_start']);
        if (!$start) return $t['held_on_start'];
        $label = date_format($start, 'Y年n月j日');
        if (!empty($t['held_on_end']) && $t['held_on_end'] !== $t['held_on_start']) {
            $end = date_create($t['held_on_end']);
            if ($end) {
                $label .= '〜' . date_format($end, 'n月j日');
            }
        }
        return $label;
    }
}
