<?php

namespace App\Support;

/**
 * Helpers for the CSV downloads.
 */
class Csv
{
    /**
     * Spreadsheets run cells that start with =, +, - or @ as formulas; a
     * leading quote keeps a value like "=HYPERLINK(…)" as plain text.
     */
    public static function safe(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** Whether the cell is a plain number, such as -18.5, which is no formula. */
    public static function isNumber(string $value): bool
    {
        return preg_match('/^-?\d+(\.\d+)?$/D', $value) === 1;
    }
}
