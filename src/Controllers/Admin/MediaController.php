<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class MediaController
{
    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    // ─── Public actions ────────────────────────────────────────────

    public function index(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $filter = $_GET['type'] ?? 'all';
        $search = trim($_GET['q'] ?? '');

        $allMedia = $this->db->select('media', '*', ['ORDER' => ['created_at' => 'DESC']]);

        // Filter in PHP (dataset is manageable)
        $media = array_values(array_filter($allMedia, function (array $item) use ($filter, $search): bool {
            if ($filter === 'image' && !str_starts_with($item['mime_type'], 'image/'))          return false;
            if ($filter === 'pdf'   && $item['mime_type'] !== 'application/pdf')                 return false;
            if ($filter === 'other' && (str_starts_with($item['mime_type'], 'image/') || $item['mime_type'] === 'application/pdf')) return false;
            if ($search !== '' && stripos($item['original_filename'], $search) === false)        return false;
            return true;
        }));

        // Check which URLs are referenced in articles/announcements
        $usedUrls = $this->usedUrls();
        foreach ($media as &$item) {
            $item['in_use'] = in_array($item['public_url'], $usedUrls, true);
            $item['thumb_url'] = $this->thumbUrl($item['public_url'], $item['mime_type']);
        }
        unset($item);

        echo $this->twig->render('admin/media/index.twig', [
            'media'  => $media,
            'filter' => $filter,
            'search' => $search,
            'flash'  => $this->flash(),
        ]);
    }

    /**
     * AJAX ファイルアップロード endpoint
     * Returns JSON: { "results": [{success, id, public_url, thumb_url, ...}] }
     */
    public function upload(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();

        header('Content-Type: application/json; charset=utf-8');

        $uploaderId = (int)(AuthMiddleware::currentUser()['id'] ?? 0);
        $cfg        = $this->config['media'];
        $files      = $this->normalizeFiles($_FILES['files'] ?? []);
        $results    = [];

        foreach ($files as $fileInfo) {
            $results[] = $this->processFile($fileInfo, $uploaderId, $cfg);
        }

        echo json_encode(['results' => $results]);
        exit;
    }

    /**
     * JSON API: メディアピッカー用リスト
     * GET /admin/media/api?type=image|all
     */
    public function apiList(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');
        header('Content-Type: application/json; charset=utf-8');

        $type  = $_GET['type'] ?? 'image';
        $items = $this->db->select('media', [
            'id', 'original_filename', 'public_url', 'mime_type', 'file_size', 'alt_text', 'caption',
        ], ['ORDER' => ['created_at' => 'DESC'], 'LIMIT' => 300]);

        if ($type === 'image') {
            $items = array_values(array_filter($items, fn($i) => str_starts_with($i['mime_type'], 'image/')));
        }

        foreach ($items as &$item) {
            $item['thumb_url'] = $this->thumbUrl($item['public_url'], $item['mime_type']);
        }
        unset($item);

        echo json_encode(['items' => $items]);
        exit;
    }

    /**
     * alt_text / caption 更新
     */
    public function update(int $id): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();

        $this->findOrFail($id);

        $this->db->update('media', [
            'alt_text' => trim($_POST['alt_text'] ?? '') ?: null,
            'caption'  => trim($_POST['caption']  ?? '') ?: null,
        ], ['id' => $id]);

        $_SESSION['flash']['success'] = 'メディア情報を更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/media');
        exit;
    }

    /**
     * ファイル削除
     */
    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();

        $item = $this->findOrFail($id);

        // 使用中チェック（強制削除フラグがない場合は拒否）
        if (!isset($_POST['force_delete'])) {
            $usedUrls = $this->usedUrls();
            if (in_array($item['public_url'], $usedUrls, true)) {
                $_SESSION['flash']['error'] = 'このファイルは記事・お知らせで使用中です。削除する場合は先に参照を外してください。';
                header('Location: ' . $this->config['base_path'] . '/admin/media');
                exit;
            }
        }

        // 物理ファイル削除
        $base = $this->config['paths']['uploads'];
        $abs  = $base . '/' . $item['file_path'];
        if (is_file($abs)) @unlink($abs);

        // サムネイル削除
        $thumb = $this->thumbAbsPath($abs);
        if (is_file($thumb)) @unlink($thumb);

        $this->db->delete('media', ['id' => $id]);

        $_SESSION['flash']['success'] = 'ファイルを削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/media');
        exit;
    }

    // ─── Private helpers ───────────────────────────────────────────

    private function processFile(array $file, int $uploaderId, array $cfg): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'アップロードエラー (code=' . ($file['error'] ?? '?') . ')'];
        }

        if ($file['size'] > $cfg['max_size']) {
            return ['success' => false, 'error' => 'ファイルサイズが上限を超えています（最大 ' . $this->formatSize($cfg['max_size']) . '）'];
        }

        // MIME チェック（finfo）
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        if (!in_array($mime, $cfg['allowed_mimes'], true)) {
            return ['success' => false, 'error' => '許可されていないファイル形式です（' . htmlspecialchars($mime) . '）'];
        }

        // 拡張子チェック + ディレクトリトラバーサル対策
        $origName = basename($file['name']);
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $cfg['allowed_exts'], true)) {
            return ['success' => false, 'error' => '許可されていない拡張子です（.' . htmlspecialchars($ext) . '）'];
        }

        // PHP実行ファイル二重チェック
        if (preg_match('/\.(php\d?|phtml|phar|inc|htaccess)$/i', $origName)) {
            return ['success' => false, 'error' => 'このファイル形式はアップロードできません。'];
        }

        // UUID ベースのファイル名生成
        $uuid           = $this->generateUuid();
        $storedFilename = $uuid . '.' . $ext;
        $yyyy           = date('Y');
        $mm             = date('m');
        $relDir         = $yyyy . '/' . $mm;
        $relPath        = $relDir . '/' . $storedFilename;

        $absDir = $this->config['paths']['uploads'] . '/' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }

        $absPath = $absDir . '/' . $storedFilename;
        if (!move_uploaded_file($file['tmp_name'], $absPath)) {
            return ['success' => false, 'error' => 'ファイルの保存に失敗しました。'];
        }

        // サムネイル生成（画像のみ）
        $thumbPublicUrl = null;
        if (in_array($mime, self::IMAGE_MIMES, true)) {
            $thumbFilename  = 'thumb_' . $storedFilename;
            $thumbAbsPath   = $absDir . '/' . $thumbFilename;
            if ($this->createThumbnail($absPath, $thumbAbsPath, $cfg['thumb_size'])) {
                $thumbPublicUrl = rtrim($this->config['url'], '/') . '/uploads/' . $relDir . '/' . $thumbFilename;
            }
        }

        $publicUrl = rtrim($this->config['url'], '/') . '/uploads/' . $relPath;

        $this->db->insert('media', [
            'uploader_id'       => $uploaderId,
            'original_filename' => $origName,
            'stored_filename'   => $storedFilename,
            'file_path'         => $relPath,
            'public_url'        => $publicUrl,
            'mime_type'         => $mime,
            'file_size'         => (int)$file['size'],
        ]);

        $insertedId = (int)$this->db->id();

        return [
            'success'           => true,
            'id'                => $insertedId,
            'original_filename' => $origName,
            'public_url'        => $publicUrl,
            'thumb_url'         => $thumbPublicUrl ?? $publicUrl,
            'mime_type'         => $mime,
            'file_size'         => (int)$file['size'],
            'alt_text'          => null,
            'caption'           => null,
        ];
    }

    private function normalizeFiles(array $f): array
    {
        if (empty($f['name'])) return [];
        if (!is_array($f['name'])) return [$f];

        $out = [];
        for ($i = 0; $i < count($f['name']); $i++) {
            $out[] = [
                'name'     => $f['name'][$i],
                'type'     => $f['type'][$i],
                'tmp_name' => $f['tmp_name'][$i],
                'error'    => $f['error'][$i],
                'size'     => $f['size'][$i],
            ];
        }
        return $out;
    }

    private function createThumbnail(string $src, string $dst, int $size): bool
    {
        if (!function_exists('imagecreatefromjpeg')) return false;

        $info = @getimagesize($src);
        if (!$info) return false;

        [$w, $h] = $info;
        $mime    = $info['mime'];

        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($src),
            'image/png'  => @imagecreatefrompng($src),
            'image/gif'  => @imagecreatefromgif($src),
            'image/webp' => @imagecreatefromwebp($src),
            default      => false,
        };
        if (!$img) return false;

        // 正方形クロップ（中央）
        $square = min($w, $h);
        $ox     = (int)(($w - $square) / 2);
        $oy     = (int)(($h - $square) / 2);

        $canvas = imagecreatetruecolor($size, $size);
        if (!$canvas) { imagedestroy($img); return false; }

        if ($mime === 'image/png' || $mime === 'image/gif') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 255, 255, 255, 127);
            imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);
        }

        imagecopyresampled($canvas, $img, 0, 0, $ox, $oy, $size, $size, $square, $square);

        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($canvas, $dst, 85),
            'image/png'  => imagepng($canvas, $dst),
            'image/gif'  => imagegif($canvas, $dst),
            'image/webp' => imagewebp($canvas, $dst, 85),
            default      => false,
        };

        imagedestroy($img);
        imagedestroy($canvas);

        return $ok !== false;
    }

    private function generateUuid(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private function thumbUrl(string $publicUrl, string $mime): string
    {
        if (!str_starts_with($mime, 'image/')) return '';
        return dirname($publicUrl) . '/thumb_' . basename($publicUrl);
    }

    private function thumbAbsPath(string $absFilePath): string
    {
        return dirname($absFilePath) . '/thumb_' . basename($absFilePath);
    }

    private function usedUrls(): array
    {
        $articleUrls      = array_column(
            $this->db->select('articles',      'eyecatch_url', ['eyecatch_url[!]' => null]) ?: [],
            'eyecatch_url'
        );
        $announcementUrls = array_column(
            $this->db->select('announcements', 'eyecatch_url', ['eyecatch_url[!]' => null]) ?: [],
            'eyecatch_url'
        );
        return array_merge($articleUrls, $announcementUrls);
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes < 1024)    return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 1) . ' MB';
    }

    private function findOrFail(int $id): array
    {
        $r = $this->db->get('media', '*', ['id' => $id]);
        if (!$r) { http_response_code(404); echo '見つかりません。'; exit; }
        return $r;
    }

    private function flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
}
