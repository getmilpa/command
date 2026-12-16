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
 * Declares minimum and/or maximum character length constraints on a string operation parameter,
 * emitting JSON-Schema `minLength` and `maxLength` for every surface projector.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class Length
{
    public function __construct(
        public ?int $min = null,
        public ?int $max = null,
    ) {
        if ($this->min === null && $this->max === null) {
            throw new \InvalidArgumentException('#[Length] requires at least one of min or max.');
        }
        if ($this->min !== null && $this->min < 0) {
            throw new \InvalidArgumentException('#[Length] min must be >= 0.');
        }
        if ($this->max !== null && $this->max < 0) {
            throw new \InvalidArgumentException('#[Length] max must be >= 0.');
        }
        if ($this->min !== null && $this->max !== null && $this->min > $this->max) {
            throw new \InvalidArgumentException('#[Length] min cannot exceed max.');
        }
    }
}
