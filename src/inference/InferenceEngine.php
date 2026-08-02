<?php
/**
 * InferenceEngine — inference orchestration.
 *
 * The single entry point the API calls. For one raw item it runs the full
 * pipeline: preprocess -> retrieve hints -> prompt -> LLM -> parse -> validate
 * -> enforce guardrails -> cache. Deterministic and defensive: it always
 * returns a fully-shaped item, never throws to the caller.
 */
require_once APP_ROOT . '/src/support/Compliance.php';
require_once APP_ROOT . '/src/processing/Preprocessor.php';
require_once APP_ROOT . '/src/processing/Tokenizer.php';
require_once APP_ROOT . '/src/processing/Chunking.php';
require_once APP_ROOT . '/src/rag/Embedder.php';
require_once APP_ROOT . '/src/rag/VectorStore.php';
require_once APP_ROOT . '/src/rag/Indexer.php';
require_once APP_ROOT . '/src/rag/Retriever.php';
require_once APP_ROOT . '/src/prompts/Templates.php';
require_once APP_ROOT . '/src/inference/ResponseParser.php';
require_once APP_ROOT . '/src/inference/Aggregator.php';
require_once APP_ROOT . '/src/core/ModelFactory.php';

class InferenceEngine
{
    private BaseLLM $llm;
    private Retriever $retriever;
    private array $pipe;

    public function __construct(?BaseLLM $llm = null)
    {
        $this->llm = $llm ?: ModelFactory::create();
        $this->pipe = Config::pipeline();
        $rag = Config::rag();
        $this->retriever = new Retriever(null, (int)($rag['top_k'] ?? 4));
    }

    public function providerName(): string { return $this->llm->modelName(); }
    public function supportsVision(): bool { return $this->llm->supportsVision(); }

    /**
     * Organize ONE item. Returns the normalized structured item plus metadata
     * (model used, latency, whether it was served from cache).
     */
    public function organizeItem(string $rawText, array $meta = []): array
    {
        $clean = Preprocessor::clean($rawText);
        if ($clean === '') {
            return ['ok' => false, 'error' => 'empty input'];
        }

        $maxChars = (int)($this->pipe['max_input_chars'] ?? 12000);
        if (mb_strlen($clean) > $maxChars) {
            $clean = Tokenizer::trimToTokens($clean, (int)($maxChars / 4));
        }

        // cache
        $fp = Preprocessor::fingerprint($clean, $this->llm->modelName() . ($meta['context'] ?? ''));
        if (!empty($this->pipe['cache_responses'])) {
            $cached = $this->cacheGet($fp);
            if ($cached !== null) {
                $cached['_meta']['cached'] = true;
                return $cached;
            }
        }

        // retrieval hints + vote (also drives LocalLLM)
        $vote = $this->retriever->vote($clean);
        $exemplars = $this->retriever->retrieve($clean);

        $system = Templates::systemPrompt();
        $user   = Templates::extractionPrompt($clean, $exemplars, $meta['context'] ?? null);

        $t0 = microtime(true);
        $raw = '';
        $error = null;
        try {
            $raw = $this->llm->complete($system, $user, [
                'raw_item'  => $clean,
                'vote'      => $vote,
                'exemplars' => $exemplars,
            ]);
        } catch (\Throwable $e) {
            Logger::error('LLM call failed, using local fallback', ['err' => $e->getMessage()]);
            $error = $e->getMessage();
            // graceful degradation to local model for THIS item
            $local = new LocalLLM(['model' => 'rule-based-v1']);
            $raw = $local->complete($system, $user, ['raw_item' => $clean, 'vote' => $vote]);
        }
        $latency = (int) round((microtime(true) - $t0) * 1000);

        $parsed = ResponseParser::extractJson($raw);
        $item = ResponseParser::normalizeItem($parsed, $clean);
        $item = Compliance::enforce($item, $clean);
        $item = Compliance::groundDate($item, $clean);   // drop dates not written in the item
        $item['raw_excerpt'] = Tokenizer::trimToTokens($clean, 120);

        $result = [
            'ok'    => true,
            'item'  => $item,
            '_meta' => [
                'model'       => $this->llm->modelName(),
                'latency_ms'  => $latency,
                'cached'      => false,
                'parse_ok'    => $parsed !== null,
                'fallback'    => $error !== null,
                'needs_review'=> Compliance::needsReview($item),
            ],
        ];

        if (!empty($this->pipe['cache_responses'])) {
            $this->cachePut($fp, $result);
        }
        return $result;
    }

    /**
     * Organize ONE image (a photographed receipt, inspection card, site photo…).
     * With a vision-capable model it reads the picture; otherwise it produces a
     * safe photo_documentation stub (and, if a caption is supplied, extracts
     * from the caption text) and flags it for a human.
     *
     * $image = ['name' => ..., 'mime' => 'image/png', 'data' => '<base64>', 'caption' => '...'?]
     */
    public function organizeImage(array $image, array $meta = []): array
    {
        $caption = trim((string)($image['caption'] ?? ''));
        $name    = (string)($image['name'] ?? 'photo');
        $data    = (string)($image['data'] ?? '');

        if ($data === '') return ['ok' => false, 'error' => 'empty image'];

        // --- vision path -----------------------------------------------------
        if ($this->llm->supportsVision()) {
            try {
                $system = Templates::systemPrompt();
                $user   = Templates::imageExtractionPrompt($caption ?: null, $meta['context'] ?? null);
                $t0  = microtime(true);
                $raw = $this->llm->completeWithImages($system, $user,
                    [['mime' => $image['mime'] ?? 'image/png', 'data' => $data]],
                    ['max_tokens' => 1200]);
                $latency = (int) round((microtime(true) - $t0) * 1000);

                $parsed = ResponseParser::extractJson($raw);
                $item   = ResponseParser::normalizeItem($parsed, $caption ?: $name);
                $item   = Compliance::enforce($item, $caption ?: $name);
                if ($caption !== '') $item = Compliance::groundDate($item, $caption);
                $item['raw_excerpt'] = $caption !== '' ? $caption : '[photo] ' . $name;
                $item['tags'] = array_values(array_unique(array_merge($item['tags'] ?? [], ['photo'])));

                return ['ok' => true, 'item' => $item, '_meta' => [
                    'model' => $this->llm->modelName(), 'latency_ms' => $latency,
                    'source' => 'image', 'needs_review' => Compliance::needsReview($item),
                ]];
            } catch (\Throwable $e) {
                Logger::error('Vision call failed, using photo stub', ['err' => $e->getMessage()]);
                // fall through to the offline stub
            }
        }

        // --- offline / no-vision fallback ------------------------------------
        if ($caption !== '') {
            // "photo with notes": let the caption drive extraction, tag as photo.
            $res = $this->organizeItem($caption, $meta);
            if ($res['ok']) {
                $res['item']['tags'] = array_values(array_unique(array_merge($res['item']['tags'] ?? [], ['photo'])));
                $res['item']['raw_excerpt'] = $caption;
                $note = 'Image not analyzed (no vision model) — extracted from the caption. Add an Anthropic API key for full photo understanding.';
                $res['item']['compliance_notes'] = $res['item']['compliance_notes'] ?: $note;
                $res['_meta']['source'] = 'image_caption';
                return $res;
            }
        }

        $item = Schema::blankItem();
        $item['category'] = 'photo_documentation';
        $item['category_confidence'] = 0.6;
        $item['title'] = 'Job-site photo (' . $name . ')';
        $item['summary'] = 'Photo added to the job. Image contents were not analyzed because no vision-capable model is configured — add an Anthropic API key to read receipts, inspection cards and site photos.';
        $item['tags'] = ['photo'];
        $item['flags'] = ['needs_human'];
        $item['compliance_notes'] = 'Photo pending analysis — add an Anthropic API key for automatic reading.';
        $item['raw_excerpt'] = '[photo] ' . $name;
        return ['ok' => true, 'item' => $item, '_meta' => ['model' => $this->llm->modelName(), 'source' => 'image_stub', 'needs_review' => true]];
    }

    /**
     * Organize a whole pasted stream: split text into items, process each, then
     * append any uploaded images as their own items. Returns ['items','summary'].
     */
    public function organizeStream(string $rawStream, array $jobMeta = [], array $images = []): array
    {
        $items = [];
        $rawItems = Chunking::splitItems($rawStream);
        foreach ($rawItems as $i => $raw) {
            $res = $this->organizeItem($raw, ['context' => $jobMeta['name'] ?? null]);
            if ($res['ok']) {
                $it = $res['item'];
                $it['_meta'] = $res['_meta'];
                $it['source_index'] = count($items);
                $items[] = $it;
            }
        }
        foreach ($images as $img) {
            if (!is_array($img)) continue;
            $res = $this->organizeImage($img, ['context' => $jobMeta['name'] ?? null]);
            if (!empty($res['ok'])) {
                $it = $res['item'];
                $it['_meta'] = $res['_meta'];
                $it['source_index'] = count($items);
                $items[] = $it;
            }
        }
        return [
            'items'   => $items,
            'summary' => Aggregator::summarize($items, $jobMeta),
        ];
    }

    // ---- response cache (data/cache/*.json) --------------------------------
    private function cacheDir(): string
    {
        $d = Config::path('data/cache');
        if (!is_dir($d)) @mkdir($d, 0775, true);
        return $d;
    }
    private function cacheGet(string $fp): ?array
    {
        $f = $this->cacheDir() . '/item_' . $fp . '.json';
        if (is_file($f)) {
            $d = json_decode(file_get_contents($f), true);
            return is_array($d) ? $d : null;
        }
        return null;
    }
    private function cachePut(string $fp, array $result): void
    {
        $f = $this->cacheDir() . '/item_' . $fp . '.json';
        @file_put_contents($f, json_encode($result, JSON_UNESCAPED_SLASHES));
    }
}
