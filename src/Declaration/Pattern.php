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
        $regex = '/' . str_replace('/', '\\/', $this->pattern) . '/u';
        if (@preg_match($regex, '') === false) {
            throw new \InvalidArgumentException("#[Pattern] invalid regular expression: '{$this->pattern}'.");
        }
    }
}
