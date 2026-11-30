<?php

namespace App\Support;

/**
 * LIKE patterns from user text: `%`, `_` and `\` typed by the user are matched literally, so searching "%" finds
 * values containing a percent sign instead of every row. MySQL/MariaDB escape with a backslash by default.
 */
final class Like
{
    public static function contains(string $text): string
    {
        return '%'.self::escape($text).'%';
    }

    public static function startsWith(string $text): string
    {
        return self::escape($text).'%';
    }

    private static function escape(string $text): string
    {
        return addcslashes($text, '\\%_');
    }
}
