<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class PlayerImportController
{
    // CSVヘッダー列定義
    private const COLUMNS = ['team', 'name', 'name_kana', 'gender', 'birth_year', 'number', 'position', 'role'];
    private const VALID_GENDERS   = ['male', 'female', 'other'];
    private const VALID_POSITIONS = ['C', 'FW', 'DF', 'GK', 'other', ''];

    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
    }

    /** 選手CSVエクスポート */
    public function export(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $seasonId = (int)($_GET['season_id'] ?? 0);
        $teamId   = (int)($_GET['team_id']   ?? 0);

        if (!$seasonId) {
            http_response_code(400);
            echo 'シーズンを指定してください。';
            exit;
        }

        $season = $this->db->get('seasons', ['name'], ['id' => $seasonId]);
        if (!$season) {
            http_response_code(404);
            echo 'シーズンが見つかりません。';
            exit;
        }

        $where = ['season_players.season_id' => $seasonId];
        if ($teamId) {
            $where['season_players.team_id'] = $teamId;
        }
        $where['ORDER'] = ['teams.short_name' => 'ASC', 'season_players.number' => 'ASC'];

        $rows = $this->db->select(
            'season_players',
            [
                '[>]players' => ['player_id' => 'id'],
                '[>]teams'   => ['team_id'   => 'id'],
            ],
            [
                'teams.short_name(team)',
                'players.name',
                'players.name_kana',
                'players.gender',
                'players.birth_year',
                'season_players.number',
                'season_players.position',
                'season_players.role',
            ],
            $where
        ) ?: [];

        $safeName = preg_replace('/[^\w\-]/u', '_', $season['name']);
        $filename = 'players_' . $safeName . ($teamId ? '_team' . $teamId : '') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache');

        $fp = fopen('php://output', 'w');
        fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM（Excel文字化け防止）
        fputcsv($fp, ['チーム略称', '選手名', 'ふりがな', '性別(male/female/other)', '生年(西暦4桁)', '背番号', 'ポジション(C/FW/DF/GK/other)', '役割']);
        foreach ($rows as $r) {
            fputcsv($fp, [
                $r['team']       ?? '',
                $r['name']       ?? '',
                $r['name_kana']  ?? '',
                $r['gender']     ?? '',
                $r['birth_year'] ?? '',
                $r['number']     ?? '',
                $r['position']   ?? '',
                $r['role']       ?? '',
            ]);
        }
        fclose($fp);
        exit;
    }

    /** CSVテンプレートダウンロード */
    public function template(): void
    {
        $this->requireEditor();

        $rows = [
            ['チーム略称', '選手名', 'ふりがな', '性別(male/female/other)', '生年(西暦4桁)', '背番号', 'ポジション(C/FW/DF/GK/other)', '役割'],
            ['ACE', '山田太郎', 'やまだたろう', 'male', '1990', '10', 'FW', ''],
            ['ACE', '鈴木花子', 'すずきはなこ', 'female', '1995', '7', 'DF', 'C'],
        ];

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="players_import_template.csv"');
        header('Cache-Control: no-cache');

        $fp = fopen('php://output', 'w');
        // UTF-8 BOM（Excelで文字化け防止）
        fwrite($fp, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($fp, $row);
        }
        fclose($fp);
        exit;
    }

    /** インポート画面 / アップロード処理 */
    public function index(): void
    {
        $this->requireEditor();

        $seasons = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]) ?: [];
        $teams   = $this->db->select('teams', ['id', 'name', 'short_name'], ['ORDER' => ['name' => 'ASC']]) ?: [];

        echo $this->twig->render('admin/players/import.twig', [
            'seasons' => $seasons,
            'teams'   => $teams,
            'flash'   => $this->getFlash(),
        ]);
    }

    /** CSVアップロード → プレビュー */
    public function upload(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $seasonId = (int)($_POST['season_id'] ?? 0);
        $seasons  = $this->db->select('seasons', '*', ['ORDER' => ['start_date' => 'DESC']]) ?: [];
        $teams    = $this->db->select('teams', ['id', 'name', 'short_name'], ['ORDER' => ['name' => 'ASC']]) ?: [];

        if (!$seasonId) {
            $_SESSION['flash']['error'] = 'シーズンを選択してください。';
            header('Location: ' . $this->config['base_path'] . '/admin/players/import');
            exit;
        }

        if (empty($_FILES['csv']['name'])) {
            $_SESSION['flash']['error'] = 'CSVファイルを選択してください。';
            header('Location: ' . $this->config['base_path'] . '/admin/players/import');
            exit;
        }

        $rows   = $this->parseCsv($_FILES['csv']['tmp_name']);
        $season = $this->db->get('seasons', '*', ['id' => $seasonId]);

        // チーム略称→IDのマップ
        $teamMap = [];
        foreach ($teams as $t) {
            $teamMap[strtoupper($t['short_name'])] = (int)$t['id'];
        }

        // 既存選手名のキャッシュ（name → player_id）
        $existingPlayers = [];
        $all = $this->db->select('players', ['id', 'name']) ?: [];
        foreach ($all as $p) {
            $existingPlayers[$p['name']] = (int)$p['id'];
        }

        // 既存シーズン登録済み（player_id → true）
        $registeredIds = [];
        $regs = $this->db->select('season_players', 'player_id', ['season_id' => $seasonId]) ?: [];
        foreach ($regs as $r) {
            $registeredIds[(int)(is_array($r) ? $r['player_id'] : $r)] = true;
        }

        $preview = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2; // 1行目はヘッダー
            $r = $this->normalizeRow($row);

            $status = 'ok';
            $notes  = [];

            if (empty($r['name'])) {
                $status = 'error';
                $notes[] = '選手名が空です';
            }
            if (empty($r['team'])) {
                $status = 'error';
                $notes[] = 'チーム略称が空です';
            }

            $teamId = isset($r['team']) ? ($teamMap[strtoupper($r['team'])] ?? null) : null;
            if (!$teamId && $status !== 'error') {
                $status = 'error';
                $notes[] = 'チーム「' . ($r['team'] ?? '') . '」が見つかりません';
            }

            if ($r['gender'] && !in_array($r['gender'], self::VALID_GENDERS, true)) {
                $r['gender'] = 'male';
                $notes[] = '性別を male に補正';
            }
            if ($r['position'] && !in_array($r['position'], self::VALID_POSITIONS, true)) {
                $r['position'] = null;
                $notes[] = 'ポジションを空に補正';
            }

            $existingPlayerId = isset($r['name']) ? ($existingPlayers[$r['name']] ?? null) : null;
            $alreadyRegistered = $existingPlayerId && isset($registeredIds[$existingPlayerId]);

            if ($alreadyRegistered && $status === 'ok') {
                $status = 'skip';
                $notes[] = 'すでにこのシーズンに登録済み';
            }

            $preview[] = [
                'line'               => $line,
                'row'                => $r,
                'team_id'            => $teamId,
                'status'             => $status,
                'notes'              => $notes,
                'existing_player_id' => $existingPlayerId,
                'already_registered' => $alreadyRegistered,
            ];
        }

        echo $this->twig->render('admin/players/import.twig', [
            'seasons'   => $seasons,
            'teams'     => $teams,
            'season'    => $season,
            'season_id' => $seasonId,
            'preview'   => $preview,
            'flash'     => [],
        ]);
    }

    /** 確定インポート */
    public function confirm(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $seasonId = (int)($_POST['season_id'] ?? 0);
        if (!$seasonId) {
            header('Location: ' . $this->config['base_path'] . '/admin/players/import');
            exit;
        }

        // POST送信された行データを復元
        $rows    = $_POST['rows']    ?? [];
        $teamIds = $_POST['team_ids'] ?? [];

        $added   = 0;
        $skipped = 0;
        $errors  = 0;

        foreach ($rows as $idx => $r) {
            $teamId = (int)($teamIds[$idx] ?? 0);
            $name   = trim($r['name'] ?? '');
            if (!$name || !$teamId) { $errors++; continue; }

            // 選手を検索または新規作成
            $player = $this->db->get('players', ['id'], ['name' => $name]);
            if ($player) {
                $playerId = (int)$player['id'];
            } else {
                $this->db->insert('players', [
                    'name'      => $name,
                    'name_kana' => trim($r['name_kana'] ?? '') ?: null,
                    'gender'    => in_array($r['gender'] ?? '', self::VALID_GENDERS, true) ? $r['gender'] : 'male',
                    'birth_year'=> !empty($r['birth_year']) ? (int)$r['birth_year'] : null,
                ]);
                $playerId = (int)$this->db->id();
            }

            // season_players 重複チェック
            if ($this->db->has('season_players', ['season_id' => $seasonId, 'player_id' => $playerId])) {
                $skipped++;
                continue;
            }

            $position = $r['position'] ?? '';
            $this->db->insert('season_players', [
                'season_id' => $seasonId,
                'player_id' => $playerId,
                'team_id'   => $teamId,
                'number'    => trim($r['number'] ?? '') ?: null,
                'position'  => in_array($position, ['C','FW','DF','GK','other'], true) ? $position : null,
                'role'      => trim($r['role'] ?? '') ?: null,
            ]);
            $added++;
        }

        $_SESSION['flash']['success'] = "{$added}名を登録しました。" . ($skipped ? " {$skipped}名スキップ。" : '') . ($errors ? " {$errors}件エラー。" : '');
        header('Location: ' . $this->config['base_path'] . '/admin/players/import');
        exit;
    }

    /** CSVファイルをパースして配列で返す（ヘッダー行スキップ） */
    private function parseCsv(string $tmpPath): array
    {
        $content = file_get_contents($tmpPath);

        // エンコーディング検出・変換
        $enc = mb_detect_encoding($content, ['UTF-8', 'SJIS', 'SJIS-win', 'EUC-JP', 'ISO-2022-JP'], true);
        if ($enc && strtoupper($enc) !== 'UTF-8') {
            $content = mb_convert_encoding($content, 'UTF-8', $enc);
        }
        // BOM除去
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        $tmpFile = tmpfile();
        fwrite($tmpFile, $content);
        rewind($tmpFile);

        $rows   = [];
        $header = null;
        while (($line = fgetcsv($tmpFile)) !== false) {
            if ($header === null) {
                $header = $line; // 1行目はヘッダーとしてスキップ
                continue;
            }
            if (array_filter($line, fn($v) => trim($v) !== '') === []) continue; // 空行スキップ
            $rows[] = $line;
        }
        fclose($tmpFile);
        return $rows;
    }

    /** CSV行を列名付き配列に変換 */
    private function normalizeRow(array $row): array
    {
        $result = [];
        foreach (self::COLUMNS as $i => $col) {
            $result[$col] = isset($row[$i]) ? trim($row[$i]) : '';
        }
        return $result;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
