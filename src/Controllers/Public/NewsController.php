<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;

class NewsController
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
        $perPage = $this->config['news']['per_page'];
        $catSlug = $_GET['category'] ?? '';

        // カテゴリIDの解決
        $catId = null;
        if ($catSlug) {
            $catId = $this->db->get('announcement_categories', 'id', ['slug' => $catSlug]);
        }

        // count用WHERE（JOINなし → テーブルプレフィックスなし）
        $countWhere = ['status' => 'published'];
        if ($catId) $countWhere['category_id'] = $catId;

        $total      = $this->db->count('announcements', $countWhere);
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page       = min($page, $totalPages);

        // select用WHERE（JOINあり → テーブルプレフィックス付き）
        $selectWhere = [
            'announcements.status' => 'published',
            'ORDER' => ['announcements.published_at' => 'DESC'],
            'LIMIT' => [($page - 1) * $perPage, $perPage],
        ];
        if ($catId) $selectWhere['announcements.category_id'] = $catId;

        $announcements = $this->db->select('announcements', [
            '[>]announcement_categories' => ['category_id' => 'id'],
        ], [
            'announcements.id',
            'announcements.title',
            'announcements.body',
            'announcements.eyecatch_url',
            'announcements.is_important',
            'announcements.published_at',
            'announcement_categories.name(category_name)',
            'announcement_categories.slug(category_slug)',
        ], $selectWhere);

        $categories = $this->db->select('announcement_categories', '*', ['ORDER' => ['sort_order' => 'ASC']]);

        echo $this->twig->render('public/news/index.twig', array_merge($this->sidebarData(), [
            'announcements' => $announcements,
            'categories'    => $categories,
            'current_cat'   => $catSlug,
            'page'          => $page,
            'total_pages'   => $totalPages,
            'total'         => $total,
        ]));
    }

    public function detail(int $id): void
    {
        $item = $this->db->get('announcements', [
            '[>]announcement_categories' => ['category_id' => 'id'],
        ], [
            'announcements.id',
            'announcements.title',
            'announcements.body',
            'announcements.eyecatch_url',
            'announcements.is_important',
            'announcements.published_at',
            'announcement_categories.name(category_name)',
            'announcement_categories.slug(category_slug)',
        ], [
            'announcements.id'     => $id,
            'announcements.status' => 'published',
        ]);

        if (!$item) {
            http_response_code(404);
            echo $this->twig->render('public/404.twig', []);
            return;
        }

        $excerpt = $item['body'] ? mb_substr(strip_tags($item['body']), 0, 160) : '';

        echo $this->twig->render('public/news/detail.twig', array_merge($this->sidebarData(), [
            'item'       => $item,
            'excerpt'    => $excerpt,
            'page_title' => $item['title'],
            'og_image'   => $item['eyecatch_url'] ? $this->config['url'] . '/' . $item['eyecatch_url'] : null,
            'canonical'  => $this->config['url'] . $this->config['base_path'] . '/news/' . $id,
        ]));
    }
}
