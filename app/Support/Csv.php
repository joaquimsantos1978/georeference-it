<?php

namespace App\Support;

/**
 * CSV writing for downloads that get opened in spreadsheet software. Much of what we export is
 * free text (visitors' remarks and typed names, GBIF's verbatim fields), and Excel/LibreOffice
 * execute a cell as a formula when it starts with certain characters.
 */
class Csv
{
    // =, +, -, @ (ASCII and full-width), tab, CR, LF. Deliberately not a /u pattern: that fails
    // on invalid UTF-8, which would let such a value through unprefixed.
    private const FORMULA_PREFIX = '/^(?:[=+\-@\t\r\n]|＝|＋|－|＠)/';

    // Excel in locales whose list separator is ";" (most of Europe) splits our comma-separated
    // files on it, so text inside a value can start a cell of its own after a ";" or a line break.
    // Matches that position when a formula character follows, even behind quotes. CR and LF are
    // not in the second set, so CRLF line breaks stay intact.
    private const INNER_FORMULA = '/(?<=[;\r\n])(?="*(?:[=+\-@\t]|＝|＋|－|＠))/';

    // A plain number is harmless and must stay intact (e.g. negative coordinates).
    private const PLAIN_NUMBER = '/^[+\-]?(\d+(\.\d*)?|\.\d+)([eE][+\-]?\d+)?$/D';

    /**
     * fputcsv() with formula neutralization.
     *
     * The empty escape argument matters: with PHP's default backslash escape, a value containing
     * \" is not quote-doubled, so it can close its field early and start a new, unprefixed cell.
     *
     * @param resource $handle
     */
    public static function writeRow($handle, array $row): void
    {
        fputcsv($handle, array_map(self::neutralize(...), $row), ',', '"', '');
    }

    public static function neutralize(mixed $value): mixed
    {
        if (!is_string($value) || preg_match(self::PLAIN_NUMBER, $value)) {
            return $value;
        }

        if (preg_match(self::FORMULA_PREFIX, $value)) {
            $value = "'" . $value;
        }

        return preg_replace(self::INNER_FORMULA, "'", $value);
    }
}
