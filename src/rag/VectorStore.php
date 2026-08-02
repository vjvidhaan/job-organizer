<?php
/**
 * VectorStore — a tiny JSON-backed vector index (FAISS/Chroma stand-in).
 *
 * Stores {id, text, category, vector, meta} rows in a single JSON file under
 * data/vectordb/. Brute-force cosine search is instant at our scale (dozens of
 * exemplars). Swappable for a real vector DB later without touching callers.
 */
class VectorStore
{
    private string $path;
    private array $rows = [];
    private Embedder $embedder;

    public function __construct(string $path, Embedder $embedder)
    {
        $this->path = $path;
        $this->embedder = $embedder;
        $this->load();
    }

    private function load(): void
    {
        if (is_file($this->path)) {
            $data = json_decode(file_get_contents($this->path), true);
            $this->rows = is_array($data) ? $data : [];
        }
    }

    public function save(): void
    {
        $dir = dirname($this->path);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        file_put_contents($this->path, json_encode($this->rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function isEmpty(): bool { return count($this->rows) === 0; }

    public function add(string $id, string $text, string $category, array $meta = []): void
    {
        $this->rows[] = [
            'id'       => $id,
            'text'     => $text,
            'category' => $category,
            'vector'   => $this->embedder->embed($text),
            'meta'     => $meta,
        ];
    }

    public function clear(): void { $this->rows = []; }

    /** Return the top-k nearest exemplars to $query. */
    public function search(string $query, int $k = 4): array
    {
        if ($this->isEmpty()) return [];
        $q = $this->embedder->embed($query);
        $scored = [];
        foreach ($this->rows as $row) {
            $scored[] = [
                'score'    => $this->embedder->cosine($q, $row['vector']),
                'text'     => $row['text'],
                'category' => $row['category'],
                'meta'     => $row['meta'] ?? [],
            ];
        }
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, $k);
    }
}
