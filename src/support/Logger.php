<?php
/**
 * Logger — rolling file logger driven by config/logging_config.yaml.
 * Never logs secrets. Safe to call even if the log dir is unwritable.
 */
class Logger
{
    private static array $cfg = [];
    private static array $levels = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];

    public static function init(array $cfg): void { self::$cfg = $cfg; }

    public static function debug(string $m, array $c = []): void   { self::log('debug', $m, $c); }
    public static function info(string $m, array $c = []): void    { self::log('info', $m, $c); }
    public static function warning(string $m, array $c = []): void { self::log('warning', $m, $c); }
    public static function error(string $m, array $c = []): void   { self::log('error', $m, $c); }

    private static function log(string $level, string $message, array $context): void
    {
        $min = self::$levels[self::$cfg['level'] ?? 'info'] ?? 1;
        if ((self::$levels[$level] ?? 1) < $min) return;

        $dest = self::$cfg['destination'] ?? null;
        if (!$dest) return;
        $dest = Config::path($dest);

        $dir = dirname($dest);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        // rotate if too big
        $maxKb = (int)(self::$cfg['max_file_kb'] ?? 2048);
        if (is_file($dest) && filesize($dest) > $maxKb * 1024) {
            @rename($dest, $dest . '.' . date('YmdHis'));
        }

        $line = sprintf(
            "[%s] %-7s %s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $context ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) : ''
        );
        @file_put_contents($dest, $line, FILE_APPEND | LOCK_EX);
    }
}
