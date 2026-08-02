<?php
/**
 * Tokenizer — lightweight token utilities.
 *
 * We don't ship a full BPE tokenizer (no dependency). For budgeting we use a
 * well-known heuristic: ~4 characters per token for English text. Good enough
 * to keep inputs under the model window and to estimate cost.
 */
class Tokenizer
{
    public static function estimateTokens(string $text): int
    {
        $chars = mb_strlen($text);
        return (int) ceil($chars / 4);
    }

    public static function words(string $text): array
    {
        return preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Trim text to an approximate token budget, preserving whole words. */
    public static function trimToTokens(string $text, int $maxTokens): string
    {
        $maxChars = $maxTokens * 4;
        if (mb_strlen($text) <= $maxChars) return $text;
        $cut = mb_substr($text, 0, $maxChars);
        $lastSpace = mb_strrpos($cut, ' ');
        return ($lastSpace !== false ? mb_substr($cut, 0, $lastSpace) : $cut) . ' …';
    }
}
