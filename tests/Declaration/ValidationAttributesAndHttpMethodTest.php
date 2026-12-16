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

use Milpa\Command\Declaration\DeclarationException;
use Milpa\Command\Declaration\DeclaredOperation;
use Milpa\Command\Declaration\Format;
use Milpa\Command\Declaration\Length;
use Milpa\Command\Declaration\Mutates;
use Milpa\Command\Declaration\Operation as OperationAttribute;
use Milpa\Command\Declaration\Pattern;
use Milpa\Command\Declaration\Range;
use Milpa\Command\Declaration\Reads;
use Milpa\Command\Effect\Externality;
use Milpa\Command\Effect\Mutation;
use Milpa\Command\Effect\Reversibility;
use Milpa\Command\Effect\Subject;
use Milpa\Command\Operation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Length::class)]
#[CoversClass(Range::class)]
#[CoversClass(Pattern::class)]
#[CoversClass(Format::class)]
#[CoversClass(DeclaredOperation::class)]
#[CoversClass(Operation::class)]
final class ValidationAttributesAndHttpMethodTest extends TestCase
{
    public function testDerivesLengthRangePatternFormatAndExplicitHttpMethod(): void
    {
        $op = DeclaredOperation::from(ValidatedUpdateUserFixture::class);

        self::assertSame('PATCH', $op->httpMethod);
        self::assertSame([
            'type' => 'object',
            'required' => ['email', 'slug', 'age', 'score'],
            'properties' => [
                'email' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 120, 'format' => 'email'],
                'slug' => ['type' => 'string', 'pattern' => '^[a-z0-9-]+$'],
                'age' => ['type' => 'integer', 'minimum' => 18, 'maximum' => 120],
                'score' => ['type' => 'number', 'minimum' => 0.0, 'maximum' => 100.5],
            ],
        ], $op->inputSchema);
    }

    public function testRejectsInvalidAttributeConfigurations(): void
    {
        $invalid = [
            static fn () => new Length(),
            static fn () => new Length(min: -1),
            static fn () => new Length(max: -1),
            static fn () => new Length(min: 10, max: 5),
            static fn () => new Range(),
            static fn () => new Range(min: 10, max: 5),
            static fn () => new Pattern(''),
            static fn () => new Pattern('[unclosed'),
            static fn () => new Format('phone'),
        ];

        foreach ($invalid as $index => $factory) {
            try {
                $factory();
                self::fail("Expected case #{$index} to throw InvalidArgumentException.");
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRejectsValidationAttributesPlacedOnIncompatibleTypes(): void
    {
        foreach ([
            LengthOnIntFixture::class => '#[Length] on non-string',
            RangeOnStringFixture::class => '#[Range] on non-numeric',
            PatternOnIntFixture::class => '#[Pattern] on non-string',
            FormatOnIntFixture::class => '#[Format] on non-string',
        ] as $fixture => $expectedFragment) {
            try {
                DeclaredOperation::from($fixture);
                self::fail("Expected {$fixture} to throw DeclarationException.");
            } catch (DeclarationException $e) {
                self::assertStringContainsString($expectedFragment, $e->getMessage());
            }
        }
    }

    public function testRejectsInvalidOrMutatingGetHttpMethods(): void
    {
        try {
            DeclaredOperation::from(MutatingGetFixture::class);
            self::fail('Expected mutating GET to be refused.');
        } catch (DeclarationException $e) {
            self::assertStringContainsString("httpMethod 'GET'", $e->getMessage());
        }

        try {
            DeclaredOperation::from(InvalidMethodFixture::class);
            self::fail('Expected invalid HTTP method to be refused.');
        } catch (DeclarationException $e) {
            self::assertStringContainsString("invalid httpMethod 'TRACE'", $e->getMessage());
        }

        $readPost = DeclaredOperation::from(ReadPostFixture::class);
        self::assertSame('POST', $readPost->httpMethod);
    }
}

#[OperationAttribute(name: 'users:update', description: 'Update user profile.', path: '/users/{id}', method: 'patch')]
#[Mutates(Mutation::Persistent, Externality::None, Reversibility::ManualRecovery, subject: Subject::Data)]
final class ValidatedUpdateUserFixture
{
    public function __construct(
        #[Length(min: 5, max: 120)]
        #[Format('email')]
        public readonly string $email,
        #[Pattern('^[a-z0-9-]+$')]
        public readonly string $slug,
        #[Range(min: 18, max: 120)]
        public readonly int $age,
        #[Range(min: 0.0, max: 100.5)]
        public readonly float $score,
    ) {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        return ['ok' => true];
    }
}

#[OperationAttribute(name: 'bad:length', description: 'Bad length.')]
#[Reads]
final class LengthOnIntFixture
{
    public function __construct(#[Length(min: 1)] public readonly int $count)
    {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        return [];
    }
}

#[OperationAttribute(name: 'bad:range', description: 'Bad range.')]
#[Reads]
final class RangeOnStringFixture
{
    public function __construct(#[Range(min: 1)] public readonly string $label)
    {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        return [];
    }
}

#[OperationAttribute(name: 'bad:pattern', description: 'Bad pattern.')]
#[Reads]
final class PatternOnIntFixture
{
    public function __construct(#[Pattern('^\d+$')] public readonly int $n)
    {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        return [];
    }
}

#[OperationAttribute(name: 'bad:format', description: 'Bad format.')]
#[Reads]
final class FormatOnIntFixture
{
    public function __construct(#[Format('uuid')] public readonly int $id)
    {
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        return [];
    }
}

#[OperationAttribute(name: 'bad:mutating-get', description: 'Bad GET.', method: 'GET')]
#[Mutates(Mutation::Persistent, Externality::None, Reversibility::ManualRecovery, subject: Subject::Data)]
final class MutatingGetFixture
{
    /** @return array<string, mixed> */
    public function run(): array
    {
        return [];
    }
}

#[OperationAttribute(name: 'bad:trace', description: 'Bad TRACE.', method: 'TRACE')]
#[Reads]
final class InvalidMethodFixture
{
    /** @return array<string, mixed> */
    public function run(): array
    {
        return [];
    }
}

#[OperationAttribute(name: 'search:query', description: 'Complex read over POST.', method: 'post')]
#[Reads]
final class ReadPostFixture
{
    /** @return array<string, mixed> */
    public function run(): array
    {
        return [];
    }
}
