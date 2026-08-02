<?php
/**
 * Yaml — minimal YAML reader for our config files.
 *
 * Supports the subset we actually use: nested maps (by 2-space indentation)
 * and scalar values (string / int / float / bool / null). Inline "# comments"
 * are stripped. This is intentionally tiny — not a general YAML engine — so the
 * project has zero external dependencies and runs on stock Hostinger PHP.
 */
class Yaml
{
    public static function parseFile(string $path): array
    {
        if (!is_file($path)) return [];
        return self::parse(file_get_contents($path));
    }

    public static function parse(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $root = [];
        // stack of [indent => &arrayRef]
        $stack = [[-1, &$root]];

        foreach ($lines as $raw) {
            // skip blank / full-line comments
            if (trim($raw) === '' || preg_match('/^\s*#/', $raw)) continue;

            // measure indentation (spaces)
            preg_match('/^(\s*)/', $raw, $m);
            $indent = strlen($m[1]);
            $content = trim($raw);

            // strip trailing inline comment (naive but fine for our files)
            $content = self::stripInlineComment($content);
            if ($content === '') continue;

            // pop stack to the correct parent
            while (count($stack) > 1 && $indent <= $stack[count($stack) - 1][0]) {
                array_pop($stack);
            }
            $parent = &$stack[count($stack) - 1][1];

            $colon = strpos($content, ':');
            if ($colon === false) continue;

            $key = trim(substr($content, 0, $colon));
            $val = trim(substr($content, $colon + 1));

            if ($val === '') {
                // start of a nested map
                $parent[$key] = [];
                $stack[] = [$indent, &$parent[$key]];
            } else {
                $parent[$key] = self::castScalar($val);
            }
            unset($parent);
        }
        return $root;
    }

    private static function stripInlineComment(string $s): string
    {
        // don't strip inside quotes
        $inSingle = false; $inDouble = false;
        for ($i = 0; $i < strlen($s); $i++) {
            $c = $s[$i];
            if ($c === "'" && !$inDouble) $inSingle = !$inSingle;
            elseif ($c === '"' && !$inSingle) $inDouble = !$inDouble;
            elseif ($c === '#' && !$inSingle && !$inDouble && $i > 0 && $s[$i - 1] === ' ') {
                return rtrim(substr($s, 0, $i));
            }
        }
        return $s;
    }

    private static function castScalar(string $v)
    {
        if (strlen($v) >= 2) {
            $f = $v[0]; $l = substr($v, -1);
            if (($f === '"' && $l === '"') || ($f === "'" && $l === "'")) {
                return substr($v, 1, -1);
            }
        }
        $low = strtolower($v);
        if ($low === 'true' || $low === 'yes')  return true;
        if ($low === 'false' || $low === 'no')  return false;
        if ($low === 'null' || $low === '~' || $low === '') return null;
        if (preg_match('/^-?\d+$/', $v))        return (int)$v;
        if (preg_match('/^-?\d*\.\d+$/', $v))   return (float)$v;
        return $v;
    }
}
