<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;

class MagazineController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    private function sidebarData(): array
    {
        $recentNews = $this->db->select('announcements', [
            'id', 'title', 'published_at', 'is_important',
        ], [
            'status' => 'published',
            'ORDER'  => ['published_at' => 'DESC'],
            'LIMIT'  => 5,
        ]) ?: [];

        $recentArticles = $this->db->select('articles', [
            'id', 'title', 'slug', 'published_at', 'eyecatch_url',
        ], [
            'status' => 'published',
            'ORDER'  => ['published_at' => 'DESC'],
            'LIMIT'  => 5,
        ]) ?: [];

        $seasonId = (int)($this->db->get('seasons', 'id', ['is_active' => 1]) ?: 0);
        $season   = $seasonId ? $this->db->get('seasons', ['id', 'name'], ['id' => $seasonId]) : null;
        $standings = $seasonId ? (new \App\Services\StandingsService($this->db))->calculate($seasonId) : [];

        return [
            'sidebar_news'      => $recentNews,
            'sidebar_articles'  => $recentArticles,
            'sidebar_season'    => $season,
            'sidebar_standings' => $standings,
        ];
    }

    public function index(): void
    {
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $perPage = $this->config['magazine']['per_page'];
        $catSlug = $_GET['category'] ?? '';

        // カテゴリIDの解決
        $catId = null;
        if ($catSlug) {
            $catId = $this->db->get('article_categories', 'id', ['slug' => $catSlug]);
        }

        // count用WHERE（JOINなし → テーブルプレフィックスなし）
        $countWhere = ['status' => 'published'];
        if ($catId) $countWhere['category_id'] = $catId;

        $total      = $this->db->count('articles', $countWhere);
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page       = min($page, $totalPages);

        // select用WHERE（JOINあり → テーブルプレフィックス付き）
        $selectWhere = [
            'articles.status' => 'published',
            'ORDER' => ['articles.published_at' => 'DESC'],
            'LIMIT' => [($page - 1) * $perPage, $perPage],
        ];
        if ($catId) $selectWhere['articles.category_id'] = $catId;

        $articles = $this->db->select('articles', [
            '[>]article_categories' => ['category_id' => 'id'],
        ], [
            'articles.id',
            'articles.title',
            'articles.slug',
            'articles.excerpt',
            'articles.body',
            'articles.eyecatch_url',
            'articles.published_at',
            'article_categories.name(category_name)',
            'article_categories.slug(category_slug)',
        ], $selectWhere);

        // 抜粋の自動生成
        foreach ($articles as &$a) {
            if (empty($a['excerpt'])) {
                $a['excerpt'] = mb_substr(strip_tags($a['body'] ?? ''), 0, 120);
            }
        }
        unset($a);

        $categories = $this->db->select('article_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);

        echo $this->twig->render('public/magazine/index.twig', array_merge($this->sidebarData(), [
            'articles'    => $articles,
            'categories'  => $categories,
            'current_cat' => $catSlug,
            'page'        => $page,
            'total_pages' => $totalPages,
            'total'       => $total,
        ]));
    }

    public function detail(string $slug): void
    {
        $article = $this->db->get('articles', [
            '[>]article_categories' => ['category_id' => 'id'],
        ], [
            'articles.id',
            'articles.title',
            'articles.slug',
            'articles.body',
            'articles.excerpt',
            'articles.eyecatch_url',
            'articles.meta_title',
            'articles.meta_description',
            'articles.og_image_url',
            'articles.published_at',
            'article_categories.id(category_id)',
            'article_categories.name(category_name)',
            'article_categories.slug(category_slug)',
        ], [
            'articles.slug'   => $slug,
            'articles.status' => 'published',
        ]);

        if (!$article) {
            http_response_code(404);
            echo $this->twig->render('public/404.twig', []);
            return;
        }

        $excerpt = $article['excerpt'] ?: mb_substr(strip_tags($article['body'] ?? ''), 0, 160);

        // 関連記事（同カテゴリ）
        $related = [];
        if ($article['category_id']) {
            $related = $this->db->select('articles', [
                '[>]article_categories' => ['category_id' => 'id'],
            ], [
                'articles.id',
                'articles.title',
                'articles.slug',
                'articles.eyecatch_url',
                'articles.published_at',
                'article_categories.name(category_name)',
            ], [
                'articles.category_id' => $article['category_id'],
                'articles.id[!]'       => $article['id'],
                'articles.status'      => 'published',
                'ORDER'                => ['articles.published_at' => 'DESC'],
                'LIMIT'                => 4,
            ]);
        }

        $canonical = $this->config['url'] . $this->config['base_path'] . '/magazine/' . $slug;
        $ogImage   = $article['og_image_url']
            ?: ($article['eyecatch_url'] ? $this->config['url'] . '/' . $article['eyecatch_url'] : null);

        ['toc' => $toc, 'body' => $bodyWithIds] = $this->buildToc($article['body'] ?? '');

        echo $this->twig->render('public/magazine/detail.twig', array_merge($this->sidebarData(), [
            'article'   => $article,
            'body'      => $bodyWithIds,
            'toc'       => $toc,
            'related'   => $related,
            'excerpt'   => $excerpt,
            'canonical' => $canonical,
            'og_image'  => $ogImage,
        ]));
    }

    /**
     * 本文 HTML の h2〜h4 に id を付与し、TOC 配列を返す
     */
    private function buildToc(string $html): array
    {
        if (trim($html) === '') {
            return ['toc' => [], 'html' => $html];
        }

        $toc     = [];
        $counter = 0;

        $modified = preg_replace_callback(
            '/<(h[2-4])([^>]*?)>(.*?)<\/\1>/si',
            function (array $m) use (&$toc, &$counter): string {
                $counter++;
                $tag   = $m[1];
                $attrs = $m[2];
                $inner = $m[3];
                $text  = trim(strip_tags($inner));
                $id    = 'heading-' . $counter;

                // 既存 id 属性があれば上書き、なければ追加
                if (preg_match('/\bid\s*=/i', $attrs)) {
                    $attrs = preg_replace('/\bid\s*=\s*(["\'])[^"\']*\1/i', "id=\"{$id}\"", $attrs);
                } else {
                    $attrs .= " id=\"{$id}\"";
                }

                $toc[] = [
                    'level' => (int)$tag[1],
                    'text'  => $text,
                    'id'    => $id,
                ];

                return "<{$tag}{$attrs}>{$inner}</{$tag}>";
            },
            $html
        );

        return ['toc' => $toc, 'body' => $modified ?? $html];
    }
}
