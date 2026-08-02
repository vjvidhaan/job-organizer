<?php
/**
 * Chunking — split a large job stream into individual items, and split
 * oversized single items into model-sized chunks.
 *
 * A pasted job stream often contains many entries separated by blank lines,
 * bullet markers, or leading dates/timestamps. We detect those boundaries so
 * each entry becomes one categorizable item.
 */
class Chunking
{
    /**
     * Split a multi-entry paste into separate raw items.
     * Heuristics: blank-line separation, bullets (-, *, •), and lines that
     * begin with a date/timestamp.
     */
    public static function splitItems(string $text): array
    {
        $text = trim($text);
        if ($text === '') return [];

        // 1) prefer blank-line separation when present
        if (preg_match('/\n\s*\n/', $text)) {
            $parts = preg_split('/\n\s*\n/', $text);
        } else {
            // 2) otherwise split on lines that start with a bullet or a date
            $lines = explode("\n", $text);
            $parts = [];
            $buf = '';
            $boundary = '/^\s*(?:[-*•]\s+|\[?\d{1,2}[\/\-.]\d{1,2}(?:[\/\-.]\d{2,4})?\]?|\d{4}-\d{2}-\d{2}|(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*[,:]?\s)/i';
            foreach ($lines as $line) {
                if (preg_match($boundary, $line) && trim($buf) !== '') {
                    $parts[] = $buf;
                    $buf = $line;
                } else {
                    $buf .= ($buf === '' ? '' : "\n") . $line;
                }
            }
            if (trim($buf) !== '') $parts[] = $buf;
        }

        $items = [];
        foreach ($parts as $p) {
            $p = trim(preg_replace('/^\s*[-*•]\s+/', '', $p));
            if ($p !== '') $items[] = $p;
        }
        return $items ?: [$text];
    }

    /** Split one long text into overlapping chunks under a char budget. */
    public static function windows(string $text, int $maxChars = 8000, int $overlap = 200): array
    {
        if (mb_strlen($text) <= $maxChars) return [$text];
        $chunks = [];
        $start = 0;
        $len = mb_strlen($text);
        while ($start < $len) {
            $chunks[] = mb_substr($text, $start, $maxChars);
            $start += $maxChars - $overlap;
        }
        return $chunks;
    }
}
