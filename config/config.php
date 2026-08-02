<?php
/**
 * config.php — application bootstrap.
 *
 * Loads .env, parses the YAML config files, wires the logger, and exposes a
 * single Config facade used across the app. Include this once at the top of
 * every entry point (index.php and every api/*.php).
 */

define('APP_ROOT', dirname(__DIR__));

require_once APP_ROOT . '/src/support/Env.php';
require_once APP_ROOT . '/src/support/Yaml.php';
require_once APP_ROOT . '/src/support/Logger.php';
require_once APP_ROOT . '/src/support/Schema.php';

class Config
{
    private static array $model = [];
    private static array $logging = [];
    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) return;
        self::$booted = true;

        Env::load(APP_ROOT . '/.env');

        self::$model   = Yaml::parseFile(APP_ROOT . '/config/model_config.yaml');
        self::$logging = Yaml::parseFile(APP_ROOT . '/config/logging_config.yaml');

        Logger::init(self::$logging);

        // error visibility follows APP_DEBUG
        if (Env::bool('APP_DEBUG', false)) {
            error_reporting(E_ALL);
            ini_set('display_errors', '1');
        } else {
            ini_set('display_errors', '0');
        }
        date_default_timezone_set('UTC');
    }

    /** Resolve a repo-relative path to an absolute one. */
    public static function path(string $rel): string
    {
        if ($rel === '') return APP_ROOT;
        if (preg_match('#^([a-zA-Z]:[\\\\/]|/)#', $rel)) return $rel; // already absolute
        return APP_ROOT . '/' . ltrim($rel, '/');
    }

    public static function model(): array   { self::boot(); return self::$model; }
    public static function logging(): array { self::boot(); return self::$logging; }

    /** Which provider is active: env AI_PROVIDER overrides the yaml. */
    public static function activeProvider(): string
    {
        self::boot();
        $override = Env::get('AI_PROVIDER');
        if ($override) return strtolower($override);
        return strtolower(self::$model['active_provider'] ?? 'local');
    }

    public static function providerConfig(string $name): array
    {
        self::boot();
        return self::$model['providers'][$name] ?? [];
    }

    public static function pipeline(): array
    {
        self::boot();
        return self::$model['pipeline'] ?? [];
    }

    public static function rag(): array
    {
        self::boot();
        return self::$model['rag'] ?? ['enabled' => false];
    }

    public static function apiKey(string $provider): ?string
    {
        self::boot();
        return match ($provider) {
            'claude' => Env::get('ANTHROPIC_API_KEY'),
            'openai' => Env::get('OPENAI_API_KEY'),
            default  => null,
        };
    }

    /** True when we have what we need to call the active cloud provider. */
    public static function aiReady(): bool
    {
        $p = self::activeProvider();
        if ($p === 'local') return true;
        return (bool) self::apiKey($p);
    }
}

Config::boot();
