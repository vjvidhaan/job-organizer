<?php
/**
 * build_embeddings.php — (re)build the category exemplar vector index.
 * Run:  php scripts/build_embeddings.php
 *
 * Mirrors scripts/build_embeddings.py from the reference structure. The index
 * powers retrieval-augmented category hints (data/vectordb/categories.json).
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once APP_ROOT . '/src/rag/Embedder.php';
require_once APP_ROOT . '/src/rag/VectorStore.php';
require_once APP_ROOT . '/src/rag/Indexer.php';

$path = Config::path(Config::rag()['store'] ?? 'data/vectordb/categories.json');
$store = new VectorStore($path, new Embedder());
$n = Indexer::build($store);

echo "Built {$n} category exemplars -> {$path}\n";
