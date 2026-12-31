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

/** Every input may be left out, and left out means `null`. */
#[Operation(name: 'docs:list', description: 'List documents.')]
#[Reads]
final readonly class ListWithFilters
{
    /** @param array<mixed>|null $tags */
    public function __construct(
        public ?string $query = null,
        public ?int $limit = null,
        public ?float $score = null,
        public ?bool $archived = null,
        public ?array $tags = null,
        public ?Status $status = null,
        public ?Severity $severity = null,
        public ?Priority $priority = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        return get_object_vars($this);
    }
}
