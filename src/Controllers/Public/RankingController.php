<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;
use App\Services\RankingService;

class RankingController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config,
        private RankingService $ranking
    ) {}

    /** 密集ランク（1,1,2,2,3,3,3）をrank フィールドとして付与 */
    private function addRanks(array $items, string $scoreKey): array
    {
        $rank      = 0;
        $prevScore = null;
        foreach ($items as &$item) {
            $score = (float)($item[$scoreKey] ?? 0);
            if ($score !== $prevScore) {
                $rank++;
                $prevScore = $score;
            }
            $item['rank'] = $rank;
        }
        unset($item);
        return $items;
    }

    /** rank <= maxRank の選手のみ返す */
    private function topRanks(array $items, int $maxRank = 3): array
    {
        return array_values(array_filter($items, fn($item) => ($item['rank'] ?? 99) <= $maxRank));
    }

    public function index(): void
    {
        $seasonId = (int)($_GET['season_id'] ?? 0);
        $seasons  = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);

        if (!$seasonId) {
            $active   = $this->db->get('seasons', 'id', ['is_active' => 1]);
            $seasonId = $active ? (int)$active : ($seasons[0]['id'] ?? 0);
        }

        $season = $seasonId ? $this->db->get('seasons', '*', ['id' => $seasonId]) : null;

        $psMinAttempts = (int)($this->db->get('settings', 'value', ['key' => 'ps_min_attempts']) ?? $this->config['ranking']['ps_min_attempts']);
        $ladiesLimit   = (int)($this->db->get('settings', 'value', ['key' => 'ladies_ranking_limit']) ?? $this->config['ranking']['ladies_limit']);

        // 多めに取得してから同点処理・上位3位フィルター
        $scorers   = $seasonId ? $this->topRanks($this->addRanks($this->ranking->scorers($seasonId, 50),   'goals'))         : [];
        $assisters = $seasonId ? $this->topRanks($this->addRanks($this->ranking->assisters($seasonId, 50), 'assists'))       : [];
        $points    = $seasonId ? $this->topRanks($this->addRanks($this->ranking->points($seasonId, 50),    'total_points'))  : [];
        $ps        = $seasonId ? $this->topRanks($this->addRanks($this->ranking->psRanking($seasonId, $psMinAttempts, 50), 'success_rate')) : [];
        $ladies    = $seasonId ? $this->topRanks($this->addRanks($this->ranking->ladies($seasonId, 50),    'ladies_points')) : [];

        // チームランキング（全チーム表示）
        $dfRanking        = $seasonId ? $this->addRanks($this->ranking->dfRanking($seasonId),        'goals_against') : [];
        $fairPlayRanking  = $seasonId ? $this->addRanks($this->ranking->fairPlayRanking($seasonId),  'fouls')         : [];

        echo $this->twig->render('public/ranking.twig', [
            'season'           => $season,
            'seasons'          => $seasons,
            'scorers'          => $scorers,
            'assisters'        => $assisters,
            'points'           => $points,
            'ps'               => $ps,
            'ladies'           => $ladies,
            'df_ranking'       => $dfRanking,
            'fair_play_ranking' => $fairPlayRanking,
            'ps_min_attempts'  => $psMinAttempts,
        ]);
    }
}
