<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;
use App\Services\RankingService;

class TeamPublicController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config,
        private RankingService $ranking
    ) {}

    /**
     * チーム一覧＋詳細（シングルページ、Alpine.jsでタブ切り替え）
     */
    public function index(): void
    {
        $season   = $this->db->get('seasons', '*', ['is_active' => 1]);
        $seasonId = $season ? (int)$season['id'] : 0;

        $preselect = (int)($_GET['team_id'] ?? 0);

        $teams = $this->buildAllTeamsData($seasonId);

        echo $this->twig->render('public/teams.twig', [
            'season'     => $season,
            'teams'      => $teams,
            'teams_json' => json_encode($teams, JSON_UNESCAPED_UNICODE),
            'preselect'  => $preselect,
        ]);
    }

    /**
     * 個別チームページ（/teams/{id} → /teams?team_id={id} へリダイレクト）
     */
    public function detail(int $id): void
    {
        header('Location: ' . $this->config['base_path'] . '/teams?team_id=' . $id);
        exit;
    }

    // ---------------------------------------------------------------

    private function buildAllTeamsData(int $seasonId): array
    {
        $teams = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);
        if (!$teams) return [];

        // 対象シーズンの確定済み試合を一括取得
        $confirmedMatches = $seasonId
            ? $this->db->select('matches', '*', [
                'season_id' => $seasonId,
                'status'    => 'confirmed',
            ])
            : [];

        // チームIDをキーにしたmap
        $teamMap      = [];
        $teamColorMap = [];
        foreach ($teams as $t) {
            $teamMap[(int)$t['id']]      = $t['short_name'];
            $teamColorMap[(int)$t['id']] = $t['color_code'] ?? '#64748b';
        }

        // 得点イベント（normalのみ）を一括取得
        $goalEvents = $seasonId ? $this->getSeasonGoalEvents($seasonId) : [];
        // PSイベントを一括取得
        $psEvents   = $seasonId ? $this->getSeasonPsEvents($seasonId) : [];

        // match_id → 相手チームshort_name・color のマップ（チームA視点・チームB視点）
        $matchOpponent = [];
        foreach ($confirmedMatches as $m) {
            $aId = (int)$m['team_a_id'];
            $bId = (int)$m['team_b_id'];
            $matchOpponent[$m['id']]['a']       = $teamMap[$bId]      ?? '?';
            $matchOpponent[$m['id']]['b']       = $teamMap[$aId]      ?? '?';
            $matchOpponent[$m['id']]['a_color'] = $teamColorMap[$bId] ?? '#64748b';
            $matchOpponent[$m['id']]['b_color'] = $teamColorMap[$aId] ?? '#64748b';
            $matchOpponent[$m['id']]['team_a']  = $aId;
            $matchOpponent[$m['id']]['date']     = $m['match_date'];
        }

        // goal_events を scorer_id / assister_id でインデックス化
        $goalsByScorer   = [];
        $goalsByAssister = [];
        foreach ($goalEvents as $ge) {
            $goalsByScorer[(int)$ge['scorer_id']][] = $ge;
            if (!empty($ge['assister_id'])) {
                $goalsByAssister[(int)$ge['assister_id']][] = $ge;
            }
        }

        // ps_events を player_id でインデックス化
        $psByPlayer = [];
        foreach ($psEvents as $ps) {
            $psByPlayer[(int)$ps['player_id']][] = $ps;
        }

        // 全チームデータを構築
        $result = [];
        foreach ($teams as $t) {
            $teamId = (int)$t['id'];

            // シーズン所属選手
            $players = $seasonId
                ? $this->db->select('season_players', [
                    '[>]players' => ['player_id' => 'id'],
                ], [
                    'players.id',
                    'players.name',
                    'players.gender',
                    'season_players.number',
                    'season_players.position',
                    'season_players.role',
                    'season_players.team_id',
                ], [
                    'season_players.season_id' => $seasonId,
                    'season_players.team_id'   => $teamId,
                    'ORDER' => ['season_players.number' => 'ASC'],
                ])
                : [];

            // 各選手のstats構築
            $playersWithStats = [];
            foreach ($players as $p) {
                $playerId = (int)$p['id'];

                $goals   = $goalsByScorer[$playerId]   ?? [];
                $assists = $goalsByAssister[$playerId] ?? [];
                $ps      = $psByPlayer[$playerId]      ?? [];

                $goalDetails = array_map(function ($ge) use ($matchOpponent, $teamId, $teamMap, $teamColorMap) {
                    $mid = (int)$ge['match_id'];
                    $info = $matchOpponent[$mid] ?? null;
                    $scoringTeamId = (int)$ge['scoring_team_id'];
                    $isHelper = $scoringTeamId !== $teamId;
                    if ($isHelper) {
                        $helpedTeam    = $teamMap[$scoringTeamId] ?? '?';
                        $opponent      = $info ? ($info['team_a'] === $scoringTeamId ? $info['a']       : $info['b'])       : '?';
                        $opponentColor = $info ? ($info['team_a'] === $scoringTeamId ? $info['a_color'] : $info['b_color']) : '#64748b';
                    } else {
                        $helpedTeam    = null;
                        $opponent      = $info ? ($info['team_a'] === $teamId ? $info['a']       : $info['b'])       : '?';
                        $opponentColor = $info ? ($info['team_a'] === $teamId ? $info['a_color'] : $info['b_color']) : '#64748b';
                    }
                    return [
                        'date'          => $info ? date('n/j', strtotime($info['date'])) : '-',
                        'opponent'      => $opponent,
                        'opponentColor' => $opponentColor,
                        'isHelper'      => $isHelper,
                        'helpedTeam'    => $helpedTeam,
                    ];
                }, $goals);

                $assistDetails = array_map(function ($ge) use ($matchOpponent, $teamId, $teamMap, $teamColorMap) {
                    $mid = (int)$ge['match_id'];
                    $info = $matchOpponent[$mid] ?? null;
                    $scoringTeamId = (int)$ge['scoring_team_id'];
                    $isHelper = $scoringTeamId !== $teamId;
                    if ($isHelper) {
                        $helpedTeam    = $teamMap[$scoringTeamId] ?? '?';
                        $opponent      = $info ? ($info['team_a'] === $scoringTeamId ? $info['a']       : $info['b'])       : '?';
                        $opponentColor = $info ? ($info['team_a'] === $scoringTeamId ? $info['a_color'] : $info['b_color']) : '#64748b';
                    } else {
                        $helpedTeam    = null;
                        $opponent      = $info ? ($info['team_a'] === $teamId ? $info['a']       : $info['b'])       : '?';
                        $opponentColor = $info ? ($info['team_a'] === $teamId ? $info['a_color'] : $info['b_color']) : '#64748b';
                    }
                    return [
                        'date'          => $info ? date('n/j', strtotime($info['date'])) : '-',
                        'opponent'      => $opponent,
                        'opponentColor' => $opponentColor,
                        'isHelper'      => $isHelper,
                        'helpedTeam'    => $helpedTeam,
                    ];
                }, $assists);

                $psDetails = array_map(function ($ps) use ($matchOpponent, $teamId, $teamMap, $teamColorMap) {
                    $mid = (int)$ps['match_id'];
                    $info = $matchOpponent[$mid] ?? null;
                    $psTeamId = (int)$ps['team_id'];
                    $isHelper = $psTeamId !== $teamId;
                    if ($isHelper) {
                        $helpedTeam    = $teamMap[$psTeamId] ?? '?';
                        $opponent      = $info ? ($info['team_a'] === $psTeamId ? $info['a']       : $info['b'])       : '?';
                        $opponentColor = $info ? ($info['team_a'] === $psTeamId ? $info['a_color'] : $info['b_color']) : '#64748b';
                    } else {
                        $helpedTeam    = null;
                        $opponent      = $info ? ($info['team_a'] === $teamId ? $info['a']       : $info['b'])       : '?';
                        $opponentColor = $info ? ($info['team_a'] === $teamId ? $info['a_color'] : $info['b_color']) : '#64748b';
                    }
                    return [
                        'date'          => $info ? date('n/j', strtotime($info['date'])) : '-',
                        'opponent'      => $opponent,
                        'opponentColor' => $opponentColor,
                        'isGoal'        => $ps['result'] === 'success',
                        'isHelper'      => $isHelper,
                        'helpedTeam'    => $helpedTeam,
                    ];
                }, $ps);

                // 通算
                $career = $this->ranking->playerStats($playerId);

                $playersWithStats[] = [
                    'id'       => $playerId,
                    'number'   => $p['number'] ?? '',
                    'name'     => $p['name'],
                    'gender'   => $p['gender'],
                    'position' => $p['position'] ?? 'other',
                    'role'     => $p['role'] ?? '',
                    'stats'    => [
                        'currentGoals'   => count($goals),
                        'currentAssists' => count($assists),
                        'totalGoals'     => $career['goals'],
                        'totalAssists'   => $career['assists'],
                        'goalDetails'    => $goalDetails,
                        'assistDetails'  => $assistDetails,
                        'psDetails'      => $psDetails,
                    ],
                ];
            }

            try {
                $photos = $this->db->select('team_photos', ['id', 'photo_path', 'sort_order'], [
                    'team_id' => $teamId,
                    'ORDER'   => ['sort_order' => 'ASC', 'id' => 'ASC'],
                ]) ?: [];
            } catch (\Exception $e) {
                $photos = [];
            }

            $videos = [];
            try {
                $rawVideos = $this->db->select('team_videos', ['title', 'youtube_url', 'sort_order'], [
                    'team_id' => $teamId,
                    'ORDER'   => ['sort_order' => 'ASC'],
                ]) ?: [];
                foreach ($rawVideos as $rv) {
                    $videos[] = [
                        'title'     => $rv['title'],
                        'embedUrl'  => \App\Helpers\YouTubeHelper::embedUrl($rv['youtube_url']),
                    ];
                }
            } catch (\Exception $e) {}

            $result[] = [
                'id'             => $teamId,
                'name'           => $t['name'],
                'shortName'      => $t['short_name'],
                'color'          => $t['color_code'],
                'color2'         => $t['color_code_2'] ?? '',
                'logo_path'      => $t['logo_path'] ?? null,
                'foundedYear'    => $t['founded_year'] ?? null,
                'representative' => $t['representative'] ?? null,
                'description'    => $t['description'] ?? null,
                'sns'            => [
                    'twitter'   => $t['sns_twitter']   ?? null,
                    'instagram' => $t['sns_instagram'] ?? null,
                    'website'   => $t['sns_website']   ?? null,
                ],
                'players'        => $playersWithStats,
                'photos'         => $photos,
                'videos'         => $videos,
            ];
        }

        return $result;
    }

    private function getSeasonGoalEvents(int $seasonId): array
    {
        return $this->db->select('goal_events', [
            '[>]matches' => ['match_id' => 'id'],
        ], [
            'goal_events.id',
            'goal_events.match_id',
            'goal_events.scorer_id',
            'goal_events.assister_id',
            'goal_events.scoring_team_id',
        ], [
            'matches.season_id'     => $seasonId,
            'matches.status'        => 'confirmed',
            'goal_events.event_type'=> 'normal',
        ]);
    }

    private function getSeasonPsEvents(int $seasonId): array
    {
        return $this->db->select('ps_events', [
            '[>]matches' => ['match_id' => 'id'],
        ], [
            'ps_events.id',
            'ps_events.match_id',
            'ps_events.player_id',
            'ps_events.team_id',
            'ps_events.result',
        ], [
            'matches.season_id' => $seasonId,
            'matches.status'    => 'confirmed',
        ]);
    }
}
