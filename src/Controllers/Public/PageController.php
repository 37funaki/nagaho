<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class PageController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function show(string $slug): void
    {
        $page = $this->db->get('pages', '*', ['slug' => $slug]);

        if (!$page) {
            http_response_code(404);
            echo $this->twig->render('public/404.twig', []);
            return;
        }

        // 下書きはログイン中管理者 + ?preview=1 のみ
        if ($page['status'] === 'draft') {
            if (!AuthMiddleware::isLoggedIn() || !isset($_GET['preview'])) {
                http_response_code(404);
                echo $this->twig->render('public/404.twig', []);
                return;
            }
        }

        $baseUrl   = rtrim($this->config['url'], '/') . rtrim($this->config['base_path'], '/');
        $canonical = $baseUrl . '/' . $page['slug'];

        $breadcrumbs = $this->buildBreadcrumbs($page, $baseUrl);
        $faqJsonLd   = null;

        if ($page['template'] === 'generic' && !empty($page['body'])) {
            $faqItems = $this->extractFAQ($page['body']);
            if ($faqItems) {
                $faqJsonLd = [
                    '@context'   => 'https://schema.org',
                    '@type'      => 'FAQPage',
                    'mainEntity' => array_map(fn($f) => [
                        '@type'          => 'Question',
                        'name'           => $f['q'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
                    ], $faqItems),
                ];
            }
        }

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        $webPageLd = [
            '@context'    => 'https://schema.org',
            '@type'       => 'WebPage',
            'name'        => $page['meta_title'] ?: $page['title'],
            'description' => $page['meta_description'] ?? '',
            'url'         => $canonical,
            'publisher'   => [
                '@type' => 'Organization',
                'name'  => $this->config['seo']['publisher'] ?? '',
            ],
        ];

        $breadcrumbLd = null;
        if (count($breadcrumbs) > 1) {
            $breadcrumbLd = json_encode([
                '@context'        => 'https://schema.org',
                '@type'           => 'BreadcrumbList',
                'itemListElement' => array_map(fn($crumb, $i) => [
                    '@type'    => 'ListItem',
                    'position' => $i + 1,
                    'name'     => $crumb['title'],
                    'item'     => $crumb['url'],
                ], $breadcrumbs, array_keys($breadcrumbs)),
            ], $flags);
        }

        $tpl = $page['template'] === 'free' ? 'public/page_free.twig' : 'public/page.twig';

        echo $this->twig->render($tpl, [
            'page'              => $page,
            'canonical'         => $canonical,
            'breadcrumbs'       => $breadcrumbs,
            'webpage_ld_json'   => json_encode($webPageLd, $flags),
            'breadcrumb_ld_json'=> $breadcrumbLd,
            'faq_ld_json'       => $faqJsonLd ? json_encode($faqJsonLd, $flags) : null,
            'is_preview'        => isset($_GET['preview']) && AuthMiddleware::isLoggedIn(),
        ]);
    }

    private function buildBreadcrumbs(array $page, string $baseUrl): array
    {
        $crumbs  = [['title' => $page['title'], 'url' => $baseUrl . '/' . $page['slug']]];
        $current = $page;

        while (!empty($current['parent_id'])) {
            $parent = $this->db->get('pages', ['id', 'title', 'slug', 'parent_id', 'status'], [
                'id' => $current['parent_id'],
            ]);
            if (!$parent || $parent['status'] !== 'published') break;
            array_unshift($crumbs, ['title' => $parent['title'], 'url' => $baseUrl . '/' . $parent['slug']]);
            $current = $parent;
        }

        array_unshift($crumbs, ['title' => 'ホーム', 'url' => $baseUrl . '/']);
        return $crumbs;
    }

    /**
     * body HTMLから <details><summary>Q</summary>A</details> を抽出してFAQ配列を返す
     */
    private function extractFAQ(string $html): array
    {
        if (!str_contains($html, '<details')) return [];

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $items = [];
        foreach ($dom->getElementsByTagName('details') as $detail) {
            $summaries = $detail->getElementsByTagName('summary');
            if ($summaries->length === 0) continue;

            $q      = trim($summaries->item(0)->textContent);
            $answer = '';

            foreach ($detail->childNodes as $child) {
                if ($child->nodeName !== 'summary') {
                    $answer .= $dom->saveHTML($child);
                }
            }
            $a = trim(strip_tags($answer));

            if ($q && $a) {
                $items[] = ['q' => $q, 'a' => $a];
            }
        }

        return $items;
    }
}
