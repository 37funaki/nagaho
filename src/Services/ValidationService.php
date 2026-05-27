<?php

declare(strict_types=1);

namespace App\Services;

use Medoo\Medoo;

class ValidationService
{
    public function __construct(private Medoo $db) {}

    /**
     * 試合結果入力のバリデーション
     */
    public function validateMatchResult(array $match, array $post): array
    {
        $errors = [];

        $goals    = $post['goals'] ?? [];
        $psEvents = $post['ps']    ?? [];

        $seasonId = (int)$match['season_id'];
        $teamAId  = (int)$match['team_a_id'];
        $teamBId  = (int)$match['team_b_id'];

        // 各チームのシーズン登録選手IDをキャッシュ
        $teamAPlayerIds  = $this->getSeasonPlayerIds($seasonId, $teamAId);
        $teamBPlayerIds  = $this->getSeasonPlayerIds($seasonId, $teamBId);
        $helperPlayerIds = $this->getSeasonHelperIds($seasonId);

        foreach ($goals as $i => $g) {
            if (empty($g['scorer_id'])) continue;

            $row       = $i + 1;
            $scorerId  = (int)$g['scorer_id'];
            $teamId    = (int)($g['scoring_team_id'] ?? 0);
            $assisterId= !empty($g['assister_id']) ? (int)$g['assister_id'] : null;

            // scoring_team は試合チームのいずれか
            if (!in_array($teamId, [$teamAId, $teamBId], true)) {
                $errors["goal_{$i}_team"] = "{$row}行目: 得点チームが不正です。";
            }

            // 得点者はチーム所属選手 or 助っ人
            $teamPlayerIds = ($teamId === $teamAId) ? $teamAPlayerIds : $teamBPlayerIds;
            $validIds = array_unique(array_merge($teamPlayerIds, $helperPlayerIds));
            if (!in_array($scorerId, $validIds, true)) {
                $errors["goal_{$i}_scorer"] = "{$row}行目: 得点者はチームの所属選手から選択してください。";
            }

            // アシスト者もチーム所属 or 助っ人
            if ($assisterId !== null) {
                if (!in_array($assisterId, $validIds, true)) {
                    $errors["goal_{$i}_assister"] = "{$row}行目: アシスト者はチームの所属選手から選択してください。";
                }
                if ($assisterId === $scorerId) {
                    $errors["goal_{$i}_assister_same"] = "{$row}行目: 得点者とアシスト者は異なる選手を選択してください。";
                }
            }
        }

        // PSイベント検証
        foreach ($psEvents as $i => $ps) {
            if (empty($ps['player_id'])) continue;

            $row      = $i + 1;
            $playerId = (int)$ps['player_id'];
            $teamId   = (int)($ps['team_id'] ?? 0);

            if (!in_array($teamId, [$teamAId, $teamBId], true)) {
                $errors["ps_{$i}_team"] = "PS {$row}行目: チームが不正です。";
            }

            $teamPlayerIds = ($teamId === $teamAId) ? $teamAPlayerIds : $teamBPlayerIds;
            $validIds = array_unique(array_merge($teamPlayerIds, $helperPlayerIds));
            if (!in_array($playerId, $validIds, true)) {
                $errors["ps_{$i}_player"] = "PS {$row}行目: 選手はチームの所属選手から選択してください。";
            }
        }

        return $errors;
    }

    private function getSeasonPlayerIds(int $seasonId, int $teamId): array
    {
        $rows = $this->db->select('season_players', 'player_id', [
            'season_id' => $seasonId,
            'team_id'   => $teamId,
        ]);
        return array_map('intval', $rows);
    }

    private function getSeasonHelperIds(int $seasonId): array
    {
        $rows = $this->db->select('season_players', 'player_id', [
            'season_id' => $seasonId,
            'is_helper' => 1,
        ]);
        return array_map('intval', $rows);
    }
}
