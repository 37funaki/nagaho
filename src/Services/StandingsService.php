<?php

declare(strict_types=1);

namespace App\Services;

use Medoo\Medoo;

class StandingsService
{
    public function __construct(private Medoo $db) {}

    /**
     * シーズンの順位表を返す
     * 順位算出: 勝ち点→勝ち数→負け数→得点→失点→直接対決勝ち数→直接対決得失点差
     */
    public function calculate(int $seasonId): array
    {
        // 確定済み試合のみ
        $matches = $this->db->select('matches', '*', [
            'season_id' => $seasonId,
            'status'    => 'confirmed',
        ]);

        // シーズン登録チーム
        $teams = $this->db->select('season_teams', [
            '[>]teams' => ['team_id' => 'id'],
        ], [
            'teams.id',
            'teams.name',
            'teams.short_name',
            'teams.color_code',
            'teams.color_code_2',
            'teams.logo_path',
        ], [
            'season_teams.season_id' => $seasonId,
        ]);

        if (empty($teams)) return [];

        // チームごとの集計初期値
        $stats = [];
        foreach ($teams as $team) {
            $stats[$team['id']] = [
                'id'          => $team['id'],
                'name'        => $team['name'],
                'short_name'  => $team['short_name'],
                'color_code'  => $team['color_code'],
                'color_code_2'=> $team['color_code_2'] ?? null,
                'logo_path'   => $team['logo_path'],
                'played'      => 0,
                'won'         => 0,
                'drawn'       => 0,
                'lost'        => 0,
                'goals_for'   => 0,
                'goals_against'=> 0,
                'goal_diff'   => 0,
                'points'      => 0,
            ];
        }

        // 試合集計
        foreach ($matches as $m) {
            $aId = (int)$m['team_a_id'];
            $bId = (int)$m['team_b_id'];
            $aScore = (int)$m['team_a_score'];
            $bScore = (int)$m['team_b_score'];

            if (!isset($stats[$aId]) || !isset($stats[$bId])) continue;

            $stats[$aId]['played']++;
            $stats[$bId]['played']++;
            $stats[$aId]['goals_for']    += $aScore;
            $stats[$aId]['goals_against']+= $bScore;
            $stats[$bId]['goals_for']    += $bScore;
            $stats[$bId]['goals_against']+= $aScore;

            if ($aScore > $bScore) {
                $stats[$aId]['won']++;   $stats[$aId]['points'] += 3;
                $stats[$bId]['lost']++;
            } elseif ($aScore < $bScore) {
                $stats[$bId]['won']++;   $stats[$bId]['points'] += 3;
                $stats[$aId]['lost']++;
            } else {
                $stats[$aId]['drawn']++; $stats[$aId]['points']++;
                $stats[$bId]['drawn']++; $stats[$bId]['points']++;
            }
        }

        foreach ($stats as &$s) {
            $s['goal_diff'] = $s['goals_for'] - $s['goals_against'];
        }
        unset($s);

        // 直接対決成績（タイブレーク用）
        $h2h = $this->calcH2H($matches);

        usort($stats, function (array $a, array $b) use ($h2h): int {
            // 1. 勝ち点
            $cmp = $b['points'] <=> $a['points'];
            if ($cmp !== 0) return $cmp;
            // 2. 勝ち数
            $cmp = $b['won'] <=> $a['won'];
            if ($cmp !== 0) return $cmp;
            // 3. 負け数
            $cmp = $a['lost'] <=> $b['lost'];
            if ($cmp !== 0) return $cmp;
            // 4. 得点
            $cmp = $b['goals_for'] <=> $a['goals_for'];
            if ($cmp !== 0) return $cmp;
            // 5. 失点
            $cmp = $a['goals_against'] <=> $b['goals_against'];
            if ($cmp !== 0) return $cmp;
            // 6. 直接対決勝ち数
            $aWins = $h2h[$a['id']][$b['id']]['wins'] ?? 0;
            $bWins = $h2h[$b['id']][$a['id']]['wins'] ?? 0;
            $cmp = $bWins <=> $aWins;
            if ($cmp !== 0) return $cmp;
            // 7. 直接対決得失点差
            $aDiff = ($h2h[$a['id']][$b['id']]['gf'] ?? 0) - ($h2h[$a['id']][$b['id']]['ga'] ?? 0);
            $bDiff = ($h2h[$b['id']][$a['id']]['gf'] ?? 0) - ($h2h[$b['id']][$a['id']]['ga'] ?? 0);
            return $bDiff <=> $aDiff;
        });

        // 順位付け
        foreach ($stats as $rank => &$s) {
            $s['rank'] = $rank + 1;
        }
        unset($s);

        return array_values($stats);
    }

    /**
     * 星取表データを返す
     * matrix[$teamAId][$teamBId] = [
     *   ['section' => 1, 'result' => 'win'|'draw'|'loss', 'scored' => int, 'conceded' => int],
     *   ...
     * ]
     */
    public function getHeadToHeadMatrix(int $seasonId): array
    {
        $standings = $this->calculate($seasonId);
        if (empty($standings)) return ['teams' => [], 'matrix' => []];

        // 確定済み試合のみ
        $matches = $this->db->select('matches', '*', [
            'season_id' => $seasonId,
            'status'    => 'confirmed',
        ]) ?: [];

        // 各試合を両チームの視点でカードに格納（round ASC で節順）
        // $cards[$rowTeam][$colTeam][] = ['round'=>, 'scored'=>, 'conceded'=>]
        $cards = [];
        foreach ($matches as $m) {
            $aId    = (int)$m['team_a_id'];
            $bId    = (int)$m['team_b_id'];
            $aScore = (int)$m['team_a_score'];
            $bScore = (int)$m['team_b_score'];
            $round  = (int)$m['round'];
            // A 視点 (A の行 × B の列)
            $cards[$aId][$bId][] = ['round' => $round, 'scored' => $aScore, 'conceded' => $bScore];
            // B 視点 (B の行 × A の列)
            $cards[$bId][$aId][] = ['round' => $round, 'scored' => $bScore, 'conceded' => $aScore];
        }

        // matrix[$rowId][$colId] = [ ['section'=>1, 'result'=>..., 'scored'=>..., 'conceded'=>...], ... ]
        $matrix = [];
        foreach ($cards as $rowId => $opponents) {
            foreach ($opponents as $colId => $games) {
                // round ASC でソートして第1節・第2節…を確定
                usort($games, fn($x, $y) => $x['round'] <=> $y['round']);
                $entries = [];
                foreach ($games as $sectionIdx => $g) {
                    $scored   = $g['scored'];
                    $conceded = $g['conceded'];
                    if ($scored > $conceded)     $result = 'win';
                    elseif ($scored < $conceded) $result = 'loss';
                    else                         $result = 'draw';
                    $entries[] = [
                        'section'  => $sectionIdx + 1,
                        'result'   => $result,
                        'scored'   => $scored,
                        'conceded' => $conceded,
                    ];
                }
                $matrix[$rowId][$colId] = $entries;
            }
        }

        return ['teams' => $standings, 'matrix' => $matrix];
    }

    private function calcH2H(array $matches): array
    {
        $h2h = [];
        foreach ($matches as $m) {
            $aId    = (int)$m['team_a_id'];
            $bId    = (int)$m['team_b_id'];
            $aScore = (int)$m['team_a_score'];
            $bScore = (int)$m['team_b_score'];

            if (!isset($h2h[$aId][$bId])) {
                $h2h[$aId][$bId] = ['wins' => 0, 'gf' => 0, 'ga' => 0];
            }
            if (!isset($h2h[$bId][$aId])) {
                $h2h[$bId][$aId] = ['wins' => 0, 'gf' => 0, 'ga' => 0];
            }

            $h2h[$aId][$bId]['gf'] += $aScore;
            $h2h[$aId][$bId]['ga'] += $bScore;
            $h2h[$bId][$aId]['gf'] += $bScore;
            $h2h[$bId][$aId]['ga'] += $aScore;

            if ($aScore > $bScore)      $h2h[$aId][$bId]['wins']++;
            elseif ($aScore < $bScore)  $h2h[$bId][$aId]['wins']++;
        }
        return $h2h;
    }
}
