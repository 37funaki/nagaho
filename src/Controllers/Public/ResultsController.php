<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;
use App\Services\StandingsService;

class ResultsController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function index(): void
    {
        $seasonId = (int)($_GET['season_id'] ?? 0);
        $teamId   = (int)($_GET['team_id'] ?? 0);
        $round    = (int)($_GET['round'] ?? 0);

        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);

        if (!$seasonId) {
            $active   = $this->db->get('seasons', 'id', ['is_active' => 1]);
            $seasonId = $active ? (int)$active : ($seasons[0]['id'] ?? 0);
        }

        $season = $seasonId ? $this->db->get('seasons', '*', ['id' => $seasonId]) : null;

        $teams = $seasonId
            ? $this->db->select('season_teams',
                ['[>]teams' => ['team_id' => 'id']],
                ['teams.id', 'teams.name'],
                ['season_teams.season_id' => $seasonId, 'ORDER' => ['teams.name' => 'ASC']])
            : [];

        // 絞り込み条件
        $where = ['matches.season_id' => $seasonId, 'matches.status' => 'confirmed'];
        if ($teamId) $where['AND']['OR'] = ['matches.team_a_id' => $teamId, 'matches.team_b_id' => $teamId];
        if ($round)  $where['matches.round'] = $round;
        $where['ORDER'] = ['matches.round' => 'DESC', 'matches.match_date' => 'DESC', 'matches.match_time' => 'DESC'];

        $matches = $this->db->select('matches', [
            '[>]teams(team_a)' => ['team_a_id' => 'id'],
            '[>]teams(team_b)' => ['team_b_id' => 'id'],
        ], [
            'matches.id',
            'matches.round',
            'matches.match_date',
            'matches.match_time',
            'matches.venue',
            'matches.team_a_id',
            'matches.team_b_id',
            'matches.team_a_score',
            'matches.team_b_score',
            'matches.note',
            'team_a.name(team_a_name)',
            'team_a.short_name(team_a_short)',
            'team_a.color_code(team_a_color)',
            'team_a.color_code_2(team_a_color2)',
            'team_a.logo_path(team_a_logo)',
            'team_b.name(team_b_name)',
            'team_b.short_name(team_b_short)',
            'team_b.color_code(team_b_color)',
            'team_b.color_code_2(team_b_color2)',
            'team_b.logo_path(team_b_logo)',
        ], $where);

        // 表示中 match の得点・PSイベントを一括取得
        $matchIds = array_column($matches, 'id');
        $goalEventsByMatch = [];
        $psEventsByMatch   = [];
        $foulEventsByMatch = [];

        if ($matchIds) {
            $goalEvents = $this->db->select('goal_events', [
                '[>]players(scorer)'   => ['scorer_id'   => 'id'],
                '[>]players(assister)' => ['assister_id'  => 'id'],
            ], [
                'goal_events.match_id',
                'goal_events.period',
                'goal_events.event_type',
                'goal_events.sort_order',
                'goal_events.scoring_team_id',
                'goal_events.scorer_id',
                'goal_events.assister_id',
                'scorer.name(scorer_name)',
                'assister.name(assister_name)',
            ], [
                'goal_events.match_id' => $matchIds,
                'ORDER' => ['goal_events.match_id' => 'ASC', 'goal_events.sort_order' => 'ASC'],
            ]);

            // 助っ人マップ: player_id => home_team_id
            $helperMap = [];
            $helpers = $this->db->select('season_players', ['player_id', 'team_id'], [
                'season_id' => $seasonId,
                'is_helper' => 1,
            ]) ?: [];
            foreach ($helpers as $h) {
                $helperMap[(int)$h['player_id']] = (int)$h['team_id'];
            }

            foreach ($goalEvents as $e) {
                $scorerId  = (int)$e['scorer_id'];
                $assisterId= (int)$e['assister_id'];
                $scoringTeamId = (int)$e['scoring_team_id'];
                $e['scorer_is_helper']   = isset($helperMap[$scorerId])   && $helperMap[$scorerId]   !== $scoringTeamId;
                $e['assister_is_helper'] = $assisterId && isset($helperMap[$assisterId]) && $helperMap[$assisterId] !== $scoringTeamId;
                $goalEventsByMatch[$e['match_id']][] = $e;
            }

            $psEvents = $this->db->select('ps_events', [
                '[>]players' => ['player_id' => 'id'],
                '[>]teams'   => ['team_id'   => 'id'],
            ], [
                'ps_events.match_id',
                'ps_events.period',
                'ps_events.team_id',
                'ps_events.result',
                'ps_events.sort_order',
                'players.name(player_name)',
                'teams.short_name(team_short)',
            ], [
                'ps_events.match_id' => $matchIds,
                'ORDER' => ['ps_events.match_id' => 'ASC', 'ps_events.sort_order' => 'ASC'],
            ]);

            foreach ($psEvents as $ps) {
                $psEventsByMatch[$ps['match_id']][] = $ps;
            }

            $foulEvents = $this->db->select('foul_events', [
                '[>]teams' => ['team_id' => 'id'],
            ], [
                'foul_events.match_id',
                'foul_events.period',
                'foul_events.team_id',
                'foul_events.description',
                'foul_events.sort_order',
                'teams.short_name(team_short)',
            ], [
                'foul_events.match_id' => $matchIds,
                'ORDER' => ['foul_events.match_id' => 'ASC', 'foul_events.period' => 'ASC', 'foul_events.sort_order' => 'ASC'],
            ]);

            foreach ($foulEvents as $f) {
                $foulEventsByMatch[$f['match_id']][] = $f;
            }
        }

        // 日付でグループ化
        $grouped = [];
        foreach ($matches as $m) {
            $m['goal_events'] = $goalEventsByMatch[$m['id']] ?? [];
            $m['ps_events']   = $psEventsByMatch[$m['id']] ?? [];
            $m['foul_events'] = $foulEventsByMatch[$m['id']] ?? [];
            $grouped[$m['match_date']][] = $m;
        }

        // 節一覧
        $rounds = $seasonId
            ? $this->db->select('matches', 'round', [
                'season_id' => $seasonId,
                'status'    => 'confirmed',
                'GROUP'     => 'round',
                'ORDER'     => ['round' => 'ASC'],
              ])
            : [];

        // サイドバー用順位（StandingsService で正式計算）
        $standingTeams = $seasonId
            ? (new StandingsService($this->db))->calculate($seasonId)
            : [];

        echo $this->twig->render('public/results.twig', [
            'season'          => $season,
            'seasons'         => $seasons,
            'teams'           => $teams,
            'rounds'          => $rounds,
            'grouped_matches' => $grouped,
            'standing_teams'  => $standingTeams,
            'filter'          => ['season_id' => $seasonId, 'team_id' => $teamId, 'round' => $round],
        ]);
    }

    public function detail(int $id): void
    {
        $match = $this->db->get('matches', '*', ['id' => $id, 'status' => 'confirmed']);
        if (!$match) {
            http_response_code(404);
            echo $this->twig->render('public/404.twig', []);
            return;
        }

        $teamA = $this->db->get('teams', '*', ['id' => $match['team_a_id']]);
        $teamB = $this->db->get('teams', '*', ['id' => $match['team_b_id']]);

        $goalEvents = $this->db->select('goal_events', [
            '[>]players(scorer)'   => ['scorer_id'   => 'id'],
            '[>]players(assister)' => ['assister_id'  => 'id'],
            '[>]teams'             => ['scoring_team_id' => 'id'],
        ], [
            'goal_events.id',
            'goal_events.period',
            'goal_events.event_type',
            'goal_events.sort_order',
            'goal_events.scoring_team_id',
            'goal_events.scorer_id',
            'goal_events.assister_id',
            'scorer.name(scorer_name)',
            'assister.name(assister_name)',
            'teams.name(team_name)',
            'teams.short_name(team_short)',
        ], [
            'goal_events.match_id' => $id,
            'ORDER' => ['goal_events.sort_order' => 'ASC', 'goal_events.id' => 'ASC'],
        ]);

        // 助っ人マップ（このシーズン）
        $helperMap = [];
        $helpers = $this->db->select('season_players', ['player_id', 'team_id'], [
            'season_id' => $match['season_id'],
            'is_helper' => 1,
        ]) ?: [];
        foreach ($helpers as $h) {
            $helperMap[(int)$h['player_id']] = (int)$h['team_id'];
        }
        foreach ($goalEvents as &$e) {
            $scorerId  = (int)$e['scorer_id'];
            $assisterId= (int)$e['assister_id'];
            $scoringTeamId = (int)$e['scoring_team_id'];
            $e['scorer_is_helper']   = isset($helperMap[$scorerId])   && $helperMap[$scorerId]   !== $scoringTeamId;
            $e['assister_is_helper'] = $assisterId && isset($helperMap[$assisterId]) && $helperMap[$assisterId] !== $scoringTeamId;
        }
        unset($e);

        $psEvents = $this->db->select('ps_events', [
            '[>]players' => ['player_id' => 'id'],
            '[>]teams'   => ['team_id'   => 'id'],
        ], [
            'ps_events.id',
            'ps_events.period',
            'ps_events.team_id',
            'ps_events.result',
            'ps_events.sort_order',
            'players.name(player_name)',
            'teams.name(team_name)',
            'teams.short_name(team_short)',
        ], [
            'ps_events.match_id' => $id,
            'ORDER' => ['ps_events.sort_order' => 'ASC', 'ps_events.id' => 'ASC'],
        ]);

        echo $this->twig->render('public/result_detail.twig', [
            'match'       => $match,
            'team_a'      => $teamA,
            'team_b'      => $teamB,
            'goal_events' => $goalEvents,
            'ps_events'   => $psEvents,
        ]);
    }
}
