<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;

class ArchiveController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function index(): void
    {
        $rootDir   = dirname(__DIR__, 3);
        $jsonPath  = $rootDir . '/nagaho_archives/index.json';
        $publicDir = $rootDir . '/public/archives_data';
        $basePath  = rtrim($this->config['base_path'] ?? '', '/');

        $articles = [];
        if (is_file($jsonPath)) {
            $idx = json_decode((string)file_get_contents($jsonPath), true);
            $articles = $idx['articles'] ?? [];
        }

        $seasons = [];
        foreach ($articles as $a) {
            $slug = (string)($a['slug'] ?? '');
            if ($slug === '') continue;

            $seasonDir = $publicDir . '/' . $slug;
            $htmlFile  = $seasonDir . '/content.html';
            $rawHtml   = is_file($htmlFile) ? (string)file_get_contents($htmlFile) : '';

            // basename → local path のマップを構築
            $localMap = [];
            foreach ((array)($a['images'] ?? []) as $img) {
                $file = (string)($img['file'] ?? '');
                if ($file === '') continue;
                $localMap[basename($file)] = $basePath . '/archives_data/' . $slug . '/' . ltrim($file, '/');
            }
            foreach ((array)($a['pdfs'] ?? []) as $pdf) {
                $file = (string)($pdf['file'] ?? '');
                if ($file === '') continue;
                $localMap[basename($file)] = $basePath . '/archives_data/' . $slug . '/' . ltrim($file, '/');
            }

            $eyecatch = (string)($a['eyecatch'] ?? '');
            $eyecatchUrl = $eyecatch !== ''
                ? $basePath . '/archives_data/' . $slug . '/' . ltrim($eyecatch, '/')
                : '';

            $seasons[] = [
                'slug'         => $slug,
                'title'        => (string)($a['title'] ?? $slug),
                'date'         => (string)($a['date'] ?? ''),
                'source_url'   => (string)($a['url'] ?? ''),
                'eyecatch'     => $eyecatchUrl,
                'pdfs'         => array_map(function ($p) use ($basePath, $slug) {
                    return [
                        'label' => (string)($p['label'] ?? 'PDF'),
                        'url'   => $basePath . '/archives_data/' . $slug . '/' . ltrim((string)($p['file'] ?? ''), '/'),
                    ];
                }, (array)($a['pdfs'] ?? [])),
                'content_html' => $this->rewriteHtml($rawHtml, $localMap),
            ];
        }

        // ===== 歴代記録（旧サイト /history/league）を末尾タブとして合成 =====
        $legacyDir  = $publicDir . '/legacy';
        $legacyHtml = $legacyDir . '/content.html';
        if (is_file($legacyHtml)) {
            $legacyMap = [];
            foreach (glob($legacyDir . '/pdfs/*') ?: [] as $f) {
                $legacyMap[basename($f)] = $basePath . '/archives_data/legacy/pdfs/' . basename($f);
            }
            $seasons[] = [
                'slug'         => 'legacy',
                'tab_label'    => '歴代記録',
                'title'        => '歴代記録（1999〜2014年度）',
                'date'         => '',
                'source_url'   => 'https://nagaho-akita.com/history/league',
                'eyecatch'     => '',
                'pdfs'         => [],
                'content_html' => $this->rewriteHtml((string)file_get_contents($legacyHtml), $legacyMap),
            ];
        }

        $slugs = array_map(fn ($s) => $s['slug'], $seasons);

        echo $this->twig->render('public/archives.twig', [
            'seasons'    => $seasons,
            'slugs_json' => json_encode($slugs, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * content.html 内のリモートURL（nagaho-akita.com）を、
     * basenameで対応するローカルパスに置換し、srcsetを除去する。
     */
    private function rewriteHtml(string $html, array $localMap): string
    {
        if ($html === '') return '';

        // srcset を除去（解像度違いの画像はローカルにないため）
        $html = preg_replace('/\s+srcset="[^"]*"/i', '', $html) ?? $html;
        $html = preg_replace('/\s+sizes="[^"]*"/i', '', $html) ?? $html;

        // href / src 属性を一括で見て、basename が localMap にあるならローカルに置換
        $html = preg_replace_callback(
            '#(href|src)="([^"]+)"#i',
            function ($m) use ($localMap) {
                $attr = $m[1];
                $url  = $m[2];
                $path = parse_url($url, PHP_URL_PATH) ?: $url;
                $base = rawurldecode(basename($path));
                if (isset($localMap[$base])) {
                    return $attr . '="' . $localMap[$base] . '"';
                }
                // サイズサフィックス除去版で再検索（例: foo-300x300.jpg → foo.jpg / foo-1024x1024.jpg）
                $stem = preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $base);
                if (is_string($stem) && $stem !== $base) {
                    foreach ($localMap as $name => $local) {
                        $nameStem = preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $name);
                        if ($nameStem === $stem) return $attr . '="' . $local . '"';
                    }
                }
                return $m[0];
            },
            $html
        ) ?? $html;

        return $html;
    }
}
