# Nagaho League デザイン仕様書

秋田県ながぐつアイスホッケー連盟（Nagaho League）の公式Webサイトデザイン仕様書。Tailwind CSS のユーティリティクラスに基づく実装・設計ルールを定義する。

## 1. Visual Theme & Atmosphere

- **デザイン方針**: 「熱狂」と「公式リーグとしての信頼感」を両立させる、スポーティかつプレミアムなUI
- **密度**: 情報のまとまり（カード）ごとに十分な余白を取りつつ、文字サイズとウェイトで強烈なメリハリをつける
- **キーワード**: スポーティ、プレミアム、グラスモーフィズム、ダイナミズム、メリハリ
- **視覚的特徴**: 背景に溶け込む半透明要素（Backdrop Blur）、鮮やかなグラデーション、極太のタイポグラフィ

## 2. Color Palette & Roles

Tailwind CSS の `slate` と `cyan` を基調とし、鮮やかなピンクをアクセントに使用する。

### Base Colors
- **PrimaryBackground (#F4F8FC)**: ページ全体の背景色。氷を連想させる、ごくわずかに青みがかった明るいグレー
- **Surface (Card) (#ffffff)**: コンテンツを載せるカードの基本色
- **Surface Dark (slate-950 / slate-900)**: フッターや注目記事など、コントラストを反転させるダークセクション

### Typography Colors
- **Text Primary (slate-950)**: 大見出しや主要なテキスト。純粋な黒ではなく深いスレートを使用し上品に
- **Text Secondary (slate-600 / slate-500)**: 本文や補足説明テキスト
- **Text Muted (slate-400)**: 日付、メタ情報、アイコンなど

### Interactive & Accent
- **Brand Cyan (Main Accent)**
  - **グラデーション**: `from-cyan-400` `to-blue-600`（ロゴ、エンブレム、主要な装飾）
  - **テキスト / リンク**: `cyan-700`
  - **ハイライト背景**: `cyan-50`, `cyan-100`
- **Action Pink (Secondary Accent)**
  - **グラデーション**: `from-[#F7008C]` `to-[#FF42A5]`（最重要アクションボタン、目を引く特設ラベルなど）

## 3. Typography Rules

フォントウェイトと文字間隔（トラッキング）のコントラストを極端につけることで、モダンなスポーツUIを実現する。

### 3.1 フォント指定
- **Font Family**: Tailwind デフォルトの `font-sans`（システムフォントスタック）をそのまま使用する。特別なWebフォントの読み込みは不要。

### 3.2 文字サイズ・ウェイト階層

| Role | Size | Weight | Tracking (字間) | 備考 |
| :--- | :--- | :--- | :--- | :--- |
| **Hero Title** | 42px〜74px | `font-black` (900) | `tracking-[-0.06em]` | ヒーローエリアの大見出し |
| **Section Heading** | 24px | `font-black` (900) | `tracking-[-0.03em]` | セクションタイトル |
| **Eyebrow** | 10px〜12px | `font-bold` (700) | `tracking-[0.18em]` 〜 `0.28em` | 英語ラベル（常に uppercase） |
| **Body** | 14px〜15px | Normal 〜 `font-semibold` | `normal` | 本文。`leading-7` で行間を確保 |

### 3.3 字間（Letter Spacing）のルール
- **大見出し（Heading）**: `-0.03em` から `-0.06em` の **負のトラッキング（詰め）** を適用し、塊としての力強さを出す。
- **ラベル（Eyebrow）**: `0.18em` から `0.28em` の **正のトラッキング（空け）** を適用し、小サイズでも洗練された印象と視認性を確保する。
- **本文（Body）**: デフォルト（`normal`）。

## 4. Component Stylings

### Buttons
- **Primary CTA**（個人参加する 等）
  - **Background**: `bg-gradient-to-r from-[#F7008C] to-[#FF42A5]`
  - **Text**: `text-white font-bold`
  - **Shadow**: `shadow-[0_16px_36px_rgba(247,0,140,0.36)]`
  - **Radius**: `rounded-[10px]`
- **Secondary / Glass**（チームで参加する 等）
  - **Background**: `bg-white/10` + `backdrop-blur-sm`
  - **Text**: `text-white font-bold`
  - **Border**: `border border-white/20`
  - **Radius**: `rounded-[10px]`
- **Text Link Button**（一覧へ 等）
  - **Text**: `text-cyan-700 font-semibold hover:text-cyan-800`
  - **Icon**: テキストの右に Chevron アイコンを配置

### Tags / Badges
- **カテゴリタグ**: `bg-cyan-100 text-cyan-700 px-2.5 py-1 text-[11px] font-bold uppercase tracking-[0.2em] rounded-[10px]`
- **ライブステータス**: `bg-[#F7008C]/10 text-[#F7008C] px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-[0.1em] rounded-[6px]`

### Team Emblems
画像ではなく、CSSグラデーションとタイポグラフィで構成するソリッドなブロック。
- **Structure**: `bg-gradient-to-br shadow-[...] ring-1 ring-white/70 flex items-center justify-center font-black tracking-[0.18em] text-white`
- **Radius**: `rounded-[6px]` (xsサイズ) 〜 `rounded-[10px]` (sm以上のサイズ)

## 5. Layout Principles

### Content Width
| Token | Value | 用途 |
| :--- | :--- | :--- |
| **Max Width** | `max-w-[1280px]` | サイト全体のコンテンツ幅（`mx-auto`で中央配置） |
| **Padding** | `px-4` (モバイル), `md:px-6` (タブレット), `xl:px-8` (デスクトップ) | 左右のセーフエリア |

### Layout Structure
- **Desktop (xl 以上)**: 2カラムレイアウト。左側にメインコンテンツ（`minmax(0,1fr)`）、右側にサイドバーコンテンツ（順位表など、約 240px 〜 320px）を配置。
- **Mobile / Tablet**: 1カラムで縦にスタック。

## 6. Depth & Elevation

基本的な角丸は **10px** を標準とする。シャドウは柔らかく大きく広がるものを使用する。

- **Header Glass**: `bg-white/80` + `backdrop-blur-xl` + `border-b border-slate-200/80`
- **Surface Card**: `bg-white` + `border border-slate-200` + `rounded-[10px]`
- **Card Shadow**: `shadow-[0_18px_50px_rgba(15,23,42,0.08)]`
- **Background Pattern**: ヒーローや背景に微かなドットパターンや、巨大な透かし文字（例: `text-white/[0.06]`）を配置し空間の奥行きを演出。

## 7. Do's and Don'ts

### Do（推奨）
- 見出し（Heading）には `font-black` と負のトラッキング（`tracking-[-...em]`）を必ずセットで使う。
- 小さな英語ラベル（Eyebrow）には `uppercase` と正のトラッキング（`tracking-[...em]`）を必ずセットで使う。
- カードや主要コンポーネントの角丸は `rounded-[10px]` に統一する。
- ホバー時のインタラクションには `hover:-translate-y-0.5` と `transition` を多用し、要素が「触れる」ことを伝える。
- 画像の上に要素を重ねる際は `bg-[linear-gradient(...)]` を使って文字の視認性を確保する。

### Don't（禁止）
- 純粋な黒（#000000）をテキストカラーに使わない。常に `slate-950` などを使用する。
- 原色のカラーをそのまま背景ベタ塗りに使わない。グラデーション、もしくは淡いトーン（`cyan-50` など）を使用する。
- 意味のない箇所で様々な角丸（丸すぎるピル型など）を混在させない。**10px** を基準とする。

## 8. Agent Prompt Guide

### クイックリファレンス（Tailwind Classes）
- **Color Base**: `bg-[#F4F8FC]`
- **Color Surface**: `bg-white border-slate-200`
- **Text Primary**: `text-slate-950`
- **Text Secondary**: `text-slate-600`
- **Text Muted**: `text-slate-400`
- **Accent Cyan**: `from-cyan-400 to-blue-600` / `text-cyan-700`
- **Accent Pink**: `from-[#F7008C] to-[#FF42A5]`
- **Radius**: `rounded-[10px]`
- **Shadow Standard**: `shadow-[0_18px_50px_rgba(15,23,42,0.08)]`
- **Glass Header**: `bg-white/80 backdrop-blur-xl border-b border-slate-200/80`
- **Heading Style**: `font-black tracking-[-0.03em] text-slate-950`
- **Eyebrow Style**: `font-bold uppercase tracking-[0.22em] text-cyan-700/80 text-[11px]`
- **Body Style**: `leading-7 text-[14px] text-slate-600`
- **Max Width**: `max-w-[1280px] mx-auto`
- **Padding**: `px-4 md:px-6 xl:px-8`

### プロンプト例
> Nagaho Leagueのデザインガイドラインに従って、チーム詳細コンポーネントを作成してください。
> - Tailwind CSSを使用すること。
> - カード要素のベースは白背景、角丸10px、slate-200のボーダー、指定の柔らかいシャドウを適用すること。
> - セクションタイトルには、Eyebrow（uppercase、トラッキング広め）と大見出し（font-black、トラッキング狭め）を組み合わせること。
> - アクセントカラーとしてCyan系を使用し、重要なCTAボタンにはPink系のグラデーションを用いること。
> - ホバー時には `hover:-translate-y-0.5` による浮き上がりエフェクトを追加すること。
