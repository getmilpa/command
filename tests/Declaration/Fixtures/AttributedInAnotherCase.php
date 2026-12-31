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

/** {@see AttributedTwice}, with the context written as PHP also reads it: a class name has no case. */
#[Operation(name: 'lab:attributed-in-another-case', description: 'Say who is asking, twice.')]
#[Reads]
final readonly class AttributedInAnotherCase
{
    /** @return array<string, mixed> */
    public function run(?\Milpa\Command\invocationContext $asks, Greetings $greetings, ?\Milpa\Command\INVOCATIONCONTEXT $answers): array
    {
        return ['same' => $asks === $answers, 'by' => $asks?->actor, 'wrote' => $greetings->write('asked')];
    }
}
