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
 * Declares a closed semantic string format (`email`, `uuid`, `date`, `date-time`, or `uri`) on a
 * string operation parameter, emitting JSON-Schema `format` for every surface projector.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class Format
{
    /** @var list<string> */
    public const array SUPPORTED = ['email', 'uuid', 'date', 'date-time', 'uri'];

    public function __construct(
        public string $format,
    ) {
        if (!\in_array($this->format, self::SUPPORTED, true)) {
            throw new \InvalidArgumentException(
                "#[Format] unsupported format '{$this->format}'. Supported: " . implode(', ', self::SUPPORTED) . '.'
            );
        }
    }
}
