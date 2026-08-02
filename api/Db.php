<?php
/**
 * Db — PDO data layer with MySQL (Hostinger) / SQLite (local) auto-detect.
 *
 * Self-migrating: creates tables on first use. Self-seeding: loads the curated
 * sample jobs if the database is empty. So a fresh deploy shows a populated,
 * polished UI with zero manual SQL — you only supply DB credentials in .env.
 */
require_once APP_ROOT . '/data/samples/SampleData.php';
require_once APP_ROOT . '/src/inference/Aggregator.php'; // used by seeding to materialize next-actions

class Db
{
    private static ?PDO $pdo = null;
    private static string $driver = 'sqlite';

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;

        self::$driver = strtolower(Env::get('DB_DRIVER', 'sqlite'));
        try {
            if (self::$driver === 'mysql') {
                $host = Env::get('DB_HOST', 'localhost');
                $port = Env::get('DB_PORT', '3306');
                $name = Env::get('DB_NAME', '');
                $dsn  = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
                self::$pdo = new PDO($dsn, Env::get('DB_USER', ''), Env::get('DB_PASS', ''), [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
            } else {
                self::$driver = 'sqlite';
                $path = Config::path(Env::get('SQLITE_PATH', 'data/joborg.sqlite'));
                if (!is_dir(dirname($path))) @mkdir(dirname($path), 0775, true);
                self::$pdo = new PDO('sqlite:' . $path, null, null, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                self::$pdo->exec('PRAGMA foreign_keys = ON');
            }
        } catch (\Throwable $e) {
            Logger::error('DB connection failed', ['err' => $e->getMessage()]);
            throw new \RuntimeException('Database connection failed: ' . $e->getMessage());
        }

        self::migrate();
        self::ensureSeeded();
        return self::$pdo;
    }

    public static function driver(): string { return self::$driver; }

    private static function migrate(): void
    {
        $pk = self::$driver === 'mysql'
            ? 'INT AUTO_INCREMENT PRIMARY KEY'
            : 'INTEGER PRIMARY KEY AUTOINCREMENT';

        self::$pdo->exec("
            CREATE TABLE IF NOT EXISTS jobs (
                id {$pk},
                name       VARCHAR(255) NOT NULL,
                client     VARCHAR(255),
                address    VARCHAR(255),
                status     VARCHAR(40) DEFAULT 'in_progress',
                created_at VARCHAR(32)
            )
        ");

        // Next-action checklist items, materialized from each job's items so the
        // completion state (checkbox) persists across page loads.
        self::$pdo->exec("
            CREATE TABLE IF NOT EXISTS actions (
                id {$pk},
                job_id     INT,
                text       TEXT,
                done       INT DEFAULT 0,
                done_at    VARCHAR(32),
                sort_order INT DEFAULT 0,
                created_at VARCHAR(32)
            )
        ");

        self::$pdo->exec("
            CREATE TABLE IF NOT EXISTS items (
                id {$pk},
                job_id     INT,
                category   VARCHAR(40),
                category_confidence REAL,
                title      VARCHAR(255),
                summary    TEXT,
                occurred_at VARCHAR(20),
                vendor     VARCHAR(255),
                amount     REAL,
                currency   VARCHAR(8),
                labor_hours REAL,
                phase      VARCHAR(40),
                location   VARCHAR(255),
                needs_review INT DEFAULT 0,
                flags      TEXT,
                payload    TEXT,
                source_index INT DEFAULT 0,
                created_at VARCHAR(32)
            )
        ");
    }

    private static function ensureSeeded(): void
    {
        $count = (int) self::$pdo->query('SELECT COUNT(*) AS c FROM jobs')->fetch()['c'];
        if ($count > 0) return;

        foreach (SampleData::seedJobs() as $job) {
            $jobId = self::createJob($job['name'], $job['client'] ?? null, $job['address'] ?? null, $job['status'] ?? 'in_progress');
            foreach ($job['items'] as $i => $item) {
                self::addItem($jobId, $item, $i);
            }
            // materialize the next-action checklist so the dashboard metric and
            // the "Next actions" tab are populated immediately on first load.
            self::syncActions($jobId, Aggregator::nextActions($job['items']));
        }
        Logger::info('Seeded sample jobs');
    }

    private static function nowIso(): string { return gmdate('Y-m-d\TH:i:s\Z'); }

    public static function createJob(string $name, ?string $client, ?string $address, string $status = 'in_progress'): int
    {
        $stmt = self::pdo()->prepare(
            'INSERT INTO jobs (name, client, address, status, created_at) VALUES (?,?,?,?,?)'
        );
        $stmt->execute([$name, $client, $address, $status, self::nowIso()]);
        return (int) self::pdo()->lastInsertId();
    }

    public static function addItem(int $jobId, array $item, int $sourceIndex = 0): int
    {
        $needsReview = Compliance::needsReview($item) ? 1 : 0;
        $stmt = self::pdo()->prepare(
            'INSERT INTO items
             (job_id, category, category_confidence, title, summary, occurred_at, vendor,
              amount, currency, labor_hours, phase, location, needs_review, flags, payload,
              source_index, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            $jobId,
            $item['category'] ?? 'other',
            $item['category_confidence'] ?? 0,
            $item['title'] ?? '',
            $item['summary'] ?? '',
            $item['occurred_at'] ?? null,
            $item['vendor'] ?? null,
            $item['amount'] ?? null,
            $item['currency'] ?? 'USD',
            $item['labor_hours'] ?? null,
            $item['phase'] ?? null,
            $item['location'] ?? null,
            $needsReview,
            json_encode($item['flags'] ?? [], JSON_UNESCAPED_SLASHES),
            json_encode($item, JSON_UNESCAPED_SLASHES),
            $sourceIndex,
            self::nowIso(),
        ]);
        return (int) self::pdo()->lastInsertId();
    }

    public static function listJobs(): array
    {
        $rows = self::pdo()->query(
            'SELECT j.*,
                    (SELECT COUNT(*) FROM items i WHERE i.job_id = j.id) AS item_count,
                    (SELECT COUNT(*) FROM items i WHERE i.job_id = j.id AND i.needs_review = 1) AS review_count,
                    (SELECT COALESCE(SUM(i.amount),0) FROM items i WHERE i.job_id = j.id) AS total_spend
             FROM jobs j ORDER BY j.id DESC'
        )->fetchAll();
        return $rows ?: [];
    }

    public static function getJob(int $id): ?array
    {
        $stmt = self::pdo()->prepare('SELECT * FROM jobs WHERE id = ?');
        $stmt->execute([$id]);
        $job = $stmt->fetch();
        return $job ?: null;
    }

    public static function items(int $jobId): array
    {
        $stmt = self::pdo()->prepare('SELECT * FROM items WHERE job_id = ? ORDER BY source_index ASC, id ASC');
        $stmt->execute([$jobId]);
        $rows = $stmt->fetchAll() ?: [];
        // decode the full payload so the API returns the rich structured item
        return array_map(function ($r) {
            $payload = json_decode($r['payload'] ?? '{}', true) ?: [];
            $payload['id'] = (int) $r['id'];
            $payload['job_id'] = (int) $r['job_id'];
            $payload['needs_review'] = (bool) $r['needs_review'];
            return $payload;
        }, $rows);
    }

    public static function deleteJob(int $id): void
    {
        self::pdo()->prepare('DELETE FROM items WHERE job_id = ?')->execute([$id]);
        self::pdo()->prepare('DELETE FROM actions WHERE job_id = ?')->execute([$id]);
        self::pdo()->prepare('DELETE FROM jobs WHERE id = ?')->execute([$id]);
    }

    // ---- next-action checklist ---------------------------------------------

    /**
     * Reconcile a job's stored actions with a freshly-computed list of action
     * texts: insert any that are new (done = 0), keep the checked state of ones
     * that already exist (matched by text). Returns the full ordered list.
     */
    public static function syncActions(int $jobId, array $texts): array
    {
        $existing = [];
        $stmt = self::pdo()->prepare('SELECT text FROM actions WHERE job_id = ?');
        $stmt->execute([$jobId]);
        foreach ($stmt->fetchAll() as $r) $existing[$r['text']] = true;

        $ins = self::pdo()->prepare(
            'INSERT INTO actions (job_id, text, done, done_at, sort_order, created_at) VALUES (?,?,?,?,?,?)'
        );
        foreach (array_values($texts) as $i => $text) {
            $text = trim((string)$text);
            if ($text === '' || isset($existing[$text])) continue;
            $ins->execute([$jobId, $text, 0, null, $i, self::nowIso()]);
            $existing[$text] = true;
        }
        return self::listActions($jobId);
    }

    public static function listActions(int $jobId): array
    {
        $stmt = self::pdo()->prepare('SELECT * FROM actions WHERE job_id = ? ORDER BY done ASC, sort_order ASC, id ASC');
        $stmt->execute([$jobId]);
        return array_map(fn($r) => [
            'id'      => (int)$r['id'],
            'text'    => $r['text'],
            'done'    => (bool)$r['done'],
            'done_at' => $r['done_at'],
        ], $stmt->fetchAll() ?: []);
    }

    public static function setActionDone(int $actionId, bool $done): ?array
    {
        $stmt = self::pdo()->prepare('UPDATE actions SET done = ?, done_at = ? WHERE id = ?');
        $stmt->execute([$done ? 1 : 0, $done ? self::nowIso() : null, $actionId]);
        $g = self::pdo()->prepare('SELECT job_id FROM actions WHERE id = ?');
        $g->execute([$actionId]);
        $row = $g->fetch();
        return $row ? ['job_id' => (int)$row['job_id']] : null;
    }

    /** Global completion ratio for the dashboard metric. */
    public static function actionStats(): array
    {
        $row = self::pdo()->query('SELECT COUNT(*) AS total, COALESCE(SUM(done),0) AS done FROM actions')->fetch();
        return ['done' => (int)($row['done'] ?? 0), 'total' => (int)($row['total'] ?? 0)];
    }
}
