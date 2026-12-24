<?php

/**
 * This file is part of Milpa Command — the Command-as-atom core of the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/command
 */

declare(strict_types=1);

namespace Milpa\Command\Declaration;

/**
 * Declares a regular expression constraint on a string operation parameter, emitting JSON-Schema
 * `pattern` (without PCRE delimiters) for every surface projector.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class Pattern
{
    public function __construct(
        public string $pattern,
    ) {
        if ($this->pattern === '') {
            throw new \InvalidArgumentException('#[Pattern] requires a non-empty regular expression.');
        }
        if (self::isPcreDelimited($this->pattern)) {
            throw new \InvalidArgumentException(
                "#[Pattern] expects a raw JSON-Schema regular expression without PCRE delimiters: '{$this->pattern}'. Remove the outer delimiters.",
            );
        }
        $regex = self::delimit($this->pattern);
        if (@preg_match($regex, '') === false) {
            throw new \InvalidArgumentException("#[Pattern] invalid regular expression: '{$this->pattern}'.");
        }
    }

    /**
     * Detects PHP PCRE-delimited patterns (e.g. '/^foo$/', '/\A...\z/', '/[a-z]+/i', '~^a$~')
     * that would silently compile into unmatchable or broken JSON-Schema/HTML5 regexes when re-delimited.
     */
    public static function isPcreDelimited(string $pattern): bool
    {
        if (preg_match('/^([\/~#])(.+)\1([imsxuADUJ]*)$/s', $pattern, $match) !== 1) {
            return false;
        }
        $delimiter = $match[1];
        $body = $match[2];
        $flags = $match[3];
        if (preg_match('/(?<!\\\\)(?:\\\\\\\\)*' . preg_quote($delimiter, '/') . '/', $body) === 1) {
            return false;
        }

        return $flags !== ''
            || preg_match('/^(?:\^|\\\\A)|(?<!\\\\)(?:\\\\\\\\)*(?:\$|\\\\[zZ])$/', $body) === 1
            || str_contains($body, '\\' . $delimiter);
    }

    /** Wraps a raw JSON-Schema pattern in PCRE `/.../u` delimiters without double-escaping existing `\/`. */
    public static function delimit(string $raw): string
    {
        $escaped = preg_replace('/((?:^|[^\\\\])(?:\\\\\\\\)*)\//', '$1\\/', $raw);

        return '/' . ($escaped ?? str_replace('/', '\\/', $raw)) . '/u';
    }
}
