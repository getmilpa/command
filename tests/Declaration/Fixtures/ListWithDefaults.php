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

/** Every input may be left out, and left out means a value: the empty ones are values too. */
#[Operation(name: 'docs:page', description: 'Page over documents.')]
#[Reads]
final readonly class ListWithDefaults
{
    /**
     * @param array<mixed> $tags
     * @param array<mixed> $fields
     */
    public function __construct(
        public string $order = 'newest',
        public string $query = '',
        public int $offset = 0,
        public float $score = 0.5,
        public bool $archived = false,
        public array $tags = [],
        public array $fields = ['id', 'title'],
        public Status $status = Status::Draft,
        public Severity $severity = Severity::Info,
        public Priority $priority = Priority::High,
        public ?string $locale = 'en',
        public ?Status $only = Status::Published,
        public ?Priority $urgency = Priority::Low,
    ) {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        return get_object_vars($this);
    }
}
