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

/** Two services of one type, another of its own, and who is running it, in an order nobody can count on. */
#[Operation(name: 'lab:settle-attributed', description: 'Settle one book against another, and say who did.')]
#[Reads]
final readonly class SettleAttributed
{
    /** @return array<string, mixed> */
    public function run(Ledger $payments, ?InvocationContext $context, Greetings $greetings, ?Ledger $receipts): array
    {
        return [
            'payments' => $payments->title(),
            'by' => $context?->actor,
            'wrote' => $greetings->write('settled'),
            'receipts' => $receipts?->title(),
        ];
    }
}
