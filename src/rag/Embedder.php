<?php
/**
 * Embedder — deterministic, dependency-free text embeddings.
 *
 * Uses the "hashing trick": every token is hashed into a fixed-size vector,
 * with sublinear term weighting and L2 normalization. No API, no model
 * download — it runs identically on your laptop and on Hostinger. It is enough
 * to retrieve the closest category exemplars for a noisy job-site note.
 */
class Embedder
{
    private int $dim;

    public function __construct(int $dim = 256)
    {
        $this->dim = $dim;
    }

    public function embed(string $text): array
    {
        $vec = array_fill(0, $this->dim, 0.0);
        $tokens = $this->tokenize($text);
        if (!$tokens) return $vec;

        $counts = array_count_values($tokens);
        foreach ($counts as $tok => $tf) {
            $h = crc32($tok);
            $idx = $h % $this->dim;
            $sign = (($h >> 31) & 1) ? -1.0 : 1.0;
            // sublinear tf weighting
            $vec[$idx] += $sign * (1 + log($tf));
        }
        return $this->normalize($vec);
    }

    public function cosine(array $a, array $b): float
    {
        $dot = 0.0;
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) $dot += $a[$i] * $b[$i];
        return $dot; // vectors are already L2-normalized
    }

    private function tokenize(string $text): array
    {
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9\$\.\s]/', ' ', $text);
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // keep short but meaningful tokens ($, numbers) and drop trivial stopwords
        $stop = ['the' => 1, 'a' => 1, 'an' => 1, 'and' => 1, 'to' => 1, 'of' => 1,
                 'is' => 1, 'in' => 1, 'on' => 1, 'for' => 1, 'we' => 1, 'i' => 1];
        return array_values(array_filter($words, fn($w) => !isset($stop[$w])));
    }

    private function normalize(array $v): array
    {
        $sum = 0.0;
        foreach ($v as $x) $sum += $x * $x;
        $norm = sqrt($sum);
        if ($norm == 0.0) return $v;
        return array_map(fn($x) => $x / $norm, $v);
    }
}
