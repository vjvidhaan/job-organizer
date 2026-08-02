<?php
/**
 * Env — tiny .env loader (no external dependency).
 * Reads KEY=VALUE lines, ignores comments/blanks, supports quoted values.
 */
class Env
{
    private static array $vars = [];
    private static bool $loaded = false;

    public static function load(string $path): void
    {
        if (self::$loaded) return;
        self::$loaded = true;

        if (!is_file($path)) return;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            $pos = strpos($line, '=');
            if ($pos === false) continue;
            $key = trim(substr($line, 0, $pos));
            $val = trim(substr($line, $pos + 1));
            if (strlen($val) >= 2 &&
                (($val[0] === '"' && substr($val, -1) === '"') ||
                 ($val[0] === "'" && substr($val, -1) === "'"))) {
                // quoted: keep everything inside the quotes verbatim (may contain '#')
                $val = substr($val, 1, -1);
            } else {
                // unquoted: strip an inline comment introduced by whitespace + '#'
                // (a '#' with no leading space, e.g. inside a token/password, is kept)
                $val = preg_replace('/\s+#.*$/', '', $val);
                $val = trim($val);
            }
            self::$vars[$key] = $val;
        }
    }

    public static function get(string $key, $default = null)
    {
        if (array_key_exists($key, self::$vars)) {
            $v = self::$vars[$key];
            return $v === '' ? $default : $v;
        }
        $env = getenv($key);
        return ($env === false || $env === '') ? $default : $env;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null) return $default;
        return in_array(strtolower((string)$v), ['1', 'true', 'yes', 'on'], true);
    }
}
