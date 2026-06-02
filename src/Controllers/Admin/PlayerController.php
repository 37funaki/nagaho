<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class PlayerController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
    }

    public function index(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $seasonId = (int)($_GET['season_id'] ?? 0);
        $teamId   = (int)($_GET['team_id']   ?? 0);
        $seasons  = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);

        if (!$seasonId) {
            $active   = $this->db->get('seasons', 'id', ['is_active' => 1]);
            $seasonId = $active ? (int)$active : ($seasons[0]['id'] ?? 0);
        }

        // そのシーズンに所属するチーム一覧
        $teams = $seasonId
            ? $this->db->select('season_teams', [
                '[>]teams' => ['team_id' => 'id'],
            ], ['teams.id', 'teams.name', 'teams.short_name', 'teams.color_code'], [
                'season_teams.season_id' => $seasonId,
                'ORDER' => ['teams.name' => 'ASC'],
            ])
            : [];

        // チーム未指定の場合は最初のチームを選択
        if (!$teamId && count($teams) > 0) {
            $teamId = (int)$teams[0]['id'];
        }

        // 選択チームの選手一覧
        $players = [];
        if ($seasonId && $teamId) {
            $players = $this->db->select('season_players', [
                '[>]players' => ['player_id' => 'id'],
            ], [
                'players.id',
                'players.name',
                'players.name_kana',
                'players.gender',
                'season_players.number',
                'season_players.position',
                'season_players.role',
            ], [
                'season_players.season_id' => $seasonId,
                'season_players.team_id'   => $teamId,
                'ORDER' => ['season_players.number' => 'ASC'],
            ]);
        }

        echo $this->twig->render('admin/players/index.twig', [
            'players'       => $players,
            'seasons'       => $seasons,
            'teams'         => $teams,
            'active_season' => $seasonId,
            'active_team'   => $teamId,
            'flash'         => $this->getFlash(),
        ]);
    }

    public function create(): void
    {
        $this->requireEditor();

        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
        $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);

        echo $this->twig->render('admin/players/form.twig', [
            'player'  => null,
            'seasons' => $seasons,
            'teams'   => $teams,
            'errors'  => [],
        ]);
    }

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
            $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);
            echo $this->twig->render('admin/players/form.twig', [
                'player'  => $data,
                'seasons' => $seasons,
                'teams'   => $teams,
                'errors'  => $errors,
            ]);
            return;
        }

        $this->db->insert('players', [
            'name'                 => $data['name'],
            'name_kana'            => $data['name_kana'] ?: null,
            'gender'               => $data['gender'],
            'birth_year'           => $data['birth_year'] ?: null,
            'career_goals_offset'  => $data['career_goals_offset'],
            'career_assists_offset'=> $data['career_assists_offset'],
        ]);
        $playerId = $this->db->id();

        if (!empty($data['season_id']) && !empty($data['team_id'])) {
            $this->db->insert('season_players', [
                'season_id' => $data['season_id'],
                'player_id' => $playerId,
                'team_id'   => $data['team_id'],
                'number'    => $data['number']    ?: null,
                'position'  => $data['position']  ?: null,
                'role'      => $data['role']       ?: null,
                'is_helper' => $data['is_helper'],
            ]);
        }

        $_SESSION['flash']['success'] = '選手を登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/players?season_id=' . $data['season_id'] . '&team_id=' . $data['team_id']);
        exit;
    }

    public function edit(int $id): void
    {
        $this->requireEditor();
        $player  = $this->findOrFail($id);
        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
        $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);

        // 現在のシーズン所属を取得（アクティブ優先、なければ最新のシーズン）
        $activeSeason = $this->db->get('seasons', 'id', ['is_active' => 1]);
        $seasonPlayer = $activeSeason
            ? $this->db->get('season_players', '*', [
                'season_id' => $activeSeason,
                'player_id' => $id,
            ])
            : null;
        if (!$seasonPlayer) {
            $seasonPlayer = $this->db->get('season_players', '*', [
                'player_id' => $id,
                'ORDER'     => ['id' => 'DESC'],
            ]);
        }

        echo $this->twig->render('admin/players/form.twig', [
            'player'        => $player,
            'season_player' => $seasonPlayer,
            'seasons'       => $seasons,
            'teams'         => $teams,
            'errors'        => [],
        ]);
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
            $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);
            $data['id'] = $id;
            echo $this->twig->render('admin/players/form.twig', [
                'player'  => $data,
                'seasons' => $seasons,
                'teams'   => $teams,
                'errors'  => $errors,
            ]);
            return;
        }

        $this->db->update('players', [
            'name'                 => $data['name'],
            'name_kana'            => $data['name_kana'] ?: null,
            'gender'               => $data['gender'],
            'birth_year'           => $data['birth_year'] ?: null,
            'career_goals_offset'  => $data['career_goals_offset'],
            'career_assists_offset'=> $data['career_assists_offset'],
        ], ['id' => $id]);

        if (!empty($data['season_id']) && !empty($data['team_id'])) {
            $existing = $this->db->has('season_players', [
                'season_id' => $data['season_id'],
                'player_id' => $id,
            ]);
            if ($existing) {
                $this->db->update('season_players', [
                    'team_id'   => $data['team_id'],
                    'number'    => $data['number']    ?: null,
                    'position'  => $data['position']  ?: null,
                    'role'      => $data['role']       ?: null,
                    'is_helper' => $data['is_helper'],
                ], [
                    'season_id' => $data['season_id'],
                    'player_id' => $id,
                ]);
            } else {
                $this->db->insert('season_players', [
                    'season_id' => $data['season_id'],
                    'player_id' => $id,
                    'team_id'   => $data['team_id'],
                    'number'    => $data['number']    ?: null,
                    'position'  => $data['position']  ?: null,
                    'role'      => $data['role']       ?: null,
                    'is_helper' => $data['is_helper'],
                ]);
            }
        }

        $_SESSION['flash']['success'] = '選手を更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/players?season_id=' . $data['season_id'] . '&team_id=' . $data['team_id']);
        exit;
    }

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $seasonId = (int)($_POST['season_id'] ?? 0);
        $teamId   = (int)($_POST['team_id']   ?? 0);

        $this->db->delete('players', ['id' => $id]);

        $_SESSION['flash']['success'] = '選手を削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/players?season_id=' . $seasonId . '&team_id=' . $teamId);
        exit;
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (empty($data['name']))   $errors['name']   = '選手名は必須です。';
        if (empty($data['gender'])) $errors['gender'] = '性別は必須です。';
        return $errors;
    }

    private function sanitize(array $post): array
    {
        return [
            'name'                  => trim($post['name'] ?? ''),
            'name_kana'             => trim($post['name_kana'] ?? ''),
            'gender'                => $post['gender'] ?? 'male',
            'birth_year'            => !empty($post['birth_year']) ? (int)$post['birth_year'] : '',
            'career_goals_offset'   => max(0, (int)($post['career_goals_offset']   ?? 0)),
            'career_assists_offset' => max(0, (int)($post['career_assists_offset'] ?? 0)),
            'season_id'             => (int)($post['season_id'] ?? 0),
            'team_id'               => (int)($post['team_id']   ?? 0),
            'number'                => trim($post['number']   ?? ''),
            'position'              => $post['position'] ?? '',
            'role'                  => trim($post['role'] ?? ''),
            'is_helper'             => isset($post['is_helper']) ? 1 : 0,
        ];
    }

    private function findOrFail(int $id): array
    {
        $player = $this->db->get('players', '*', ['id' => $id]);
        if (!$player) {
            http_response_code(404);
            echo '選手が見つかりません。';
            exit;
        }
        return $player;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
