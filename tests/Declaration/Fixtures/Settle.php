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

use Milpa\Command\Declaration\Operation;
use Milpa\Command\Declaration\Reads;

/** Works through two services of one type. Only the name of each parameter says which is which. */
#[Operation(name: 'lab:settle', description: 'Settle one book against another.')]
#[Reads]
final readonly class Settle
{
    /** @return array<string, mixed> */
    public function run(Ledger $payments, Ledger $receipts): array
    {
        return ['payments' => $payments->title(), 'receipts' => $receipts->title()];
    }
}
