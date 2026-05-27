<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use Medoo\Medoo;
use Twig\Environment;

class HistoryController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    public function index(): void
    {
        $order   = ($_GET['order'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $records = $this->db->select('history_records', '*', [
            'status' => 'published',
            'ORDER'  => ['sort_order' => $order, 'id' => $order],
        ]) ?: [];

        foreach ($records as &$r) {
            $r['date_parts']   = $this->buildDateParts($r);
            $r['achievements'] = $this->parseLines($r['result_achievement'] ?? '');
        }
        unset($r);

        echo $this->twig->render('public/history/index.twig', [
            'records'       => $records,
            'current_order' => strtolower($order),
        ]);
    }

    // ── Private helpers ──────────────────────────────────────────────

    /**
     * 日付表示用: ['line1' => '昭和62年(1987)', 'line2' => '2月16日']
     */
    private function buildDateParts(array $r): array
    {
        $date    = $r['event_date'];
        $era     = $r['era'];
        $eraYear = $r['era_year'] ?? '';
        $wy      = $r['western_year'] ? (int)$r['western_year'] : null;

        if ($wy && in_array($era, ['昭和', '平成', '令和'], true) && $eraYear !== '') {
            $yearStr = $era . $eraYear . '年';
            $pos = mb_strpos($date, $yearStr);
            if ($pos !== false) {
                $rest     = mb_substr($date, $pos + mb_strlen($yearStr));
                $isFiscal = mb_strpos($rest, '度') === 0;
                $line1    = $yearStr . ($isFiscal ? '度' : '') . '(' . $wy . ')';
                $line2    = trim($isFiscal ? mb_substr($rest, 1) : $rest);
                return ['line1' => $line1, 'line2' => $line2];
            }
        }
        return ['line1' => $date, 'line2' => ''];
    }

    /**
     * 改行区切りのテキストを行配列に変換
     */
    private function parseLines(?string $text): array
    {
        if (!$text) return [];
        return array_values(array_filter(array_map('trim', explode("\n", $text))));
    }
}
