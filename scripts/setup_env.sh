#!/usr/bin/env bash
# =====================================================================
#  setup_env.sh — local environment setup for the Job Organizer.
# =====================================================================
set -e
cd "$(dirname "$0")/.."

echo "==> Job Organizer setup"

# 1) PHP check
if ! command -v php >/dev/null 2>&1; then
  echo "!! PHP not found. Install PHP 8.0+ (with pdo_sqlite + curl) and re-run."
  exit 1
fi
php -v | head -1

# 2) .env
if [ ! -f .env ]; then
  cp .env.example .env
  echo "==> Created .env from .env.example — open it and add your ANTHROPIC_API_KEY."
else
  echo "==> .env already exists."
fi

# 3) writable data dirs
mkdir -p data/cache data/embeddings data/vectordb data/uploads
chmod -R 775 data 2>/dev/null || true

# 4) build the retrieval index
php scripts/build_embeddings.php || true

# 5) seed a local SQLite DB (default when DB_DRIVER=sqlite)
php scripts/seed.php || true

echo ""
echo "==> Done. Start a local server with:"
echo "    php -S localhost:8000"
echo "    then open http://localhost:8000"
