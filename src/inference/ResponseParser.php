<?php
/**
 * ResponseParser — output parsing, repair, and validation.
 *
 * LLMs sometimes wrap JSON in prose or code fences. This class extracts the
 * JSON, parses it, then coerces it into the exact Schema shape so downstream
 * code and the DB can trust every field. Never throws on messy model output —
 * it degrades to a flagged, well-formed object instead.
 */
class ResponseParser
{
    /** Pull the first JSON object out of arbitrary model text. */
    public static function extractJson(string $raw): ?array
    {
        $raw = trim($raw);

        // strip ```json ... ``` fences if present
        if (preg_match('/```(?:json)?\s*(.+?)\s*```/s', $raw, $m)) {
            $raw = trim($m[1]);
        }

        // fast path
        $data = json_decode($raw, true);
        if (is_array($data)) return $data;

        // slice from first { to last }
        $start = strpos($raw, '{');
        $end   = strrpos($raw, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $slice = substr($raw, $start, $end - $start + 1);
            $data = json_decode($slice, true);
            if (is_array($data)) return $data;

            // light repair: remove trailing commas, smart quotes
            $repaired = preg_replace('/,\s*([}\]])/', '$1', $slice);
            $repaired = strtr($repaired, ['“' => '"', '”' => '"', '’' => "'"]);
            $data = json_decode($repaired, true);
            if (is_array($data)) return $data;
        }
        return null;
    }

    /**
     * Coerce a raw associative array into a complete, typed item matching
     * Schema::blankItem(). Missing fields get safe defaults + a flag.
     */
    public static function normalizeItem(?array $data, string $rawExcerpt = ''): array
    {
        $item = Schema::blankItem();
        $parseFailed = ($data === null);
        if (!is_array($data)) $data = [];

        // category
        $cat = strtolower(trim((string)($data['category'] ?? 'other')));
        $item['category'] = in_array($cat, Schema::categoryKeys(), true) ? $cat : 'other';

        $item['category_confidence'] = self::floatOrNull($data['category_confidence'] ?? null) ?? 0.0;
        $item['title']   = self::str($data['title'] ?? '');
        $item['summary'] = self::str($data['summary'] ?? '');

        $item['occurred_at'] = Preprocessor::normalizeDate(self::strOrNull($data['occurred_at'] ?? null));
        $item['vendor']      = self::strOrNull($data['vendor'] ?? null);

        $item['amount']   = self::floatOrNull($data['amount'] ?? null);
        $item['currency'] = self::str($data['currency'] ?? 'USD') ?: 'USD';

        $item['line_items'] = self::normalizeLineItems($data['line_items'] ?? []);
        $item['materials']  = self::strList($data['materials'] ?? []);
        $item['labor_hours']= self::floatOrNull($data['labor_hours'] ?? null);
        $item['workers']    = self::strList($data['workers'] ?? []);

        $phase = strtolower(trim((string)($data['phase'] ?? '')));
        $item['phase'] = in_array($phase, Schema::phases(), true) ? $phase : null;

        $item['location'] = self::strOrNull($data['location'] ?? null);
        $item['people']   = self::strList($data['people'] ?? []);
        $item['follow_up_actions'] = self::strList($data['follow_up_actions'] ?? []);
        $item['tags']  = self::strList($data['tags'] ?? []);
        $item['flags'] = self::strList($data['flags'] ?? []);
        $item['compliance_notes'] = self::strOrNull($data['compliance_notes'] ?? null);

        if ($parseFailed) {
            $item['flags'][] = 'needs_human';
            $item['summary'] = $item['summary'] ?: 'Could not parse AI output — needs human review.';
        }
        $item['flags'] = array_values(array_unique($item['flags']));

        return $item;
    }

    private static function normalizeLineItems($raw): array
    {
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $li) {
            if (!is_array($li)) continue;
            $out[] = [
                'description' => self::str($li['description'] ?? ''),
                'quantity'    => self::floatOrNull($li['quantity'] ?? null),
                'unit'        => self::strOrNull($li['unit'] ?? null),
                'unit_price'  => self::floatOrNull($li['unit_price'] ?? null),
                'total'       => self::floatOrNull($li['total'] ?? null),
            ];
        }
        return $out;
    }

    private static function str($v): string { return is_scalar($v) ? trim((string)$v) : ''; }
    private static function strOrNull($v): ?string { $s = self::str($v); return $s === '' ? null : $s; }
    private static function strList($v): array
    {
        if (is_string($v)) $v = [$v];
        if (!is_array($v)) return [];
        $out = [];
        foreach ($v as $x) { $s = self::str($x); if ($s !== '') $out[] = $s; }
        return array_values(array_unique($out));
    }
    private static function floatOrNull($v): ?float
    {
        if ($v === null || $v === '' || $v === 'null') return null;
        if (is_numeric($v)) return (float)$v;
        return Preprocessor::parseAmount((string)$v);
    }
}
