<?php
/**
 * Preprocessor — cleaning and normalization of messy contractor input.
 *
 * Real job-site text is noisy: texting shorthand, smart quotes, OCR noise from
 * receipts, doubled spaces, stray emoji. We normalize gently WITHOUT destroying
 * the numbers, dates and names the extractor depends on.
 */
class Preprocessor
{
    public static function clean(string $text): string
    {
        // normalize newlines & unicode punctuation
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = strtr($text, [
            "\u{2018}" => "'", "\u{2019}" => "'",
            "\u{201C}" => '"', "\u{201D}" => '"',
            "\u{2013}" => '-', "\u{2014}" => '-',
            "\u{00A0}" => ' ',
        ]);
        // collapse runs of spaces/tabs but keep line breaks (they carry meaning)
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim($text);
    }

    /** Best-effort date normalization to YYYY-MM-DD; returns null if not found. */
    public static function normalizeDate(?string $s): ?string
    {
        if (!$s) return null;
        $s = trim($s);
        // already ISO
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s;
        $ts = strtotime($s);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    /**
     * Extract a money amount from free text, e.g. "$1,240.50" -> 1240.50.
     * Prefers an explicit "$" amount; otherwise a money-shaped number
     * (thousands-separated, or with 2 decimals). Deliberately returns null
     * rather than grabbing a bare quantity like "40 bundles" or a date —
     * never guess money.
     */
    public static function parseAmount(?string $s): ?float
    {
        if ($s === null) return null;
        // 1) explicit dollar amount
        if (preg_match('/\$\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)/', $s, $m)) {
            return (float) str_replace(',', '', $m[1]);
        }
        // 2) money-shaped number: 1,234(.56) or 1234.56  (not preceded by / : or digit → skip dates/times)
        if (preg_match('/(?<![\/:\d])([0-9]{1,3}(?:,[0-9]{3})+(?:\.[0-9]{1,2})?|[0-9]+\.[0-9]{2})(?!\d)/', $s, $m)) {
            return (float) str_replace(',', '', $m[1]);
        }
        return null;
    }

    /** A short, stable fingerprint of the input for caching. */
    public static function fingerprint(string $text, string $context = ''): string
    {
        return substr(hash('sha256', $context . '|' . $text), 0, 32);
    }
}
