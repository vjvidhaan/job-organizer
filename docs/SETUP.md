# Installation & Setup

## Requirements
- **PHP 8.0+** with `curl`, `json`, `pdo` extensions
- One of: `pdo_sqlite` (local, zero-config) **or** `pdo_mysql` (Hostinger)
- An **Anthropic API key** for live Claude extraction (optional — demo mode works without one)

## 1. Configure environment
```bash
cp .env.example .env
```
Open `.env` and set:
- `ANTHROPIC_API_KEY` — your key from https://console.anthropic.com (keep it secret).
- `DB_DRIVER=sqlite` for local dev (nothing else needed), or `mysql` + credentials for Hostinger.

`config/model_config.yaml` controls the model and parameters:
```yaml
active_provider: claude        # claude | openai | local
providers:
  claude:
    model: "claude-haiku-4-5-20251001"
    temperature: 0.0
```

## 2. First run
```bash
bash scripts/setup_env.sh      # creates .env, builds the RAG index, seeds sample data
php -S localhost:8000          # open http://localhost:8000
```
The database auto-creates its tables and seeds two sample jobs on first load.

## 3. Verify
```bash
bash scripts/run_tests.sh      # offline pipeline + guardrail tests (no API key needed)
```
Then visit **Accuracy** in the app to see the measured score.

## Useful scripts
| Command | What it does |
|---|---|
| `php scripts/build_embeddings.php` | Rebuild the category retrieval index |
| `php scripts/seed.php [--reset]` | Seed / reseed sample jobs |
| `php scripts/cleanup.php` | Clear the AI response cache and logs |
| `php tests/pipeline_test.php` | Run the test suite |

## Troubleshooting
- **"Demo mode" banner won't go away** → `ANTHROPIC_API_KEY` isn't set or `active_provider` isn't `claude`. The app *intentionally* falls back to the local engine when the key is missing.
- **DB connection failed** → check `.env` credentials; try `DB_DRIVER=sqlite` to isolate.
- **Blank page / 500** → set `APP_DEBUG=true` in `.env` to see the error, and check `data/cache/app.log`.
- **`data/` not writable** → `chmod -R 775 data` (needed for the SQLite file, cache, and RAG index).
