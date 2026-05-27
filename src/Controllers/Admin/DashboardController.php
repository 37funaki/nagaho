<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class DashboardController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function index(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        // アクティブシーズン
        $season = $this->db->get('seasons', '*', ['is_active' => 1]);

        // 未入力試合（scheduled状態）
        $pendingMatches = [];
        if ($season) {
            $pendingMatches = $this->db->select('matches', [
                '[>]teams(team_a)' => ['team_a_id' => 'id'],
                '[>]teams(team_b)' => ['team_b_id' => 'id'],
            ], [
                'matches.id',
                'matches.round',
                'matches.match_date',
                'matches.match_time',
                'matches.status',
                'team_a.name(team_a_name)',
                'team_b.name(team_b_name)',
            ], [
                'matches.season_id' => $season['id'],
                'matches.status'    => 'scheduled',
                'ORDER'             => ['matches.match_date' => 'ASC', 'matches.match_time' => 'ASC'],
                'LIMIT'             => 10,
            ]);
        }

        // 統計カウント
        $counts = [
            'teams'   => $this->db->count('teams'),
            'players' => $this->db->count('players'),
            'matches' => $season ? $this->db->count('matches', ['season_id' => $season['id']]) : 0,
            'pending' => $season ? $this->db->count('matches', ['season_id' => $season['id'], 'status' => 'scheduled']) : 0,
        ];

        echo $this->twig->render('admin/dashboard.twig', [
            'season'         => $season,
            'pending_matches'=> $pendingMatches,
            'counts'         => $counts,
        ]);
    }
}
