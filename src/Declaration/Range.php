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
 * Declares inclusive minimum and/or maximum numeric bounds on an `int` or `float` operation
 * parameter, emitting JSON-Schema `minimum` and `maximum` for every surface projector.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class Range
{
    public function __construct(
        public int|float|null $min = null,
        public int|float|null $max = null,
    ) {
        if ($this->min === null && $this->max === null) {
            throw new \InvalidArgumentException('#[Range] requires at least one of min or max.');
        }
        if ($this->min !== null && $this->max !== null && $this->min > $this->max) {
            throw new \InvalidArgumentException('#[Range] min cannot exceed max.');
        }
    }
}
