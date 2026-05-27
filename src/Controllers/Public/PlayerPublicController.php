<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;
use App\Services\RankingService;

class PlayerPublicController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config,
        private RankingService $ranking
    ) {}

    public function index(): void
    {
        $seasonId = (int)($_GET['season_id'] ?? 0);
        $seasons  = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);

        if (!$seasonId) {
            $active   = $this->db->get('seasons', 'id', ['is_active' => 1]);
            $seasonId = $active ? (int)$active : ($seasons[0]['id'] ?? 0);
        }

        $players = $seasonId
            ? $this->db->select('season_players', [
                '[>]players' => ['player_id' => 'id'],
                '[>]teams'   => ['team_id'   => 'id'],
            ], [
                'players.id',
                'players.name',
                'players.gender',
                'season_players.number',
                'teams.name(team_name)',
                'teams.short_name(team_short)',
                'teams.color_code',
                'teams.color_code_2',
            ], [
                'season_players.season_id' => $seasonId,
                'ORDER' => ['teams.name' => 'ASC', 'season_players.number' => 'ASC'],
            ])
            : [];

        echo $this->twig->render('public/players.twig', [
            'seasons'   => $seasons,
            'season_id' => $seasonId,
            'players'   => $players,
        ]);
    }

    public function detail(int $id): void
    {
        $player = $this->db->get('players', '*', ['id' => $id]);
        if (!$player) {
            http_response_code(404);
            echo $this->twig->render('public/404.twig', []);
            return;
        }

        $season   = $this->db->get('seasons', '*', ['is_active' => 1]);
        $seasonId = $season ? (int)$season['id'] : 0;

        $seasonPlayer = $seasonId
            ? $this->db->get('season_players', ['[>]teams' => ['team_id' => 'id']], [
                'season_players.number',
                'season_players.team_id',
                'teams.name(team_name)',
                'teams.short_name(team_short)',
                'teams.color_code',
                'teams.color_code_2',
            ], [
                'season_players.season_id' => $seasonId,
                'season_players.player_id' => $id,
            ])
            : null;

        $stats         = $this->ranking->playerStats($id, $seasonId ?: null);
        $careerStats   = $this->ranking->playerStats($id);

        // 得点一覧（最近）
        $goalHistory = $this->db->select('goal_events', [
            '[>]matches' => ['match_id' => 'id'],
            '[>]teams'   => ['scoring_team_id' => 'id'],
        ], [
            'goal_events.id',
            'goal_events.period',
            'goal_events.event_type',
            'matches.match_date',
            'matches.id(match_id)',
            'teams.name(team_name)',
        ], [
            'goal_events.scorer_id' => $id,
            'matches.status'        => 'confirmed',
            'ORDER'                 => ['matches.match_date' => 'DESC'],
            'LIMIT'                 => 10,
        ]);

        echo $this->twig->render('public/player_detail.twig', [
            'player'        => $player,
            'season_player' => $seasonPlayer,
            'season'        => $season,
            'stats'         => $stats,
            'career_stats'  => $careerStats,
            'goal_history'  => $goalHistory,
        ]);
    }
}
