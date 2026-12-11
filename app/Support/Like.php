<?php

namespace App\Support;

/**
 * Helpers for SQL `like` searches. A search for "50%" or "a_b" should match
 * those characters, not treat them as wildcards, on every database. Each
 * `like ?` that takes one of these patterns must end with
 * `escape '!'` (see Like::ESCAPE_CLAUSE), since SQLite and Oracle have no
 * default escape character.
 */
class Like
{
    public const ESCAPE_CLAUSE = "escape '!'";

    /**
     * The term with !, % and _ escaped by a leading !.
     */
    public static function escape(string $term): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
    }

    /**
     * A pattern that matches values containing the term anywhere.
     */
    public static function contains(string $term): string
    {
        return '%'.self::escape($term).'%';
    }
}
