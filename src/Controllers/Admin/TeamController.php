<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class TeamController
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

        $teams = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);

        echo $this->twig->render('admin/teams/index.twig', [
            'teams' => $teams,
            'flash' => $this->getFlash(),
        ]);
    }

    public function create(): void
    {
        $this->requireEditor();
        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);

        echo $this->twig->render('admin/teams/form.twig', [
            'team'    => null,
            'seasons' => $seasons,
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
            echo $this->twig->render('admin/teams/form.twig', [
                'team'    => $data,
                'seasons' => $seasons,
                'errors'  => $errors,
            ]);
            return;
        }

        $logoPath = $this->handleLogoUpload();

        $this->db->insert('teams', [
            'name'           => $data['name'],
            'short_name'     => $data['short_name'],
            'color_code'     => $data['color_code'],
            'color_code_2'   => $data['color_code_2'] ?: null,
            'founded_year'   => $data['founded_year'] ?: null,
            'representative' => $data['representative'] ?: null,
            'sns_twitter'    => $data['sns_twitter']    ?: null,
            'sns_instagram'  => $data['sns_instagram']  ?: null,
            'sns_website'    => $data['sns_website']    ?: null,
            'description'    => $data['description'],
            'logo_path'      => $logoPath,
        ]);
        $teamId = $this->db->id();

        // season_teams 登録
        if (!empty($_POST['season_ids'])) {
            foreach ($_POST['season_ids'] as $sid) {
                $sid = (int)$sid;
                if ($sid > 0) {
                    $this->db->insert('season_teams', ['season_id' => $sid, 'team_id' => $teamId]);
                }
            }
        }

        $_SESSION['flash']['success'] = 'チームを登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams');
        exit;
    }

    public function edit(int $id): void
    {
        $this->requireEditor();
        $team    = $this->findOrFail($id);
        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);

        $assignedSeasons = $this->db->select('season_teams', 'season_id', ['team_id' => $id]);

        // 選手一覧用シーズン（GETパラメータ or アクティブシーズン or 最初のシーズン）
        $playerSeasonId = (int)($_GET['player_season_id'] ?? 0);
        if (!$playerSeasonId) {
            $playerSeasonId = (int)($this->db->get('seasons', 'id', ['is_active' => 1]) ?? 0);
        }
        if (!$playerSeasonId && !empty($seasons)) {
            $playerSeasonId = (int)$seasons[0]['id'];
        }

        $players = $playerSeasonId
            ? $this->db->select('season_players', [
                '[>]players' => ['player_id' => 'id'],
            ], [
                'players.id',
                'players.name',
                'players.name_kana',
                'players.gender',
                'players.birth_year',
                'season_players.number',
                'season_players.position',
                'season_players.role',
            ], [
                'season_players.season_id' => $playerSeasonId,
                'season_players.team_id'   => $id,
                'ORDER' => ['season_players.number' => 'ASC', 'players.name' => 'ASC'],
            ])
            : [];

        $allTeams = $this->db->select('teams', ['id', 'name'], ['ORDER' => ['name' => 'ASC']]);

        try {
            $teamPhotos = $this->db->select('team_photos', '*', [
                'team_id' => $id,
                'ORDER'   => ['sort_order' => 'ASC', 'id' => 'ASC'],
            ]) ?: [];
        } catch (\Exception $e) {
            $teamPhotos = [];
        }

        try {
            $teamVideos = $this->db->select('team_videos', '*', [
                'team_id' => $id,
                'ORDER'   => ['sort_order' => 'ASC'],
            ]) ?: [];
        } catch (\Exception $e) {
            $teamVideos = [];
        }

        echo $this->twig->render('admin/teams/form.twig', [
            'team'             => $team,
            'seasons'          => $seasons,
            'assigned_seasons' => $assignedSeasons,
            'errors'           => [],
            'players'          => $players,
            'player_season_id' => $playerSeasonId,
            'all_teams'        => $allTeams,
            'team_photos'      => $teamPhotos,
            'team_videos'      => $teamVideos,
            'flash'            => $this->getFlash(),
        ]);
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data, $id);

        if ($errors) {
            $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
            $data['id'] = $id;
            echo $this->twig->render('admin/teams/form.twig', [
                'team'    => $data,
                'seasons' => $seasons,
                'errors'  => $errors,
            ]);
            return;
        }

        $updateData = [
            'name'           => $data['name'],
            'short_name'     => $data['short_name'],
            'color_code'     => $data['color_code'],
            'color_code_2'   => $data['color_code_2'] ?: null,
            'founded_year'   => $data['founded_year']   ?: null,
            'representative' => $data['representative'] ?: null,
            'sns_twitter'    => $data['sns_twitter']    ?: null,
            'sns_instagram'  => $data['sns_instagram']  ?: null,
            'sns_website'    => $data['sns_website']    ?: null,
            'description'    => $data['description'],
        ];

        $logoPath = $this->handleLogoUpload();
        if ($logoPath !== null) {
            $updateData['logo_path'] = $logoPath;
        }

        $this->db->update('teams', $updateData, ['id' => $id]);

        // season_teams 更新
        $this->db->delete('season_teams', ['team_id' => $id]);
        if (!empty($_POST['season_ids'])) {
            foreach ($_POST['season_ids'] as $sid) {
                $sid = (int)$sid;
                if ($sid > 0) {
                    $this->db->insert('season_teams', ['season_id' => $sid, 'team_id' => $id]);
                }
            }
        }

        $_SESSION['flash']['success'] = 'チームを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams');
        exit;
    }

    /** 選手追加（チーム編集ページから） */
    public function storePlayer(int $teamId): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($teamId);

        $name          = trim($_POST['name'] ?? '');
        $nameKana      = trim($_POST['name_kana'] ?? '');
        $gender        = $_POST['gender'] ?? 'male';
        $birthYear     = !empty($_POST['birth_year']) ? (int)$_POST['birth_year'] : null;
        $seasonId      = (int)($_POST['season_id'] ?? 0);
        $number        = trim($_POST['number'] ?? '') ?: null;
        $position      = $_POST['position'] ?? null;
        $role          = trim($_POST['role'] ?? '') ?: null;
        $allSeasons    = !empty($_POST['all_seasons']);
        $goalsOffset   = max(0, (int)($_POST['career_goals_offset']   ?? 0));
        $assistsOffset = max(0, (int)($_POST['career_assists_offset'] ?? 0));

        if (!$name) {
            $_SESSION['flash']['error'] = '選手名は必須です。';
            header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit?player_season_id=' . $seasonId);
            exit;
        }

        $this->db->insert('players', [
            'name'                  => $name,
            'name_kana'             => $nameKana ?: null,
            'gender'                => $gender,
            'birth_year'            => $birthYear,
            'career_goals_offset'   => $goalsOffset,
            'career_assists_offset' => $assistsOffset,
        ]);
        $playerId = (int)$this->db->id();

        // 登録対象シーズンを決定
        if ($allSeasons) {
            $targetSeasons = $this->db->select('seasons', 'id');
        } else {
            $targetSeasons = $seasonId ? [$seasonId] : [];
        }

        foreach ($targetSeasons as $sid) {
            $sid = is_array($sid) ? (int)$sid['id'] : (int)$sid;
            if (!$sid) continue;
            // 重複チェック
            if (!$this->db->has('season_players', ['season_id' => $sid, 'player_id' => $playerId, 'team_id' => $teamId])) {
                $this->db->insert('season_players', [
                    'season_id' => $sid,
                    'player_id' => $playerId,
                    'team_id'   => $teamId,
                    'number'    => $number,
                    'position'  => $position ?: null,
                    'role'      => $role,
                ]);
            }
        }

        $msg = $allSeasons ? '選手を全シーズンに登録しました。' : '選手を追加しました。';
        $_SESSION['flash']['success'] = $msg;
        header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit?player_season_id=' . $seasonId);
        exit;
    }

    /** 選手移籍（別チームへ） */
    public function transferPlayer(int $teamId, int $playerId): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($teamId);

        $newTeamId   = (int)($_POST['new_team_id'] ?? 0);
        $seasonId    = (int)($_POST['season_id']   ?? 0);
        $allSeasons  = !empty($_POST['all_seasons']);

        if (!$newTeamId || $newTeamId === $teamId) {
            $_SESSION['flash']['error'] = '移籍先チームを選択してください。';
            header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit?player_season_id=' . $seasonId);
            exit;
        }

        if ($allSeasons) {
            // 全シーズンの team_id を新チームに更新
            $this->db->update('season_players', ['team_id' => $newTeamId], ['player_id' => $playerId, 'team_id' => $teamId]);
        } else {
            // 指定シーズンのみ更新
            $this->db->update('season_players', ['team_id' => $newTeamId], [
                'player_id' => $playerId,
                'team_id'   => $teamId,
                'season_id' => $seasonId,
            ]);
            // 新チームに同じシーズンのエントリがなければ追加
            if (!$this->db->has('season_players', ['season_id' => $seasonId, 'player_id' => $playerId, 'team_id' => $newTeamId])) {
                $existing = $this->db->get('season_players', '*', ['season_id' => $seasonId, 'player_id' => $playerId]);
                if (!$existing) {
                    $prev = $this->db->get('season_players', '*', ['player_id' => $playerId, 'team_id' => $teamId]) ?? [];
                    $this->db->insert('season_players', [
                        'season_id' => $seasonId,
                        'player_id' => $playerId,
                        'team_id'   => $newTeamId,
                        'number'    => $prev['number']   ?? null,
                        'position'  => $prev['position'] ?? null,
                        'role'      => $prev['role']     ?? null,
                    ]);
                }
            }
        }

        $newTeam = $this->db->get('teams', 'name', ['id' => $newTeamId]);
        $_SESSION['flash']['success'] = ($newTeam ?? '新チーム') . 'に移籍しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit?player_season_id=' . $seasonId);
        exit;
    }

    /** 選手削除（シーズン登録のみ削除） */
    public function destroyPlayer(int $teamId, int $playerId): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($teamId);

        $seasonId = (int)($_POST['season_id'] ?? 0);

        $this->db->delete('season_players', [
            'player_id' => $playerId,
            'team_id'   => $teamId,
            'season_id' => $seasonId,
        ]);

        // season_playersに他のエントリがない場合はplayersも削除
        $remaining = $this->db->count('season_players', ['player_id' => $playerId]);
        if ($remaining === 0) {
            $this->db->delete('players', ['id' => $playerId]);
        }

        $_SESSION['flash']['success'] = '選手を削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit?player_season_id=' . $seasonId);
        exit;
    }

    /** チームおすすめ動画保存 */
    public function saveVideos(int $teamId): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($teamId);

        // 既存削除してから再挿入（最大2件）
        $this->db->delete('team_videos', ['team_id' => $teamId]);

        for ($slot = 1; $slot <= 2; $slot++) {
            $url   = trim($_POST['youtube_url_' . $slot] ?? '');
            $title = trim($_POST['title_' . $slot]       ?? '');
            if ($url) {
                $this->db->insert('team_videos', [
                    'team_id'     => $teamId,
                    'title'       => $title ?: null,
                    'youtube_url' => $url,
                    'sort_order'  => $slot,
                ]);
            }
        }

        $_SESSION['flash']['success'] = 'おすすめ動画を保存しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit');
        exit;
    }

    /** チーム写真追加 */
    public function addPhoto(int $teamId): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($teamId);

        $count = $this->db->count('team_photos', ['team_id' => $teamId]);
        if ($count >= 4) {
            $_SESSION['flash']['error'] = '写真は最大4枚までです。';
            header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit');
            exit;
        }

        $photoPath = $this->handlePhotoUpload();
        if (!$photoPath) {
            $_SESSION['flash']['error'] = 'ファイルのアップロードに失敗しました。';
            header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit');
            exit;
        }

        $maxOrder = $this->db->max('team_photos', 'sort_order', ['team_id' => $teamId]) ?? 0;
        $this->db->insert('team_photos', [
            'team_id'    => $teamId,
            'photo_path' => $photoPath,
            'sort_order' => (int)$maxOrder + 1,
        ]);

        $_SESSION['flash']['success'] = '写真を追加しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit');
        exit;
    }

    /** チーム写真削除 */
    public function destroyPhoto(int $teamId, int $photoId): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($teamId);

        $photo = $this->db->get('team_photos', '*', ['id' => $photoId, 'team_id' => $teamId]);
        if ($photo) {
            $fullPath = $this->config['paths']['uploads'] . '/../' . $photo['photo_path'];
            if (file_exists($fullPath)) {
                @unlink($fullPath);
            }
            $this->db->delete('team_photos', ['id' => $photoId]);
        }

        $_SESSION['flash']['success'] = '写真を削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams/' . $teamId . '/edit');
        exit;
    }

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $this->db->delete('teams', ['id' => $id]);

        $_SESSION['flash']['success'] = 'チームを削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/teams');
        exit;
    }

    private function handlePhotoUpload(): ?string
    {
        if (empty($_FILES['photo']['name'])) return null;

        $file      = $_FILES['photo'];
        $uploadDir = $this->config['paths']['uploads'] . '/team_photos/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $allowed = $this->config['upload']['allowed_types'];
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($file['tmp_name']);

        if (!in_array($mime, $allowed, true)) return null;
        if ($file['size'] > $this->config['upload']['max_size']) return null;

        $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'team_photo_' . uniqid() . '.' . strtolower($ext);
        $destPath = $uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $destPath)) {
            return 'uploads/team_photos/' . $filename;
        }
        return null;
    }

    private function handleLogoUpload(): ?string
    {
        if (empty($_FILES['logo']['name'])) return null;

        $file      = $_FILES['logo'];
        $uploadDir = $this->config['paths']['uploads'] . '/logos/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $allowed = $this->config['upload']['allowed_types'];
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($file['tmp_name']);

        if (!in_array($mime, $allowed, true)) return null;
        if ($file['size'] > $this->config['upload']['max_size']) return null;

        $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'logo_' . uniqid() . '.' . strtolower($ext);
        $destPath = $uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $destPath)) {
            return 'uploads/logos/' . $filename;
        }
        return null;
    }

    private function validate(array $data, ?int $excludeId = null): array
    {
        $errors = [];
        if (empty($data['name']))       $errors['name']       = 'チーム名は必須です。';
        if (empty($data['short_name'])) $errors['short_name'] = '略称は必須です。';

        if (!empty($data['short_name'])) {
            $cond = ['short_name' => $data['short_name']];
            if ($excludeId) $cond['id[!]'] = $excludeId;
            if ($this->db->has('teams', $cond)) {
                $errors['short_name'] = 'この略称はすでに使用されています。';
            }
        }
        return $errors;
    }

    private function sanitize(array $post): array
    {
        return [
            'name'           => trim($post['name'] ?? ''),
            'short_name'     => strtoupper(trim($post['short_name'] ?? '')),
            'color_code'     => trim($post['color_code']   ?? '#1e40af'),
            'color_code_2'   => !empty($post['_use_color2']) ? trim($post['color_code_2'] ?? '') : '',
            'founded_year'   => !empty($post['founded_year']) ? (int)$post['founded_year'] : '',
            'representative' => trim($post['representative'] ?? ''),
            'sns_twitter'    => trim($post['sns_twitter']    ?? ''),
            'sns_instagram'  => trim($post['sns_instagram']  ?? ''),
            'sns_website'    => trim($post['sns_website']    ?? ''),
            'description'    => trim($post['description'] ?? ''),
        ];
    }

    private function findOrFail(int $id): array
    {
        $team = $this->db->get('teams', '*', ['id' => $id]);
        if (!$team) {
            http_response_code(404);
            echo 'チームが見つかりません。';
            exit;
        }
        return $team;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
