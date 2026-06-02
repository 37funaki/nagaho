-- 既存データをクリア（子テーブルから順に削除）
DELETE FROM season_players;
DELETE FROM season_teams;
DELETE FROM players;
DELETE FROM teams;
DELETE FROM seasons;
DELETE FROM history_records;
DELETE FROM navigation;
DELETE FROM settings;
DELETE FROM users;

-- --------------------------------------------------------
-- 管理ユーザー（password: nagahoadmin）
-- --------------------------------------------------------
INSERT INTO users (username, password, display_name, role, is_active) VALUES
('admin', '$2y$12$4Xz9ncDPODxUxVvh4/ky2e3rbFwLQ9omplrJxipRx8nxf18P.C/vG', '管理者', 'admin', 1);

-- --------------------------------------------------------
-- システム設定初期値
-- --------------------------------------------------------
INSERT INTO settings (`key`, `value`) VALUES
('ps_min_attempts',     '2'),
('ladies_ranking_limit','3'),
('site_title',          '秋田県ながぐつアイスホッケー連盟'),
('site_subtitle',       'ながホ リーグ戦'),
('contact_email',       '');

-- --------------------------------------------------------
-- サンプルシーズン
-- --------------------------------------------------------
INSERT INTO seasons (name, start_date, end_date, is_active) VALUES
('2026年春季リーグ', '2026-04-01', '2026-07-31', 1);

-- --------------------------------------------------------
-- サンプルチーム
-- --------------------------------------------------------
INSERT INTO teams (name, short_name, color_code) VALUES
('J.P.Montblanc',     'JPM', '#0ea5e9'),
('にゃんこ☆スターズ', 'NYS', '#ec4899'),
('ALL IWATE',         'AIW', '#10b981'),
('楽しむチーム',       'TNG', '#f59e0b'),
('シャットダウン',     'SHT', '#8b5cf6'),
('ペンギンズ',         'PNG', '#64748b'),
('わっこベイビーズ',   'WKB', '#ef4444'),
('ブリザード',         'BLZ', '#38bdf8');

-- --------------------------------------------------------
-- season_teams（シーズンIDをサブクエリで取得）
-- --------------------------------------------------------
INSERT INTO season_teams (season_id, team_id)
SELECT (SELECT id FROM seasons ORDER BY id LIMIT 1), id FROM teams;

-- --------------------------------------------------------
-- サンプル選手
-- --------------------------------------------------------
INSERT INTO players (name, name_kana, gender) VALUES
('高橋 朋恵', 'タカハシ トモエ', 'female'),
('佐藤 大和', 'サトウ ヤマト',   'male'),
('菅原 稔',   'スガワラ ミノル', 'male'),
('木村 涼',   'キムラ リョウ',   'male'),
('田中 美咲', 'タナカ ミサキ',   'female'),
('鈴木 健太', 'スズキ ケンタ',   'male'),
('伊藤 花',   'イトウ ハナ',     'female'),
('渡辺 剛',   'ワタナベ ツヨシ', 'male');

-- --------------------------------------------------------
-- ナビゲーション（大会情報）
-- --------------------------------------------------------
INSERT INTO navigation (label, url, sort_order, is_active) VALUES
('大会情報', '/tournaments/', 90, 1);

-- --------------------------------------------------------
-- season_players（シーズンID・チームIDをサブクエリで取得）
-- --------------------------------------------------------
INSERT INTO season_players (season_id, player_id, team_id, number)
SELECT s.id, p.id, t.id, '07' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='高橋 朋恵' AND t.short_name='JPM'
UNION ALL
SELECT s.id, p.id, t.id, '11' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='佐藤 大和' AND t.short_name='NYS'
UNION ALL
SELECT s.id, p.id, t.id, '21' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='菅原 稔'   AND t.short_name='AIW'
UNION ALL
SELECT s.id, p.id, t.id, '04' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='木村 涼'   AND t.short_name='TNG'
UNION ALL
SELECT s.id, p.id, t.id, '14' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='田中 美咲' AND t.short_name='JPM'
UNION ALL
SELECT s.id, p.id, t.id, '09' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='鈴木 健太' AND t.short_name='NYS'
UNION ALL
SELECT s.id, p.id, t.id, '22' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='伊藤 花'   AND t.short_name='AIW'
UNION ALL
SELECT s.id, p.id, t.id, '03' FROM seasons s, players p, teams t WHERE s.is_active=1 AND p.name='渡辺 剛'   AND t.short_name='TNG';

-- --------------------------------------------------------
-- HISTORY（連盟の歩み）43件
-- --------------------------------------------------------
INSERT INTO history_records (event_date, era, era_year, western_year, title, result_achievement, result_note, result_free, status, sort_order) VALUES
('昭和62年2月16日', '昭和', '62', 1987, '秋田県ながぐつホッケー連盟発足', NULL, NULL, '設立総会', 'published', 1),
('昭和62年3月8日〜3月28日', '昭和', '62', 1987, '第1回秋田県大会', NULL, NULL, '8チームによるトーナメント', 'published', 2),
('昭和62年11月15日〜63年3月27日', '昭和', '62', 1987, '第2回秋田県大会', NULL, NULL, '10チームによるリーグ戦（以降リーグ戦）', 'published', 3),
('平成4年2月28日(日)', '平成', '4', 1992, '北海道釧路町交流団が来秋', NULL, NULL, NULL, 'published', 4),
('平成11年1月24日(日)', '平成', '11', 1999, '第14回北海道長ぐつアイスホッケー選手権大会（釧路町）', 'ベスト8 秋田なまはげ倶楽部', NULL, NULL, 'published', 5),
('平成11年度', '平成', '11', 1999, '第14回秋田県大会から現行ルール適用', NULL, NULL, 'パック→ノーパンクボールに変更', 'published', 6),
('平成13年3月18日(日)', '平成', '13', 2001, '第1回ながぐつホッケー東北大会（秋田市）', '優勝 ペンギンズ', NULL, NULL, 'published', 7),
('平成13年12月23日(日)', '平成', '13', 2001, 'ジャパンながぐつホッケー大会イン鶴岡（鶴岡市）', '優勝 コーホーズ', NULL, NULL, 'published', 8),
('平成14年3月2日(土)〜3日(日)', '平成', '14', 2002, '八戸市ながぐつホッケー大会（八戸市）', '準優勝 コーホーズ', '（優勝：青森新撰組）', NULL, 'published', 9),
('平成15年3月9日(日)', '平成', '15', 2003, '八戸新幹線開業記念 全国交流大会（八戸市）', '第3位 秋田なまはげ倶楽部', '（優勝：釧路双進スラップショット）', NULL, 'published', 10),
('平成15年7月13日(日)', '平成', '15', 2003, '第1回関東長ぐつアイスホッケー選手権大会（日光市）', '優勝 秋田なまはげ倶楽部', NULL, NULL, 'published', 11),
('平成15年12月21日(日)', '平成', '15', 2003, '石鳥谷町交流大会（石鳥谷町）', NULL, NULL, '出場：新電元、ゼイカーズ、こまち倶楽部', 'published', 12),
('平成16年1月24日(日)', '平成', '16', 2004, '第19回北海道長ぐつアイスホッケー選手権大会（釧路町）', '第3位 秋田なまはげ倶楽部', NULL, NULL, 'published', 13),
('平成17年2月12日(土)〜13日(日)', '平成', '17', 2005, '第1回全日本選手権大会（釧路町）', '混合第3位 秋田こまち倶楽部\n男子準優勝 秋田なまはげ倶楽部', NULL, NULL, 'published', 14),
('平成17年3月12日(日)', '平成', '17', 2005, '第1回ウェルサンピア杯ながぐつホッケー大会（秋田市）', '優勝 シャットアウト(コーホーズ改)', NULL, NULL, 'published', 15),
('平成18年7月16日(日)', '平成', '18', 2006, '第4回関東長ぐつアイスホッケー選手権大会（日光市）', '準優勝 トライ＆エラーズ', NULL, NULL, 'published', 16),
('平成20年7月20日(日)', '平成', '20', 2008, '第1回マッキンリーカップ仙台大会（仙台市）', '第3位 TEAMシャット', '（優勝：チームGOOD SUN（宮城県仙台市））', NULL, 'published', 17),
('平成21年2月14日(土)〜15日(日)', '平成', '21', 2009, '第5回全日本選手権大会（釧路町）', '混合第5位 秋田こまち倶楽部\n男子第5位 秋田なまはげピンク', NULL, NULL, 'published', 18),
('平成21年10月4日(日)', '平成', '21', 2009, '第2回マッキンリーカップ仙台大会（仙台市）', '優勝 TEAMシャット', NULL, NULL, 'published', 19),
('平成23年10月23日(日)', '平成', '23', 2011, '第3回マッキンリーカップ仙台大会（仙台市）', '優勝 TEAMシャット', NULL, NULL, 'published', 20),
('平成24年3月18日(日)', '平成', '24', 2012, '弘進ゴム杯・第1回ながぐつホッケー選手権大会', '優勝 モンゴリアン ワッチョ スクワット', NULL, NULL, 'published', 21),
('平成24年7月1日(日)', '平成', '24', 2012, '第4回マッキンリーカップ仙台大会（仙台市）', '準優勝 秋田新電元β', '（優勝：新撰組（青森県青森市））', NULL, 'published', 22),
('平成25年2月9日〜10日', '平成', '25', 2013, '第9回全日本選手権（釧路町）', '男子 ペンギンズ 予選敗退', NULL, NULL, 'published', 23),
('平成25年3月17日(日)', '平成', '25', 2013, '弘進ゴム杯・第2回ながぐつホッケー選手権大会', '優勝 ペンギンズ', NULL, NULL, 'published', 24),
('平成25年6月30日(日)', '平成', '25', 2013, '第5回マッキンリーカップ仙台大会（仙台市）', '優勝 シャット＆トライ', NULL, NULL, 'published', 25),
('平成26年3月16日(日)', '平成', '26', 2014, '弘進ゴム杯・第3回ながぐつホッケー選手権大会', '優勝 シャットダウン', NULL, NULL, 'published', 26),
('平成26年6月22日(日)', '平成', '26', 2014, '第6回マッキンリーカップ仙台大会（仙台市）', '優勝 JP新電元Z', NULL, NULL, 'published', 27),
('平成27年3月15日(日)', '平成', '27', 2015, '弘進ゴム杯・第4回ながぐつホッケー選手権大会', '準優勝 家族計画', '（優勝：SANTA（岩手県花巻市））', NULL, 'published', 28),
('平成27年6月28日(日)', '平成', '27', 2015, '第7回マッキンリーカップ仙台大会（仙台市）', '優勝 大和魂', NULL, NULL, 'published', 29),
('平成28年2月6日〜7日', '平成', '28', 2016, '第12回全日本選手権（釧路町）', '男子 秋田NamahageSoul 予選敗退\n混成 秋田ペンギンズ 準優勝', NULL, NULL, 'published', 30),
('平成28年3月13日(日)', '平成', '28', 2016, '弘進ゴム杯・第5回ながぐつホッケー選手権大会', '優勝 ペンギンズ', NULL, NULL, 'published', 31),
('平成28年6月19日(日)', '平成', '28', 2016, '第8回マッキンリーカップ仙台大会（仙台市）', '優勝 ペンギンズ', NULL, NULL, 'published', 32),
('平成29年3月19日(日)', '平成', '29', 2017, '弘進ゴム杯・第6回ながぐつホッケー選手権大会', '準優勝 ペンギンズ', '（優勝：双進スラップショット（北海道））', NULL, 'published', 33),
('平成29年6月25日(日)', '平成', '29', 2017, '第9回マッキンリーカップ仙台大会（仙台市）', '優勝 J.P.Montblanc', NULL, NULL, 'published', 34),
('平成30年2月3日〜4日', '平成', '30', 2018, '第14回全日本選手権（釧路町）', '男子 秋田なまはげ倶楽部 3位\n混成 秋田こまち倶楽部 優勝', NULL, NULL, 'published', 35),
('平成30年3月18日(日)', '平成', '30', 2018, '弘進ゴム杯・第7回ながぐつホッケー選手権大会', '準優勝 シャットアウト', '（優勝：釧路町選抜（北海道））', NULL, 'published', 36),
('平成30年7月15日(日)', '平成', '30', 2018, '第10回マッキンリーカップ仙台大会（仙台市）', '準優勝 ペンギンズ', '（優勝：SANTA（岩手県花巻市））', NULL, 'published', 37),
('平成31年2月2日〜3日', '平成', '31', 2019, '第15回全日本選手権（釧路町）', '混成 秋田こまち倶楽部 予選敗退', '（優勝経験のある4チームすべてが集結するという死のグループで得失点差わずか1で惜しくも予選敗退）', NULL, 'published', 38),
('平成31年3月17日(日)', '平成', '31', 2019, '弘進ゴム杯・第8回ながぐつホッケー選手権大会', '準優勝 スイカーズ', '（優勝：釧路町選抜（北海道））', NULL, 'published', 39),
('令和元年6月23日(日)', '令和', '元', 2019, '第11回マッキンリーカップ仙台大会（仙台市）', '優勝 シャットトライ.jp', NULL, NULL, 'published', 40),
('令和5年2月4日(土)', '令和', '5', 2023, '第19回全日本選手権（釧路町）', '混成 秋田こまち倶楽部 準優勝', '（混成部門のみ開催で、釧路町の女性陣に助っ人をお願いして出場。決勝で釧路町選抜に1点差で惜敗。）', NULL, 'published', 41),
('令和5年3月12日(日)', '令和', '5', 2023, '弘進ゴム杯・第9回ながぐつホッケー選手権大会', '優勝 J.P.Montblanc', NULL, NULL, 'published', 42),
('令和5年6月18日(日)', '令和', '5', 2023, '第12回マッキンリーカップ仙台大会（仙台市）', '優勝 釧路町選抜（北海道）', NULL, NULL, 'published', 43);
