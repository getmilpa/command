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
use Milpa\Command\InvocationContext;
use Milpa\Command\Tests\Declaration\Fixtures\Attributed;
use Milpa\Command\Tests\Declaration\Fixtures\AttributedInAnotherCase;
use Milpa\Command\Tests\Declaration\Fixtures\AttributedTwice;
use Milpa\Command\Tests\Declaration\Fixtures\Book;
use Milpa\Command\Tests\Declaration\Fixtures\Greet;
use Milpa\Command\Tests\Declaration\Fixtures\Greetings;
use Milpa\Command\Tests\Declaration\Fixtures\Ledger;
use Milpa\Command\Tests\Declaration\Fixtures\Settle;
use Milpa\Command\Tests\Declaration\Fixtures\SettleAttributed;
use Milpa\Command\Tests\Declaration\Fixtures\SettleInAnotherCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A TYPE DOES NOT ALWAYS SAY WHICH SERVICE (getmilpa/framework#271).
 *
 * There is one repository per entity and one interface for all of them. The resolver was asked by type alone, so an
 * operation over two entities received the same repository twice, read and wrote the wrong table, and nothing said so.
 * A resolver may now take the parameter's name as well; one that does not is refused at declaration when two
 * collaborators have the same type.
 */
#[CoversClass(DeclaredOperation::class)]
final class TheResolverIsToldWhichParameterItFillsTest extends TestCase
{
    /** @return iterable<string, array{\Closure}> */
    public static function resolversThatTakeTheName(): iterable
    {
        yield 'the name' => [static fn (string $type, string $parameter): object => new Book($parameter)];
        yield 'an optional name' => [static fn (string $type, ?string $parameter = null): object => new Book($parameter ?? 'nobody said')];
        yield 'whatever is given' => [static fn (string ...$args): object => new Book($args[1] ?? 'nobody said')];
        yield 'the type and whatever is given' => [static fn (string $type, ...$rest): object => new Book($rest[0] ?? 'nobody said')];
        $books = new class () {
            public function get(string $id, string $name = 'nobody said'): object
            {
                return new Book($name);
            }
        };
        yield 'a method, as a closure' => [\Closure::fromCallable([$books, 'get'])];
        yield 'a method, as a first-class callable' => [$books->get(...)];
    }

    #[DataProvider('resolversThatTakeTheName')]
    public function testTwoCollaboratorsOfOneTypeEachReceiveTheirOwn(\Closure $resolver): void
    {
        foreach ([Settle::class, SettleInAnotherCase::class] as $class) {
            self::assertSame(['payments' => 'payments', 'receipts' => 'receipts'], (DeclaredOperation::from($class, $resolver)->handler)([]));
        }
    }

    /**
     * A container's own `get()` is a resolver as it stands, and what it takes beside the id is an option of its own.
     *
     * @return iterable<string, array{object}>
     */
    public static function containers(): iterable
    {
        yield 'the id alone' => [new class () {
            public function get(string $id): object
            {
                return new Greetings();
            }
        }];
        yield 'what to do when it is missing' => [new class () {
            public function get(string $id, int $ifMissing = 1): object
            {
                return $ifMissing === 1 ? new Greetings() : throw new \LogicException('told something it never asked');
            }
        }];
        yield 'whether it is shared' => [new class () {
            public function get(string $id, bool $shared = true): object
            {
                return $shared ? new Greetings() : throw new \LogicException('told something it never asked');
            }
        }];
    }

    #[DataProvider('containers')]
    public function testTheGetOfAContainerServesAsItAlwaysDidAndIsNotTakenForOneThatTellsApart(object $container): void
    {
        foreach ([\Closure::fromCallable([$container, 'get']), $container->get(...)] as $resolver) {
            self::assertTrue((DeclaredOperation::from(Greet::class, $resolver)->handler)(['name' => 'Rod'])['ok']);

            try {
                DeclaredOperation::from(Settle::class, $resolver);
                self::fail('two of one type were declared over a container that is asked by type');
            } catch (DeclarationException $refusal) {
                self::assertStringContainsString('run() takes more than one ' . Ledger::class, $refusal->getMessage());
            }
        }
    }

    public function testEachParameterIsAskedForByItsTypeAndItsExactNameAndTheContextIsNotAskedFor(): void
    {
        $asked = [];
        $greetings = new Greetings();
        $operation = DeclaredOperation::from(
            SettleAttributed::class,
            static function (string $type, string $parameter) use (&$asked, $greetings): object {
                $asked[] = [$type, $parameter];

                return $type === Ledger::class ? new Book($parameter) : $greetings;
            },
        );

        self::assertSame([], $asked, 'declaration must not resolve collaborators');

        $result = ($operation->handler)([], new InvocationContext(actor: 'key:ABC', verified: true));

        self::assertSame([[Ledger::class, 'payments'], [Greetings::class, 'greetings'], [Ledger::class, 'receipts']], $asked);
        self::assertSame('payments', $result['payments']);
        self::assertSame('key:ABC', $result['by']);
        self::assertSame('receipts', $result['receipts']);
        self::assertSame(['settled'], $greetings->written);
    }

    /** @return iterable<string, array{\Closure(\Closure): \Closure, list<string>}> a resolver, and what it is called with */
    public static function resolvers(): iterable
    {
        yield 'the type alone' => [static fn (\Closure $hears): \Closure => static fn (string $type): object => $hears(\func_get_args()), [Greetings::class]];
        yield 'the type and the name' => [static fn (\Closure $hears): \Closure => static fn (string $type, string $parameter): object => $hears(\func_get_args()), [Greetings::class, 'greetings']];
        yield 'an optional name' => [static fn (\Closure $hears): \Closure => static fn (string $type, ?string $parameter = null): object => $hears(\func_get_args()), [Greetings::class, 'greetings']];
        yield 'a name of no declared type' => [static fn (\Closure $hears): \Closure => static fn ($type, $parameter): object => $hears(\func_get_args()), [Greetings::class, 'greetings']];
        yield 'a name among other types' => [static fn (\Closure $hears): \Closure => static fn (string $type, int|string $parameter): object => $hears(\func_get_args()), [Greetings::class, 'greetings']];
        yield 'whatever is given' => [static fn (\Closure $hears): \Closure => static fn (string ...$asked): object => $hears(\func_get_args()), [Greetings::class, 'greetings']];
        yield 'the type and whatever is given' => [static fn (\Closure $hears): \Closure => static fn (string $type, mixed ...$more): object => $hears(\func_get_args()), [Greetings::class, 'greetings']];
        // The `get()` of a container may take options of its own, and it is a resolver as it stands: `$container->get(...)`.
        yield 'options that are no name' => [static fn (\Closure $hears): \Closure => static fn (string $id, int $ifMissing = 1): object => $hears(\func_get_args()), [Greetings::class]];
        yield 'a list of options' => [static fn (\Closure $hears): \Closure => static fn (string $id, array $options = []): object => $hears(\func_get_args()), [Greetings::class]];
        // What a type is CALLED is not what it is: a namespace may say `string`, and nothing in it holds one.
        yield 'options of a namespace that says string' => [static fn (\Closure $hears): \Closure => static fn (string $id, ?\Acme\string\Options $options = null): object => $hears(\func_get_args()), [Greetings::class]];
        yield 'options of a namespace that says mixed' => [static fn (\Closure $hears): \Closure => static fn (string $id, null|\Acme\mixed\Bag|int $options = null): object => $hears(\func_get_args()), [Greetings::class]];
        yield 'nothing at all' => [static fn (\Closure $hears): \Closure => static fn (): object => $hears(\func_get_args()), [Greetings::class]];
        yield 'numbers only' => [static fn (\Closure $hears): \Closure => static fn (string $id, int ...$more): object => $hears(\func_get_args()), [Greetings::class]];
    }

    /**
     * @param \Closure(\Closure): \Closure $resolver
     * @param list<string>                 $expected
     */
    #[DataProvider('resolvers')]
    public function testAResolverIsCalledWithWhatItTakes(\Closure $resolver, array $expected): void
    {
        $heard = [];
        $greetings = new Greetings();
        $operation = DeclaredOperation::from(Greet::class, $resolver(static function (array $asked) use (&$heard, $greetings): object {
            $heard[] = $asked;

            return $greetings;
        }));

        self::assertTrue(($operation->handler)(['name' => 'Rod'])['ok']);
        self::assertSame([$expected], $heard);
        self::assertSame(['Rod'], $greetings->written);
    }

    /** @return iterable<string, array{\Closure}> */
    public static function resolversThatTakeNoName(): iterable
    {
        yield 'the type alone' => [static fn (string $type): object => new Book($type)];
        yield 'nothing at all' => [static fn (): object => new Book('the one there is')];
        yield 'options that are no name' => [static fn (string $type, int $ifMissing = 1): object => new Book($type)];
        yield 'a flag' => [static fn (string $type, bool $shared = true): object => new Book($type)];
        yield 'a list of options' => [static fn (string $type, array $options = []): object => new Book($type)];
        yield 'numbers only' => [static fn (string $id, int ...$more): object => new Book($id)];
        yield 'options of a namespace that says string' => [static fn (string $id, ?\Acme\string\Options $options = null): object => new Book($id)];
        yield 'options of a namespace that says mixed' => [static fn (string $id, null|\Acme\mixed\Bag|int $options = null): object => new Book($id)];
        yield 'options that are two things at once' => [static fn (string $id, null|(\Countable&\Traversable) $options = null): object => new Book($id)];
    }

    #[DataProvider('resolversThatTakeNoName')]
    public function testTwoCollaboratorsOfOneTypeAreRefusedWhenTheResolverCannotTellThemApart(\Closure $resolver): void
    {
        foreach ([Settle::class, SettleAttributed::class, SettleInAnotherCase::class] as $class) {
            try {
                DeclaredOperation::from($class, $resolver);
                self::fail("{$class} was declared over a resolver that hands both parameters the same service");
            } catch (DeclarationException $refusal) {
                self::assertStringContainsString($class, $refusal->getMessage());
                self::assertStringContainsString('run() takes more than one ' . Ledger::class . ' ($payments, $receipts)', $refusal->getMessage());
                self::assertStringContainsString('fn (string $type, string $parameter): object', $refusal->getMessage());
            }
        }
    }

    /** One collaborator of each type leaves nothing to tell apart: the resolver every plugin has today still serves. */
    public function testCollaboratorsOfDifferentTypesNeedNoName(): void
    {
        $greetings = new Greetings();
        $operation = DeclaredOperation::from(Attributed::class, static fn (string $type): object => $greetings);

        self::assertSame('ship it', ($operation->handler)(['note' => 'ship it'])['note']);
        self::assertSame(['ship it'], $greetings->written);
    }

    /** The context is handed over, never asked for: two of it leave the resolver nothing to tell apart. */
    public function testTheContextTakenTwiceIsNoCollaboratorTakenTwice(): void
    {
        foreach ([AttributedTwice::class, AttributedInAnotherCase::class] as $class) {
            $operation = DeclaredOperation::from($class, static fn (string $type): object => new Greetings());

            $result = ($operation->handler)([], new InvocationContext(actor: 'key:ABC', verified: true));

            self::assertTrue($result['same']);
            self::assertSame('key:ABC', $result['by']);
        }
    }

    /** With nobody to resolve them, that is what is said first. */
    public function testWithNoResolverTheMissingOneIsWhatIsRefused(): void
    {
        $this->expectException(DeclarationException::class);
        $this->expectExceptionMessage('but no resolver was given');

        DeclaredOperation::from(Settle::class);
    }
}
