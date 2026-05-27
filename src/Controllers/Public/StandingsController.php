<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;
use App\Services\StandingsService;

class StandingsController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config,
        private StandingsService $standings
    ) {}

    public function index(): void
    {
        $seasonId = (int)($_GET['season_id'] ?? 0);
        $seasons  = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);

        if (!$seasonId) {
            $active = $this->db->get('seasons', 'id', ['is_active' => 1]);
            $seasonId = $active ? (int)$active : ($seasons[0]['id'] ?? 0);
        }

        $season        = $seasonId ? $this->db->get('seasons', '*', ['id' => $seasonId]) : null;
        $standingsList = $seasonId ? $this->standings->calculate($seasonId) : [];
        $matrixData    = $seasonId ? $this->standings->getHeadToHeadMatrix($seasonId) : ['teams' => [], 'matrix' => []];

        echo $this->twig->render('public/standings.twig', [
            'season'         => $season,
            'seasons'        => $seasons,
            'standings'      => $standingsList,
            'matrix_teams'   => $matrixData['teams'],
            'matrix'         => $matrixData['matrix'],
        ]);
    }
}
