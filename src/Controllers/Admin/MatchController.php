<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;
use App\Services\ValidationService;

class MatchController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config,
        private ValidationService $validator
    ) {}

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
    }

    /** 試合一覧（節 > 日付 > 試合 の階層でグループ化） */
    public function index(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $seasonId = (int)($_GET['season_id'] ?? 0);
        $seasons  = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
        $activeSeasonId = $seasonId ?: ($this->db->get('seasons', 'id', ['is_active' => 1]) ?? 0);

        $grouped = [];
        if ($activeSeasonId) {
            $matches = $this->db->select('matches', [
                '[>]teams(team_a)' => ['team_a_id' => 'id'],
                '[>]teams(team_b)' => ['team_b_id' => 'id'],
            ], [
                'matches.id',
                'matches.round',
                'matches.match_date',
                'matches.team_a_score',
                'matches.team_b_score',
                'matches.status',
                'matches.team_a_id',
                'matches.team_b_id',
                'team_a.name(team_a_name)',
                'team_a.short_name(team_a_short)',
                'team_a.color_code(team_a_color)',
                'team_a.color_code_2(team_a_color2)',
                'team_b.name(team_b_name)',
                'team_b.short_name(team_b_short)',
                'team_b.color_code(team_b_color)',
                'team_b.color_code_2(team_b_color2)',
            ], [
                'matches.season_id' => $activeSeasonId,
                'ORDER' => ['matches.round' => 'ASC', 'matches.match_date' => 'ASC', 'matches.id' => 'ASC'],
            ]);

            // 節 > 日付 でグループ化
            foreach ($matches as $m) {
                $grouped[$m['round']][$m['match_date']][] = $m;
            }
        }

        $activeRound = (int)($_GET['round'] ?? 0);
        $activeDate  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : '';

        echo $this->twig->render('admin/matches/index.twig', [
            'grouped'       => $grouped,
            'seasons'       => $seasons,
            'active_season' => $activeSeasonId,
            'active_round'  => $activeRound,
            'active_date'   => $activeDate,
            'flash'         => $this->getFlash(),
        ]);
    }

    /** 試合追加フォーム表示（バッチ作成） */
    public function create(): void
    {
        $this->requireEditor();

        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
        $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);
        $active  = $this->db->get('seasons', 'id', ['is_active' => 1]);

        echo $this->twig->render('admin/matches/form.twig', [
            'data'           => ['season_id' => $active, 'round' => '', 'match_date' => ''],
            'seasons'        => $seasons,
            'teams'          => $teams,
            'errors'         => [],
        ]);
    }

    /** 試合バッチ登録 */
    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $seasonId  = (int)($_POST['season_id'] ?? 0);
        $round     = (int)($_POST['round'] ?? 0);
        $matchDate = trim($_POST['match_date'] ?? '');
        $pairs     = $_POST['matches'] ?? [];

        $errors = [];
        if (!$seasonId)  $errors['season_id']  = 'シーズンは必須です。';
        if (!$round)     $errors['round']      = '節は必須です。';
        if (!$matchDate) $errors['match_date'] = '試合日は必須です。';

        $validPairs = [];
        foreach ($pairs as $i => $m) {
            $aId = (int)($m['team_a_id'] ?? 0);
            $bId = (int)($m['team_b_id'] ?? 0);
            if (!$aId && !$bId) continue; // 空行はスキップ
            if (!$aId || !$bId) {
                $errors["matches_{$i}"] = ($i + 1) . '試合目: 両チームを選択してください。';
                continue;
            }
            if ($aId === $bId) {
                $errors["matches_{$i}"] = ($i + 1) . '試合目: 同じチームは選択できません。';
                continue;
            }
            $validPairs[] = ['team_a_id' => $aId, 'team_b_id' => $bId];
        }

        if (empty($validPairs) && !isset($errors['season_id']) && !isset($errors['round']) && !isset($errors['match_date'])) {
            $errors['matches'] = '試合を1つ以上追加してください。';
        }

        if ($errors) {
            $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
            $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);
            echo $this->twig->render('admin/matches/form.twig', [
                'data'    => $_POST,
                'seasons' => $seasons,
                'teams'   => $teams,
                'errors'  => $errors,
            ]);
            return;
        }

        foreach ($validPairs as $pair) {
            $this->db->insert('matches', [
                'season_id'    => $seasonId,
                'round'        => $round,
                'match_date'   => $matchDate,
                'team_a_id'    => $pair['team_a_id'],
                'team_b_id'    => $pair['team_b_id'],
                'team_a_score' => 0,
                'team_b_score' => 0,
                'status'       => 'scheduled',
            ]);
        }

        $count = count($validPairs);
        $_SESSION['flash']['success'] = "{$count}試合を登録しました。";
        header('Location: ' . $this->config['base_path'] . '/admin/matches');
        exit;
    }

    /** 試合編集フォーム */
    public function edit(int $id): void
    {
        $this->requireEditor();
        $match   = $this->findOrFail($id);
        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
        $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);

        // 編集時は単一試合として data に入れて流用
        echo $this->twig->render('admin/matches/form.twig', [
            'data'    => $match,
            'seasons' => $seasons,
            'teams'   => $teams,
            'errors'  => [],
            'edit_id' => $id,
        ]);
    }

    /** 試合更新 */
    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $seasonId  = (int)($_POST['season_id'] ?? 0);
        $round     = (int)($_POST['round'] ?? 0);
        $matchDate = trim($_POST['match_date'] ?? '');

        // 編集時は単一ペアの team_a_id / team_b_id
        $aId = (int)($_POST['team_a_id'] ?? 0);
        $bId = (int)($_POST['team_b_id'] ?? 0);

        $errors = [];
        if (!$seasonId)  $errors['season_id']  = 'シーズンは必須です。';
        if (!$round)     $errors['round']      = '節は必須です。';
        if (!$matchDate) $errors['match_date'] = '試合日は必須です。';
        if (!$aId)       $errors['team_a_id']  = 'チームAは必須です。';
        if (!$bId)       $errors['team_b_id']  = 'チームBは必須です。';
        if ($aId && $bId && $aId === $bId) $errors['team_b_id'] = '同じチームは選択できません。';

        if ($errors) {
            $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]);
            $teams   = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);
            $data    = array_merge($_POST, ['id' => $id]);
            echo $this->twig->render('admin/matches/form.twig', [
                'data'    => $data,
                'seasons' => $seasons,
                'teams'   => $teams,
                'errors'  => $errors,
                'edit_id' => $id,
            ]);
            return;
        }

        $this->db->update('matches', [
            'season_id'  => $seasonId,
            'round'      => $round,
            'match_date' => $matchDate,
            'team_a_id'  => $aId,
            'team_b_id'  => $bId,
        ], ['id' => $id]);

        $_SESSION['flash']['success'] = '試合を更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/matches');
        exit;
    }

    /** 試合削除 */
    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $this->db->delete('matches', ['id' => $id]);

        $_SESSION['flash']['success'] = '試合を削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/matches');
        exit;
    }

    /** 試合結果入力フォーム */
    public function resultForm(int $id): void
    {
        $this->requireEditor();
        $match = $this->findOrFail($id);

        $playersA      = $this->getSeasonPlayers($match['season_id'], $match['team_a_id']);
        $playersB      = $this->getSeasonPlayers($match['season_id'], $match['team_b_id']);
        $allPlayers    = array_merge($playersA, $playersB);
        $helperPlayers = $this->getSeasonHelperPlayers($match['season_id']);

        // 既存イベント取得（ps_goal はゴール表示から除外）
        $goalEvents = $this->db->select('goal_events', '*', [
            'match_id'   => $id,
            'event_type' => 'normal',
            'ORDER'      => ['period' => 'ASC', 'sort_order' => 'ASC', 'id' => 'ASC'],
        ]);
        $psEvents = $this->db->select('ps_events', '*', [
            'match_id' => $id,
            'ORDER'    => ['period' => 'ASC', 'sort_order' => 'ASC', 'id' => 'ASC'],
        ]);
        $foulEvents = $this->db->select('foul_events', '*', [
            'match_id' => $id,
            'ORDER'    => ['period' => 'ASC', 'sort_order' => 'ASC', 'id' => 'ASC'],
        ]);

        $teamA = $this->db->get('teams', '*', ['id' => $match['team_a_id']]);
        $teamB = $this->db->get('teams', '*', ['id' => $match['team_b_id']]);

        echo $this->twig->render('admin/matches/result.twig', [
            'match'          => $match,
            'team_a'         => $teamA,
            'team_b'         => $teamB,
            'players_a'      => $playersA,
            'players_b'      => $playersB,
            'all_players'    => $allPlayers,
            'helper_players' => $helperPlayers,
            'goal_events'    => $goalEvents,
            'ps_events'      => $psEvents,
            'foul_events'    => $foulEvents,
            'errors'         => [],
        ]);
    }

    /** 試合結果保存 */
    public function saveResult(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $match = $this->findOrFail($id);

        $errors = $this->validator->validateMatchResult($match, $_POST);

        if ($errors) {
            $playersA      = $this->getSeasonPlayers($match['season_id'], $match['team_a_id']);
            $playersB      = $this->getSeasonPlayers($match['season_id'], $match['team_b_id']);
            $allPlayers    = array_merge($playersA, $playersB);
            $helperPlayers = $this->getSeasonHelperPlayers($match['season_id']);
            $teamA         = $this->db->get('teams', '*', ['id' => $match['team_a_id']]);
            $teamB         = $this->db->get('teams', '*', ['id' => $match['team_b_id']]);

            echo $this->twig->render('admin/matches/result.twig', [
                'match'          => $match,
                'team_a'         => $teamA,
                'team_b'         => $teamB,
                'players_a'      => $playersA,
                'players_b'      => $playersB,
                'all_players'    => $allPlayers,
                'helper_players' => $helperPlayers,
                'goal_events'    => $_POST['goals'] ?? [],
                'ps_events'      => $_POST['ps'] ?? [],
                'foul_events'    => $_POST['fouls'] ?? [],
                'errors'         => $errors,
            ]);
            return;
        }

        $this->db->pdo->beginTransaction();
        try {
            // 既存イベントをすべて削除
            $this->db->delete('goal_events',  ['match_id' => $id]);
            $this->db->delete('ps_events',    ['match_id' => $id]);
            $this->db->delete('foul_events',  ['match_id' => $id]);

            $teamAScore = 0;
            $teamBScore = 0;

            // 得点イベント保存（前半=1、後半=2）
            $goals = $_POST['goals'] ?? [];
            foreach ($goals as $i => $g) {
                if (empty($g['scorer_id'])) continue;
                $period = max(1, min(2, (int)($g['period'] ?? 1))); // 1 or 2 only
                $this->db->insert('goal_events', [
                    'match_id'        => $id,
                    'period'          => $period,
                    'scoring_team_id' => (int)$g['scoring_team_id'],
                    'scorer_id'       => (int)$g['scorer_id'],
                    'assister_id'     => !empty($g['assister_id']) ? (int)$g['assister_id'] : null,
                    'event_type'      => 'normal',
                    'sort_order'      => $i,
                ]);
                if ((int)$g['scoring_team_id'] === (int)$match['team_a_id']) {
                    $teamAScore++;
                } else {
                    $teamBScore++;
                }
            }

            // PSイベント保存
            $psEvents = $_POST['ps'] ?? [];
            foreach ($psEvents as $i => $ps) {
                if (empty($ps['player_id'])) continue;
                $period = max(1, min(2, (int)($ps['period'] ?? 1)));
                $this->db->insert('ps_events', [
                    'match_id'   => $id,
                    'period'     => $period,
                    'team_id'    => (int)$ps['team_id'],
                    'player_id'  => (int)$ps['player_id'],
                    'result'     => $ps['result'],
                    'sort_order' => $i,
                ]);
                if ($ps['result'] === 'success') {
                    $this->db->insert('goal_events', [
                        'match_id'        => $id,
                        'period'          => $period,
                        'scoring_team_id' => (int)$ps['team_id'],
                        'scorer_id'       => (int)$ps['player_id'],
                        'assister_id'     => null,
                        'event_type'      => 'ps_goal',
                        'sort_order'      => 1000 + $i,
                    ]);
                    if ((int)$ps['team_id'] === (int)$match['team_a_id']) {
                        $teamAScore++;
                    } else {
                        $teamBScore++;
                    }
                }
            }

            // ファールイベント保存
            $fouls = $_POST['fouls'] ?? [];
            foreach ($fouls as $i => $f) {
                $desc = trim($f['description'] ?? '');
                if ($desc === '') continue;
                $period = max(1, min(2, (int)($f['period'] ?? 1)));
                $teamId = !empty($f['team_id']) ? (int)$f['team_id'] : null;
                $this->db->insert('foul_events', [
                    'match_id'    => $id,
                    'period'      => $period,
                    'team_id'     => $teamId,
                    'description' => $desc,
                    'sort_order'  => $i,
                ]);
            }

            $status = isset($_POST['publish']) ? 'confirmed' : 'draft';
            $note   = trim($_POST['note'] ?? '') ?: null;
            $this->db->update('matches', [
                'team_a_score' => $teamAScore,
                'team_b_score' => $teamBScore,
                'status'       => $status,
                'note'         => $note,
            ], ['id' => $id]);

            $this->db->pdo->commit();

            $label = $status === 'confirmed' ? '確定しました' : '下書き保存しました';
            $_SESSION['flash']['success'] = '試合結果を' . $label . '。';
            header('Location: ' . $this->config['base_path'] . '/admin/matches'
                . '?round=' . $match['round']
                . '&date=' . urlencode($match['match_date']));
            exit;

        } catch (\Throwable $e) {
            $this->db->pdo->rollBack();
            throw $e;
        }
    }

    /** 過去日付の対戦組み合わせをコピーして新規試合を一括作成 */
    public function copyFromDate(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $seasonId   = (int)($_POST['season_id']   ?? 0);
        $sourceDate = trim($_POST['source_date']  ?? '');
        $targetDate = trim($_POST['target_date']  ?? '');
        $round      = (int)($_POST['round']       ?? 0);

        $redirect = $this->config['base_path'] . '/admin/matches?season_id=' . $seasonId;

        if (!$seasonId || !$round
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sourceDate)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)
        ) {
            $_SESSION['flash']['error'] = '入力に誤りがあります。';
            header('Location: ' . $redirect);
            exit;
        }

        if ($sourceDate === $targetDate) {
            $_SESSION['flash']['error'] = 'コピー元とコピー先の日付が同じです。';
            header('Location: ' . $redirect);
            exit;
        }

        $sourceMatches = $this->db->select('matches', ['team_a_id', 'team_b_id'], [
            'season_id'  => $seasonId,
            'match_date' => $sourceDate,
        ]);

        if (empty($sourceMatches)) {
            $_SESSION['flash']['error'] = '指定した日付に試合が見つかりません。';
            header('Location: ' . $redirect);
            exit;
        }

        foreach ($sourceMatches as $m) {
            $this->db->insert('matches', [
                'season_id'    => $seasonId,
                'round'        => $round,
                'match_date'   => $targetDate,
                'team_a_id'    => $m['team_a_id'],
                'team_b_id'    => $m['team_b_id'],
                'team_a_score' => 0,
                'team_b_score' => 0,
                'status'       => 'scheduled',
            ]);
        }

        $count = count($sourceMatches);
        $_SESSION['flash']['success'] = "{$count}試合の対戦組み合わせをコピーしました。";
        header('Location: ' . $this->config['base_path'] . '/admin/matches'
            . '?season_id=' . $seasonId
            . '&round=' . $round
            . '&date=' . urlencode($targetDate));
        exit;
    }

    /** 試合結果CSVエクスポート */
    public function export(int $seasonId): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $season = $this->db->get('seasons', ['id', 'name'], ['id' => $seasonId]);
        if (!$season) {
            http_response_code(404);
            echo 'シーズンが見つかりません。';
            exit;
        }

        $matches = $this->db->select('matches', [
            '[>]teams(team_a)' => ['team_a_id' => 'id'],
            '[>]teams(team_b)' => ['team_b_id' => 'id'],
        ], [
            'matches.id',
            'matches.round',
            'matches.match_date',
            'matches.match_time',
            'matches.team_a_id',
            'team_a.name(team_a_name)',
            'matches.team_b_id',
            'team_b.name(team_b_name)',
            'matches.team_a_score',
            'matches.team_b_score',
            'matches.status',
        ], [
            'matches.season_id' => $seasonId,
            'ORDER' => ['matches.round' => 'ASC', 'matches.match_date' => 'ASC', 'matches.id' => 'ASC'],
        ]) ?: [];

        $filename = 'matches_' . preg_replace('/[^\w\-]/', '_', $season['name']) . '_' . date('Ymd') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // BOM for Excel
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['試合ID', '節', '試合日', '開始時刻', 'チームA_ID', 'チームA', 'チームB_ID', 'チームB', 'チームAスコア', 'チームBスコア', 'ステータス(scheduled/draft/confirmed)']);

        foreach ($matches as $m) {
            fputcsv($out, [
                $m['id'],
                $m['round'],
                $m['match_date'],
                $m['match_time'] ?? '',
                $m['team_a_id'],
                $m['team_a_name'],
                $m['team_b_id'],
                $m['team_b_name'],
                $m['team_a_score'] ?? '',
                $m['team_b_score'] ?? '',
                $m['status'],
            ]);
        }
        fclose($out);
        exit;
    }

    /** 試合結果CSVインポート処理 */
    public function importProcess(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $seasonId = (int)($_POST['season_id'] ?? 0);
        $redirectUrl = $this->config['base_path'] . '/admin/matches?season_id=' . $seasonId;

        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['flash']['error'] = 'ファイルのアップロードに失敗しました。';
            header('Location: ' . $redirectUrl);
            exit;
        }

        $tmp = $_FILES['csv_file']['tmp_name'];
        $handle = fopen($tmp, 'r');
        if (!$handle) {
            $_SESSION['flash']['error'] = 'ファイルを読み込めませんでした。';
            header('Location: ' . $redirectUrl);
            exit;
        }

        // BOM除去
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        // ヘッダー行スキップ
        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            $_SESSION['flash']['error'] = 'CSVのヘッダーが読み込めませんでした。';
            header('Location: ' . $redirectUrl);
            exit;
        }

        // シーズンに属する試合IDセットを取得（不正な試合IDの更新を防ぐ）
        $validIds = array_column(
            $this->db->select('matches', ['id'], ['season_id' => $seasonId]) ?: [],
            'id'
        );
        $validIds = array_flip(array_map('intval', $validIds));

        $updated = 0;
        $skipped = 0;
        $errors  = [];
        $lineNum = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $lineNum++;
            if (count($row) < 11) { $skipped++; continue; }

            $matchId   = (int)$row[0];
            $scoreA    = trim($row[8]);
            $scoreB    = trim($row[9]);
            $status    = trim($row[10]);

            if ($matchId <= 0 || !isset($validIds[$matchId])) {
                $errors[] = "{$lineNum}行目: 試合ID {$matchId} はこのシーズンに存在しません。";
                $skipped++;
                continue;
            }

            if (!in_array($status, ['scheduled', 'draft', 'confirmed'], true)) {
                $errors[] = "{$lineNum}行目: ステータス「{$status}」は無効です（scheduled/draft/confirmed）。";
                $skipped++;
                continue;
            }

            $updateData = ['status' => $status];
            if ($scoreA !== '' && $scoreB !== '') {
                if (!ctype_digit($scoreA) || !ctype_digit($scoreB)) {
                    $errors[] = "{$lineNum}行目: スコアは0以上の整数で入力してください。";
                    $skipped++;
                    continue;
                }
                $updateData['team_a_score'] = (int)$scoreA;
                $updateData['team_b_score'] = (int)$scoreB;
            }

            $this->db->update('matches', $updateData, ['id' => $matchId]);
            $updated++;
        }
        fclose($handle);

        if ($errors) {
            $_SESSION['flash']['error'] = implode('<br>', array_slice($errors, 0, 5))
                . (count($errors) > 5 ? '<br>…他 ' . (count($errors) - 5) . ' 件' : '');
        }

        $msg = "{$updated}件の試合結果を更新しました。";
        if ($skipped) $msg .= "（{$skipped}件スキップ）";
        $_SESSION['flash']['success'] = $msg;

        header('Location: ' . $redirectUrl);
        exit;
    }

    /** AJAX: チームの選手一覧返却 */
    public function playersForTeam(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $seasonId = (int)($_GET['season_id'] ?? 0);
        $teamId   = (int)($_GET['team_id'] ?? 0);

        $players = $this->getSeasonPlayers($seasonId, $teamId);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($players);
    }

    private function getSeasonPlayers(int $seasonId, int $teamId): array
    {
        return $this->db->select('season_players', [
            '[>]players' => ['player_id' => 'id'],
            '[>]teams'   => ['team_id'   => 'id'],
        ], [
            'players.id',
            'players.name',
            'season_players.number',
            'season_players.team_id',
            'season_players.is_helper',
            'teams.short_name(home_team_short)',
        ], [
            'season_players.season_id' => $seasonId,
            'season_players.team_id'   => $teamId,
            'ORDER' => ['season_players.number' => 'ASC'],
        ]);
    }

    private function getSeasonHelperPlayers(int $seasonId): array
    {
        return $this->db->select('season_players', [
            '[>]players' => ['player_id' => 'id'],
            '[>]teams'   => ['team_id'   => 'id'],
        ], [
            'players.id',
            'players.name',
            'season_players.number',
            'season_players.team_id',
            'season_players.is_helper',
            'teams.short_name(home_team_short)',
        ], [
            'season_players.season_id' => $seasonId,
            'season_players.is_helper' => 1,
            'ORDER' => ['teams.short_name' => 'ASC', 'season_players.number' => 'ASC'],
        ]);
    }

    private function findOrFail(int $id): array
    {
        $match = $this->db->get('matches', '*', ['id' => $id]);
        if (!$match) {
            http_response_code(404);
            echo '試合が見つかりません。';
            exit;
        }
        return $match;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
