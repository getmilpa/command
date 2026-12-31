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

namespace Milpa\Command\Tests\Declaration\Fixtures;

/** One of the services behind {@see Ledger}: it says which. */
final readonly class Book implements Ledger
{
    public function __construct(private string $title)
    {
    }

    public function title(): string
    {
        return $this->title;
    }
}
