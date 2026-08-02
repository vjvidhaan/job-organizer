<?php
/**
 * Retriever — document/exemplar retrieval for classification hints.
 *
 * Wraps the VectorStore. Lazily builds the index on first use so the app works
 * out of the box. Returns nearest category exemplars for a given raw item.
 */
class Retriever
{
    private VectorStore $store;
    private int $topK;

    public function __construct(?VectorStore $store = null, int $topK = 4)
    {
        $this->topK = $topK;
        if ($store) {
            $this->store = $store;
        } else {
            $path = Config::path(Config::rag()['store'] ?? 'data/vectordb/categories.json');
            $this->store = new VectorStore($path, new Embedder());
        }
        if ($this->store->isEmpty()) {
            Indexer::build($this->store);
        }
    }

    /** Nearest exemplars: [['score','text','category'], ...] */
    public function retrieve(string $query): array
    {
        return $this->store->search($query, $this->topK);
    }

    /**
     * Weighted category vote from the retrieved neighbours — used by LocalLLM
     * and as a sanity check on the cloud model.
     * Returns ['category' => key, 'confidence' => 0..1, 'scores' => [...]].
     */
    public function vote(string $query): array
    {
        $hits = $this->retrieve($query);
        if (!$hits) return ['category' => 'other', 'confidence' => 0.0, 'scores' => []];

        $scores = [];
        foreach ($hits as $h) {
            $scores[$h['category']] = ($scores[$h['category']] ?? 0) + max(0, $h['score']);
        }
        arsort($scores);
        $total = array_sum($scores);
        $top = array_key_first($scores);
        $conf = $total > 0 ? $scores[$top] / $total : 0.0;
        return ['category' => $top, 'confidence' => round($conf, 3), 'scores' => $scores];
    }
}
