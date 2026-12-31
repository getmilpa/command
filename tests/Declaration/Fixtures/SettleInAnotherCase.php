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
use Milpa\Command\InvocationContext;

/** {@see Settle}, with its second type written as PHP also reads it: a class name has no case. */
#[Operation(name: 'lab:settle-in-another-case', description: 'Settle one book against another.')]
#[Reads]
final readonly class SettleInAnotherCase
{
    /** @return array<string, mixed> */
    public function run(?InvocationContext $by, Ledger $payments, ledger $receipts): array
    {
        return ['payments' => $payments->title(), 'receipts' => $receipts->title()] + ($by === null ? [] : ['by' => $by->actor]);
    }
}
