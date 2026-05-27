<?php

declare(strict_types=1);

namespace App\Helpers;

class YouTubeHelper
{
    /**
     * YouTube の各種 URL を embed URL に変換する。
     * 対応フォーマット:
     *   https://www.youtube.com/watch?v=VIDEO_ID
     *   https://youtu.be/VIDEO_ID
     *   https://www.youtube.com/embed/VIDEO_ID  (そのまま)
     *   https://www.youtube.com/shorts/VIDEO_ID
     */
    public static function embedUrl(string $url): string
    {
        $url = trim($url);

        // すでに embed URL
        if (str_contains($url, 'youtube.com/embed/')) {
            return $url;
        }

        // youtu.be/VIDEO_ID
        if (preg_match('#youtu\.be/([a-zA-Z0-9_\-]{11})#', $url, $m)) {
            return 'https://www.youtube.com/embed/' . $m[1];
        }

        // ?v=VIDEO_ID or &v=VIDEO_ID
        if (preg_match('#[?&]v=([a-zA-Z0-9_\-]{11})#', $url, $m)) {
            return 'https://www.youtube.com/embed/' . $m[1];
        }

        // youtube.com/shorts/VIDEO_ID
        if (preg_match('#youtube\.com/shorts/([a-zA-Z0-9_\-]{11})#', $url, $m)) {
            return 'https://www.youtube.com/embed/' . $m[1];
        }

        return $url;
    }

    /**
     * YouTube サムネイル URL を返す (embed URL から動画IDを取り出す)
     */
    public static function thumbnailUrl(string $url): string
    {
        $embed = self::embedUrl($url);
        if (preg_match('#embed/([a-zA-Z0-9_\-]{11})#', $embed, $m)) {
            return 'https://img.youtube.com/vi/' . $m[1] . '/hqdefault.jpg';
        }
        return '';
    }
}
