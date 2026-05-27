<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;
use App\Services\StandingsService;
use App\Services\RankingService;

class TopController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config,
        private StandingsService $standings,
        private RankingService $ranking
    ) {}

    private function defaultHeroSettings(): array
    {
        return [
            'headline_main'   => '氷上で、',
            'headline_accent' => '誰でも熱狂できる。',
            'subtext'         => '秋田県ながぐつアイスホッケーリーグ。試合結果・順位表・個人成績をリアルタイムで確認できる公式サイト。',
            'cta_1_text'  => '試合結果を見る',
            'cta_1_url'   => '/results',
            'cta_1_style' => 'primary',
            'cta_2_text'  => '順位表',
            'cta_2_url'   => '/standings',
            'cta_2_style' => 'ghost',
            'cta_3_text'  => '個人ランキング',
            'cta_3_url'   => '/ranking',
            'cta_3_style' => 'cyan',
        ];
    }

    public function index(): void
    {
        $season = $this->db->get('seasons', '*', ['is_active' => 1]);

        $standingsList = [];
        $scorers       = [];
        $assisters     = [];
        $recentMatches = [];

        if ($season) {
            $sid = (int)$season['id'];

            $standingsList = array_slice($this->standings->calculate($sid), 0, 5);
            $scorers       = $this->topRanks($this->addRanks($this->ranking->scorers($sid, 20),   'goals'));
            $assisters     = $this->topRanks($this->addRanks($this->ranking->assisters($sid, 20), 'assists'));

            $recentMatches = $this->db->select('matches', [
                '[>]teams(team_a)' => ['team_a_id' => 'id'],
                '[>]teams(team_b)' => ['team_b_id' => 'id'],
            ], [
                'matches.id',
                'matches.round',
                'matches.match_date',
                'matches.match_time',
                'matches.team_a_score',
                'matches.team_b_score',
                'matches.status',
                'team_a.name(team_a_name)',
                'team_a.short_name(team_a_short)',
                'team_a.color_code(team_a_color)',
                'team_b.name(team_b_name)',
                'team_b.short_name(team_b_short)',
                'team_b.color_code(team_b_color)',
            ], [
                'matches.season_id' => $sid,
                'matches.status'    => 'confirmed',
                'ORDER'             => ['matches.match_date' => 'DESC', 'matches.match_time' => 'DESC'],
                'LIMIT'             => 8,
            ]);
        }

        $teams = $this->db->select('teams', '*', ['ORDER' => ['name' => 'ASC']]);

        // チームごとに1枚目の写真を付加
        if ($teams) {
            $teamIds = array_column($teams, 'id');
            $firstPhotos = [];
            try {
                $photos = $this->db->select('team_photos', ['team_id', 'photo_path'], [
                    'team_id' => $teamIds,
                    'ORDER'   => ['sort_order' => 'ASC', 'id' => 'ASC'],
                ]) ?: [];
                foreach ($photos as $p) {
                    $tid = (int)$p['team_id'];
                    if (!isset($firstPhotos[$tid])) {
                        $firstPhotos[$tid] = $p['photo_path'];
                    }
                }
            } catch (\Exception $e) {}

            foreach ($teams as &$t) {
                $t['first_photo'] = $firstPhotos[(int)$t['id']] ?? null;
            }
            unset($t);
        }

        // お知らせ（ティッカー用）
        $tickerItems = $this->db->select('announcements', ['id', 'title', 'ticker_text'], [
            'status'     => 'published',
            'is_ticker'  => 1,
            'ORDER'      => ['published_at' => 'DESC'],
            'LIMIT'      => $this->config['ticker']['max_items'],
        ]);

        // お知らせ（重要・トップ掲載用）
        $importantNews = $this->db->select('announcements', [
            '[>]announcement_categories' => ['category_id' => 'id'],
        ], [
            'announcements.id',
            'announcements.title',
            'announcements.eyecatch_url',
            'announcements.published_at',
            'announcement_categories.name(category_name)',
        ], [
            'announcements.status'      => 'published',
            'announcements.is_important'=> 1,
            'ORDER'                     => ['announcements.published_at' => 'DESC'],
            'LIMIT'                     => $this->config['news']['important_limit'],
        ]);

        // お知らせ（ニュースリスト用）— 重要フラグ済みは除外
        $importantIds = array_column($importantNews ?: [], 'id');
        $newsWhere = ['announcements.status' => 'published', 'ORDER' => ['announcements.published_at' => 'DESC'], 'LIMIT' => 4];
        if ($importantIds) {
            $newsWhere['announcements.id[!]'] = $importantIds;
        }
        $newsItems = $this->db->select('announcements', [
            '[>]announcement_categories' => ['category_id' => 'id'],
        ], [
            'announcements.id',
            'announcements.title',
            'announcements.eyecatch_url',
            'announcements.published_at',
            'announcement_categories.name(category_name)',
        ], $newsWhere);

        // お知らせ表示フラグ付きの大会をニュースリストに混在
        $tournamentNewsItems = $this->db->select('tournaments', [
            'id', 'title', 'eyecatch_url', 'held_on_start',
        ], [
            'status'       => 'published',
            'show_on_news' => 1,
            'ORDER'        => ['held_on_start' => 'DESC'],
        ]) ?: [];
        foreach ($tournamentNewsItems as $t) {
            $newsItems[] = [
                'id'            => $t['id'],
                'title'         => $t['title'],
                'eyecatch_url'  => $t['eyecatch_url'],
                'published_at'  => $t['held_on_start'],
                'category_name' => '大会情報',
                '_type'         => 'tournament',
            ];
        }
        // 日付降順で再ソート
        usort($newsItems, fn($a, $b) => strcmp($b['published_at'] ?? '', $a['published_at'] ?? ''));
        $newsItems = array_slice($newsItems, 0, 5);

        // マガジン記事（最新）
        $magazineItems = $this->db->select('articles', [
            '[>]article_categories' => ['category_id' => 'id'],
        ], [
            'articles.id',
            'articles.title',
            'articles.slug',
            'articles.excerpt',
            'articles.eyecatch_url',
            'articles.published_at',
            'article_categories.name(category_name)',
        ], [
            'articles.status' => 'published',
            'ORDER'           => ['articles.published_at' => 'DESC'],
            'LIMIT'           => 3,
        ]);

        // ヒーロースライド
        $heroSlides = [];
        try {
            $heroSlides = $this->db->select('hero_slides', '*', [
                'is_active' => 1,
                'ORDER'     => ['sort_order' => 'ASC', 'id' => 'ASC'],
            ]) ?: [];
        } catch (\Exception $e) {}

        // ヒーロー設定
        $heroSettings = $this->defaultHeroSettings();
        try {
            $rows = $this->db->select('hero_settings', ['setting_key', 'setting_value']) ?: [];
            foreach ($rows as $r) {
                $heroSettings[$r['setting_key']] = $r['setting_value'];
            }
        } catch (\Exception $e) {}

        // おすすめ動画
        $siteVideos = [];
        try {
            $siteVideos = $this->db->select('site_videos', '*', [
                'is_active' => 1,
                'ORDER'     => ['sort_order' => 'ASC', 'id' => 'ASC'],
            ]) ?: [];
        } catch (\Exception $e) {}

        // おすすめコンテンツ（バナー）
        $topBanners = [];
        try {
            $rows = $this->db->select('top_banners', '*', [
                'is_active' => 1,
                'ORDER'     => ['slot' => 'ASC'],
            ]) ?: [];
            foreach ($rows as $r) {
                $topBanners[(int)$r['slot']] = $r;
            }
        } catch (\Exception $e) {}

        // リーグ情報設定
        $leagueInfoKeys = [
            'league_info_body',
            'league_info_stat1_label', 'league_info_stat1_value', 'league_info_stat1_desc',
            'league_info_stat2_label', 'league_info_stat2_value', 'league_info_stat2_desc',
            'league_info_stat3_label', 'league_info_stat3_value', 'league_info_stat3_desc',
            'league_btn1_label', 'league_btn1_url',
            'league_btn2_label', 'league_btn2_url',
            'league_btn3_label', 'league_btn3_url',
            'rulebook_pdf_path',
        ];
        $leagueInfoRows = $this->db->select('settings', ['key', 'value'], ['key' => $leagueInfoKeys]) ?: [];
        $leagueInfo     = array_column($leagueInfoRows, 'value', 'key');

        echo $this->twig->render('public/top.twig', [
            'season'         => $season,
            'standings'      => $standingsList,
            'scorers'        => $scorers,
            'assisters'      => $assisters,
            'recent_matches' => $recentMatches,
            'teams'          => $teams,
            'ticker_items'   => $tickerItems,
            'important_news' => $importantNews,
            'news_items'     => $newsItems,
            'magazine_items' => $magazineItems,
            'ticker_config'  => $this->config['ticker'],
            'hero_slides'    => $heroSlides,
            'hero_settings'  => $heroSettings,
            'top_banners'    => $topBanners,
            'site_videos'    => $siteVideos,
            'league_info'    => $leagueInfo,
        ]);
    }

    /** 密集ランク（1,1,2,2,3）を rank フィールドとして付与 */
    private function addRanks(array $items, string $scoreKey): array
    {
        $rank      = 0;
        $prevScore = null;
        foreach ($items as &$item) {
            $score = (float)($item[$scoreKey] ?? 0);
            if ($score !== $prevScore) {
                $rank++;
                $prevScore = $score;
            }
            $item['rank'] = $rank;
        }
        unset($item);
        return $items;
    }

    /** rank <= 3 の選手のみ返す */
    private function topRanks(array $items, int $maxRank = 3): array
    {
        return array_values(array_filter($items, fn($item) => ($item['rank'] ?? 99) <= $maxRank));
    }
}
