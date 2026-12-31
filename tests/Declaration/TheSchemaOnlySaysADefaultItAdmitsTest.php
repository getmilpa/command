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

namespace Milpa\Command\Tests\Declaration;

use Milpa\Command\Declaration\DeclaredOperation;
use Milpa\Command\Tests\Declaration\Fixtures\ListWithDefaults;
use Milpa\Command\Tests\Declaration\Fixtures\ListWithFilters;
use Milpa\Command\Tests\Declaration\Fixtures\Priority;
use Milpa\Command\Tests\Declaration\Fixtures\Severity;
use Milpa\Command\Tests\Declaration\Fixtures\Status;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A default is one more value of its input, so the schema has to admit it.
 *
 * A nullable input is said by its non-null type, and `{"type": "string", "default": null}` contradicts itself: an
 * OpenAPI validator refuses the document that carries it, and a terminal that fills defaults in hands over a `null` no
 * enum has a case for (getmilpa/framework#280).
 */
#[CoversClass(DeclaredOperation::class)]
final class TheSchemaOnlySaysADefaultItAdmitsTest extends TestCase
{
    public function testANullDefaultIsSaidByBeingOptionalAndByNothingElse(): void
    {
        self::assertSame(
            [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string'],
                    'limit' => ['type' => 'integer'],
                    'score' => ['type' => 'number'],
                    'archived' => ['type' => 'boolean'],
                    'tags' => ['type' => 'array'],
                    'status' => ['type' => 'string', 'enum' => ['draft', 'published']],
                    'severity' => ['type' => 'integer', 'enum' => [0, 5]],
                    'priority' => ['type' => 'string', 'enum' => ['Low', 'High']],
                ],
            ],
            DeclaredOperation::from(ListWithFilters::class)->inputSchema,
        );
    }

    public function testAnyOtherDefaultIsSaidAsTheSchemaSaysItsValues(): void
    {
        self::assertSame(
            [
                'type' => 'object',
                'properties' => [
                    'order' => ['type' => 'string', 'default' => 'newest'],
                    'query' => ['type' => 'string', 'default' => ''],
                    'offset' => ['type' => 'integer', 'default' => 0],
                    'score' => ['type' => 'number', 'default' => 0.5],
                    'archived' => ['type' => 'boolean', 'default' => false],
                    'tags' => ['type' => 'array', 'default' => []],
                    'fields' => ['type' => 'array', 'default' => ['id', 'title']],
                    'status' => ['type' => 'string', 'enum' => ['draft', 'published'], 'default' => 'draft'],
                    'severity' => ['type' => 'integer', 'enum' => [0, 5], 'default' => 0],
                    'priority' => ['type' => 'string', 'enum' => ['Low', 'High'], 'default' => 'High'],
                    'locale' => ['type' => 'string', 'default' => 'en'],
                    'only' => ['type' => 'string', 'enum' => ['draft', 'published'], 'default' => 'published'],
                    'urgency' => ['type' => 'string', 'enum' => ['Low', 'High'], 'default' => 'Low'],
                ],
            ],
            DeclaredOperation::from(ListWithDefaults::class)->inputSchema,
        );
    }

    /** @return iterable<string, array{class-string, array<string, mixed>}> an operation, and what it runs with when nothing is given */
    public static function whatAnOmittedInputMeans(): iterable
    {
        yield 'null' => [ListWithFilters::class, [
            'query' => null, 'limit' => null, 'score' => null, 'archived' => null, 'tags' => null,
            'status' => null, 'severity' => null, 'priority' => null,
        ]];
        yield 'a value' => [ListWithDefaults::class, [
            'order' => 'newest', 'query' => '', 'offset' => 0, 'score' => 0.5, 'archived' => false, 'tags' => [],
            'fields' => ['id', 'title'], 'status' => Status::Draft, 'severity' => Severity::Info,
            'priority' => Priority::High, 'locale' => 'en', 'only' => Status::Published, 'urgency' => Priority::Low,
        ]];
    }

    /**
     * Some surfaces leave an omitted input out and some fill in the default the schema says: the operation runs the same.
     *
     * @param class-string         $class
     * @param array<string, mixed> $expected
     */
    #[DataProvider('whatAnOmittedInputMeans')]
    public function testAnOmittedInputMeansItsPhpDefaultWhetherOrNotTheSurfaceFillsItIn(string $class, array $expected): void
    {
        $operation = DeclaredOperation::from($class);
        $filled = [];
        foreach ($operation->inputSchema['properties'] ?? [] as $name => $spec) {
            if (\array_key_exists('default', $spec)) {
                $filled[$name] = $spec['default'];
            }
        }

        self::assertSame($expected, ($operation->handler)([]));
        self::assertSame($expected, ($operation->handler)($filled));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('whatAnOmittedInputMeans')]
    public function testTheSchemaCrossesTheWireAsItIs(string $class): void
    {
        $schema = DeclaredOperation::from($class)->inputSchema;

        self::assertSame($schema, json_decode(json_encode($schema, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR));
    }
}
