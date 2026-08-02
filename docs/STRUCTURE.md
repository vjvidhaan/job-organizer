# Project structure — mapped to the GenAI reference image

The reference image shows a Python GenAI layout. This project keeps the **same
organization and intent**, implemented in PHP so it deploys to any Hostinger plan.
Each reference file has a direct counterpart here.

```
job-organizer/
├── config/
│   ├── model_config.yaml        # LLM providers, models & parameters   ← model_config.yaml
│   ├── logging_config.yaml      # logging setup and levels             ← logging_config.yaml
│   └── config.php               # bootstrap that loads .env + the yaml
├── data/
│   ├── cache/                   # cached AI responses & intermediates  ← cache/
│   ├── embeddings/              # (reserved) generated embeddings       ← embeddings/
│   ├── vectordb/                # category vector index (JSON)          ← vectordb/
│   └── samples/                 # realistic fake job streams + answer key
├── src/
│   ├── core/                    # LLM abstraction & integrations       ← core/
│   │   ├── BaseLLM.php           #   common LLM interface                ← base_llm.py
│   │   ├── GptClient.php         #   OpenAI client                       ← gpt_client.py
│   │   ├── ClaudeClient.php      #   Anthropic Claude client             ← claude_client.py
│   │   ├── LocalLLM.php          #   local/rule-based fallback           ← local_llm.py
│   │   └── ModelFactory.php      #   model selection factory             ← model_factory.py
│   ├── prompts/
│   │   ├── Templates.php         #   reusable prompt templates           ← templates.py
│   │   └── Chain.php             #   multi-step prompt chaining          ← chain.py
│   ├── rag/                     # Retrieval-Augmented Generation        ← rag/
│   │   ├── Embedder.php          #   embedding generation                ← embedder.py
│   │   ├── Retriever.php         #   document retrieval                  ← retriever.py
│   │   ├── VectorStore.php       #   vector DB interface                 ← vector_store.py
│   │   └── Indexer.php           #   document indexing                   ← indexer.py
│   ├── processing/
│   │   ├── Chunking.php          #   text splitting                      ← chunking.py
│   │   ├── Tokenizer.php         #   tokenization utilities              ← tokenizer.py
│   │   └── Preprocessor.php      #   cleaning and normalization          ← preprocessor.py
│   ├── inference/
│   │   ├── InferenceEngine.php   #   inference orchestration             ← inference_engine.py
│   │   ├── ResponseParser.php    #   output parsing and formatting       ← response_parser.py
│   │   └── Aggregator.php        #   timeline + job summary builder (Option C)
│   └── support/                 # Schema, guardrails, env, yaml, logger
├── api/                         # REST endpoints (PHP) + PDO data layer
├── assets/                      # orange-themed frontend (css / js)
├── sql/schema.sql               # MySQL schema (app also auto-migrates)
├── docs/
│   ├── README.md                # overview and usage                   ← README.md
│   ├── SETUP.md                 # installation and setup               ← SETUP.md
│   ├── DEPLOY_HOSTINGER.md       #   step-by-step deploy
│   ├── STRUCTURE.md              #   this file
│   └── API.md                   #   endpoint reference
├── scripts/
│   ├── setup_env.sh             # environment setup                    ← setup_env.sh
│   ├── run_tests.sh             # test execution                       ← run_tests.sh
│   ├── build_embeddings.php     # embedding/index generation           ← build_embeddings.py
│   ├── seed.php                 #   seed sample data
│   └── cleanup.php              # cleanup tasks                        ← cleanup.py
├── tests/pipeline_test.php      # offline pipeline + guardrail tests
├── .gitignore                   # git exclusions                       ← .gitignore
├── Dockerfile                   # container configuration              ← Dockerfile
├── docker-compose.yml           # multi-service setup                  ← docker-compose.yml
├── composer.json                # PHP project metadata / scripts
├── requirements.txt             # runtime requirements (documented)    ← requirements.txt
└── index.html                   # SPA entry (the "interface")
```

**Why PHP instead of Python/Streamlit?** The reference stack (Python + Streamlit)
needs a Python runtime and a persistent process, which shared Hostinger plans don't
provide. PHP + static frontend runs on the cheapest Hostinger plan with zero setup,
while keeping the exact same modular architecture. The pipeline could be re-implemented
in Python module-for-module (see `requirements.txt`) without changing the design.
