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

/** Takes the context twice beside one collaborator: it is one context, and nobody is asked for it. */
#[Operation(name: 'lab:attributed-twice', description: 'Say who is asking, twice.')]
#[Reads]
final readonly class AttributedTwice
{
    /** @return array<string, mixed> */
    public function run(?InvocationContext $asks, Greetings $greetings, ?InvocationContext $answers): array
    {
        return ['same' => $asks === $answers, 'by' => $asks?->actor, 'wrote' => $greetings->write('asked')];
    }
}
