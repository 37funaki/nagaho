<?php

declare(strict_types=1);

namespace App\Services;

use Medoo\Medoo;

class RankingService
{
    public function __construct(private Medoo $db) {}

    /**
     * 得点ランキング（confirmed試合のみ）
     */
    public function scorers(int $seasonId, int $limit = 20): array
    {
        $sql = "
            SELECT
                p.id,
                p.name,
                p.gender,
                t.name  AS team_name,
                t.short_name AS team_short,
                t.logo_path AS team_logo_path,
                t.color_code AS team_color,
                sp.number,
                COUNT(ge.id) AS goals
            FROM goal_events ge
            JOIN matches m      ON m.id = ge.match_id
            JOIN players p      ON p.id = ge.scorer_id
            LEFT JOIN season_players sp ON sp.player_id = p.id AND sp.season_id = m.season_id
            LEFT JOIN teams t   ON t.id  = sp.team_id
            WHERE m.season_id = :sid
              AND m.status    = 'confirmed'
              AND ge.event_type = 'normal'
            GROUP BY p.id, p.name, p.gender, t.name, t.short_name, t.logo_path, t.color_code, sp.number
            ORDER BY goals DESC, p.name ASC
            LIMIT :lim
        ";
        return $this->db->query($sql, [':sid' => $seasonId, ':lim' => $limit])->fetchAll();
    }

    /**
     * アシストランキング
     */
    public function assisters(int $seasonId, int $limit = 20): array
    {
        $sql = "
            SELECT
                p.id,
                p.name,
                p.gender,
                t.name  AS team_name,
                t.short_name AS team_short,
                t.logo_path AS team_logo_path,
                t.color_code AS team_color,
                sp.number,
                COUNT(ge.id) AS assists
            FROM goal_events ge
            JOIN matches m      ON m.id = ge.match_id
            JOIN players p      ON p.id = ge.assister_id
            LEFT JOIN season_players sp ON sp.player_id = p.id AND sp.season_id = m.season_id
            LEFT JOIN teams t   ON t.id  = sp.team_id
            WHERE m.season_id = :sid
              AND m.status    = 'confirmed'
              AND ge.assister_id IS NOT NULL
              AND ge.event_type = 'normal'
            GROUP BY p.id, p.name, p.gender, t.name, t.short_name, t.logo_path, t.color_code, sp.number
            ORDER BY assists DESC, p.name ASC
            LIMIT :lim
        ";
        return $this->db->query($sql, [':sid' => $seasonId, ':lim' => $limit])->fetchAll();
    }

    /**
     * 総ポイント（得点+アシスト）ランキング
     */
    public function points(int $seasonId, int $limit = 20): array
    {
        $sql = "
            SELECT
                p.id,
                p.name,
                p.gender,
                t.name  AS team_name,
                t.short_name AS team_short,
                t.logo_path AS team_logo_path,
                t.color_code AS team_color,
                sp.number,
                COALESCE(g.goals, 0)   AS goals,
                COALESCE(a.assists, 0) AS assists,
                COALESCE(g.goals, 0) + COALESCE(a.assists, 0) AS total_points
            FROM players p
            LEFT JOIN season_players sp ON sp.player_id = p.id AND sp.season_id = :sid
            LEFT JOIN teams t           ON t.id = sp.team_id
            LEFT JOIN (
                SELECT ge.scorer_id AS player_id, COUNT(*) AS goals
                FROM goal_events ge
                JOIN matches m ON m.id = ge.match_id
                WHERE m.season_id = :sid2 AND m.status = 'confirmed' AND ge.event_type = 'normal'
                GROUP BY ge.scorer_id
            ) g ON g.player_id = p.id
            LEFT JOIN (
                SELECT ge.assister_id AS player_id, COUNT(*) AS assists
                FROM goal_events ge
                JOIN matches m ON m.id = ge.match_id
                WHERE m.season_id = :sid3 AND m.status = 'confirmed' AND ge.assister_id IS NOT NULL AND ge.event_type = 'normal'
                GROUP BY ge.assister_id
            ) a ON a.player_id = p.id
            WHERE sp.season_id = :sid4
              AND (COALESCE(g.goals,0) + COALESCE(a.assists,0)) > 0
            ORDER BY total_points DESC, goals DESC, p.name ASC
            LIMIT :lim
        ";
        return $this->db->query($sql, [
            ':sid'  => $seasonId,
            ':sid2' => $seasonId,
            ':sid3' => $seasonId,
            ':sid4' => $seasonId,
            ':lim'  => $limit,
        ])->fetchAll();
    }

    /**
     * PSランキング（最低試行回数フィルタ付き）
     */
    public function psRanking(int $seasonId, int $minAttempts = 2, int $limit = 20): array
    {
        $sql = "
            SELECT
                p.id,
                p.name,
                p.gender,
                t.name  AS team_name,
                t.short_name AS team_short,
                t.logo_path AS team_logo_path,
                t.color_code AS team_color,
                sp.number,
                COUNT(*) AS attempts,
                SUM(CASE WHEN ps.result = 'success' THEN 1 ELSE 0 END) AS successes,
                ROUND(
                    SUM(CASE WHEN ps.result = 'success' THEN 1 ELSE 0 END) * 100.0 / COUNT(*),
                    1
                ) AS success_rate
            FROM ps_events ps
            JOIN matches m      ON m.id = ps.match_id
            JOIN players p      ON p.id = ps.player_id
            LEFT JOIN season_players sp ON sp.player_id = p.id AND sp.season_id = m.season_id
            LEFT JOIN teams t   ON t.id = sp.team_id
            WHERE m.season_id = :sid
              AND m.status    = 'confirmed'
            GROUP BY p.id, p.name, p.gender, t.name, t.short_name, t.logo_path, t.color_code, sp.number
            HAVING attempts >= :min_att
            ORDER BY success_rate DESC, successes DESC, attempts DESC
            LIMIT :lim
        ";
        return $this->db->query($sql, [
            ':sid'     => $seasonId,
            ':min_att' => $minAttempts,
            ':lim'     => $limit,
        ])->fetchAll();
    }

    /**
     * レディースランキング（gender=female、ladies_points = goals + assists、上位N位）
     */
    public function ladies(int $seasonId, int $limit = 3): array
    {
        $sql = "
            SELECT
                p.id,
                p.name,
                t.name  AS team_name,
                t.short_name AS team_short,
                t.logo_path AS team_logo_path,
                t.color_code AS team_color,
                sp.number,
                COALESCE(g.goals, 0)   AS goals,
                COALESCE(a.assists, 0) AS assists,
                COALESCE(g.goals, 0) + COALESCE(a.assists, 0) AS ladies_points
            FROM players p
            LEFT JOIN season_players sp ON sp.player_id = p.id AND sp.season_id = :sid
            LEFT JOIN teams t           ON t.id = sp.team_id
            LEFT JOIN (
                SELECT ge.scorer_id AS player_id, COUNT(*) AS goals
                FROM goal_events ge
                JOIN matches m ON m.id = ge.match_id
                WHERE m.season_id = :sid2 AND m.status = 'confirmed' AND ge.event_type = 'normal'
                GROUP BY ge.scorer_id
            ) g ON g.player_id = p.id
            LEFT JOIN (
                SELECT ge.assister_id AS player_id, COUNT(*) AS assists
                FROM goal_events ge
                JOIN matches m ON m.id = ge.match_id
                WHERE m.season_id = :sid3 AND m.status = 'confirmed' AND ge.assister_id IS NOT NULL AND ge.event_type = 'normal'
                GROUP BY ge.assister_id
            ) a ON a.player_id = p.id
            WHERE p.gender = 'female'
              AND sp.season_id = :sid4
              AND (COALESCE(g.goals, 0) + COALESCE(a.assists, 0)) > 0
            ORDER BY ladies_points DESC, goals DESC, p.name ASC
            LIMIT :lim
        ";
        return $this->db->query($sql, [
            ':sid'  => $seasonId,
            ':sid2' => $seasonId,
            ':sid3' => $seasonId,
            ':sid4' => $seasonId,
            ':lim'  => $limit,
        ])->fetchAll();
    }

    /**
     * 選手個人成績（全シーズン通算またはシーズン指定）
     */
    public function playerStats(int $playerId, ?int $seasonId = null): array
    {
        $seasonCond = $seasonId ? "AND m.season_id = {$seasonId}" : '';

        $goalsSql = "
            SELECT COUNT(*) AS cnt FROM goal_events ge
            JOIN matches m ON m.id = ge.match_id
            WHERE ge.scorer_id = :pid AND m.status = 'confirmed' AND ge.event_type = 'normal' {$seasonCond}
        ";
        $assistsSql = "
            SELECT COUNT(*) AS cnt FROM goal_events ge
            JOIN matches m ON m.id = ge.match_id
            WHERE ge.assister_id = :pid AND m.status = 'confirmed' AND ge.event_type = 'normal' {$seasonCond}
        ";
        $psAttemptsSql = "
            SELECT COUNT(*) AS cnt FROM ps_events ps
            JOIN matches m ON m.id = ps.match_id
            WHERE ps.player_id = :pid AND m.status = 'confirmed' {$seasonCond}
        ";
        $psSuccessSql = "
            SELECT COUNT(*) AS cnt FROM ps_events ps
            JOIN matches m ON m.id = ps.match_id
            WHERE ps.player_id = :pid AND ps.result = 'success' AND m.status = 'confirmed' {$seasonCond}
        ";

        $goalsRecorded   = (int)($this->db->query($goalsSql,      [':pid' => $playerId])->fetch()['cnt'] ?? 0);
        $assistsRecorded = (int)($this->db->query($assistsSql,    [':pid' => $playerId])->fetch()['cnt'] ?? 0);
        $psAttempts      = (int)($this->db->query($psAttemptsSql, [':pid' => $playerId])->fetch()['cnt'] ?? 0);
        $psSuccess       = (int)($this->db->query($psSuccessSql,  [':pid' => $playerId])->fetch()['cnt'] ?? 0);

        // 全シーズン通算のときだけ移行前オフセットを加算
        $goalsOffset   = 0;
        $assistsOffset = 0;
        if ($seasonId === null) {
            $p = $this->db->get('players', ['career_goals_offset', 'career_assists_offset'], ['id' => $playerId]);
            $goalsOffset   = (int)($p['career_goals_offset']   ?? 0);
            $assistsOffset = (int)($p['career_assists_offset'] ?? 0);
        }

        $goals   = $goalsRecorded   + $goalsOffset;
        $assists = $assistsRecorded + $assistsOffset;

        return [
            'goals'          => $goals,
            'assists'        => $assists,
            'points'         => $goals + $assists,
            'goals_recorded' => $goalsRecorded,
            'goals_offset'   => $goalsOffset,
            'ps_attempts'    => $psAttempts,
            'ps_successes'   => $psSuccess,
            'ps_rate'        => $psAttempts > 0 ? round($psSuccess * 100 / $psAttempts, 1) : 0.0,
        ];
    }

    /**
     * DFランキング（失点の少ないチーム順）
     */
    public function dfRanking(int $seasonId): array
    {
        $sql = "
            SELECT
                t.id,
                t.name  AS team_name,
                t.short_name AS team_short,
                t.logo_path  AS team_logo_path,
                t.color_code AS team_color,
                COUNT(*)     AS played,
                SUM(CASE WHEN m.team_a_id = t.id THEN m.team_b_score ELSE m.team_a_score END) AS goals_against,
                SUM(CASE WHEN m.team_a_id = t.id THEN m.team_a_score ELSE m.team_b_score END) AS goals_for
            FROM teams t
            INNER JOIN matches m
                ON (m.team_a_id = t.id OR m.team_b_id = t.id)
                AND m.season_id = :sid
                AND m.status    = 'confirmed'
            GROUP BY t.id, t.name, t.short_name, t.logo_path, t.color_code
            HAVING played > 0
            ORDER BY goals_against ASC, played DESC, goals_for DESC
        ";
        return $this->db->query($sql, [':sid' => $seasonId])->fetchAll();
    }

    /**
     * フェアプレーランキング（ファール数の少ないチーム順）
     */
    public function fairPlayRanking(int $seasonId): array
    {
        $sql = "
            SELECT
                t.id,
                t.name  AS team_name,
                t.short_name AS team_short,
                t.logo_path  AS team_logo_path,
                t.color_code AS team_color,
                COUNT(DISTINCT m.id) AS played,
                COUNT(fe.id)         AS fouls
            FROM teams t
            INNER JOIN matches m
                ON (m.team_a_id = t.id OR m.team_b_id = t.id)
                AND m.season_id = :sid
                AND m.status    = 'confirmed'
            LEFT JOIN foul_events fe
                ON fe.match_id = m.id
                AND fe.team_id = t.id
            GROUP BY t.id, t.name, t.short_name, t.logo_path, t.color_code
            HAVING played > 0
            ORDER BY fouls ASC, played DESC
        ";
        return $this->db->query($sql, [':sid' => $seasonId])->fetchAll();
    }

    /**
     * チーム通算成績（チームページ用）
     */
    public function teamCareerStats(int $teamId): array
    {
        $sql = "
            SELECT
                COUNT(*) AS played,
                SUM(CASE
                    WHEN (team_a_id = :tid AND team_a_score > team_b_score)
                      OR (team_b_id = :tid2 AND team_b_score > team_a_score) THEN 1 ELSE 0 END) AS won,
                SUM(CASE
                    WHEN team_a_score = team_b_score THEN 1 ELSE 0 END) AS drawn,
                SUM(CASE
                    WHEN (team_a_id = :tid3 AND team_a_score < team_b_score)
                      OR (team_b_id = :tid4 AND team_b_score < team_a_score) THEN 1 ELSE 0 END) AS lost,
                SUM(CASE WHEN team_a_id = :tid5 THEN team_a_score ELSE team_b_score END) AS goals_for,
                SUM(CASE WHEN team_a_id = :tid6 THEN team_b_score ELSE team_a_score END) AS goals_against
            FROM matches
            WHERE (team_a_id = :tid7 OR team_b_id = :tid8)
              AND status = 'confirmed'
        ";
        $row = $this->db->query($sql, [
            ':tid'  => $teamId, ':tid2' => $teamId,
            ':tid3' => $teamId, ':tid4' => $teamId,
            ':tid5' => $teamId, ':tid6' => $teamId,
            ':tid7' => $teamId, ':tid8' => $teamId,
        ])->fetch();

        $row = $row ?: [];
        $played = (int)($row['played'] ?? 0);
        $won    = (int)($row['won'] ?? 0);
        $drawn  = (int)($row['drawn'] ?? 0);
        $lost   = (int)($row['lost'] ?? 0);

        return [
            'played'        => $played,
            'won'           => $won,
            'drawn'         => $drawn,
            'lost'          => $lost,
            'goals_for'     => (int)($row['goals_for'] ?? 0),
            'goals_against' => (int)($row['goals_against'] ?? 0),
            'points'        => $won * 3 + $drawn,
        ];
    }
}
