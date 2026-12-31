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

namespace Milpa\Command\Declaration;

use Milpa\Command\InvocationContext;
use Milpa\Command\Operation as OperationContract;

/**
 * Turns a declared class into the SAME `Operation` value object every projector already reads.
 *
 * This is the derivation half of greenhouse decisions/0212. The rule it implements, in one line:
 *
 *   **What changes authority is DECLARED; what a type already says is DERIVED.**
 *
 * So the attributes carry intent — the name, the purpose, what it mutates, whose authority it
 * spends, which argument the human must name — and this class reads the CONSTRUCTOR to derive the
 * input schema and the RETURN TYPE to derive the output one. A `string $name` needs no
 * `['type' => 'string']` written beside it; a PHP enum needs no second list of its own values.
 *
 * ── WHY IT PRODUCES THE OLD VALUE OBJECT AND NOT A NEW ONE ──────────────────────────────────────
 *
 * Because nothing downstream may change. CLI flags, MCP tools, HTTP routes and methods, consent,
 * signatures, the agent's catalogue and `plugins:architecture` all read `Operation` today, and 82
 * declaration sites across the platform build it by hand. Emitting a different type would fork the
 * ecosystem on the day it landed. Emitting the same one makes the two styles peers: the attribute
 * wins where it exists, and the hand-written form dies by attrition rather than by decree.
 *
 * ── WHY IT RUNS ONCE, AT DECLARATION ────────────────────────────────────────────────────────────
 *
 * Reflection is not free, and an operation is declared once per process and invoked many times. So
 * every reflective question — the schema, the target, the collaborators `run()` needs, whether they
 * can even be resolved — is asked HERE, and the handler that comes out closes over plain arrays. A
 * request pays nothing for having been declared this way.
 *
 * ── WHAT IT REFUSES TO GUESS ────────────────────────────────────────────────────────────────────
 *
 * Every refusal below names the class and says what to declare, and every one of them exists because
 * the alternative is a silent lie:
 *
 *   - Neither `#[Mutates]` nor `#[Reads]`. Silence is not «harmless»; an author who forgets would
 *     ship `mutating: false` on an operation that writes.
 *   - A constructor parameter whose type cannot become a schema. Emitting an empty `{}` would tell
 *     every surface «anything goes».
 *   - Two `#[Target]`s. Two named targets is not a stricter contract, it is an ambiguous one.
 *   - A `run()` that needs collaborators with nobody to resolve them — caught at declaration, not on
 *     the first request in production.
 *   - Two collaborators of one type over a resolver that is only told the type. Both would be handed
 *     the same service, and an operation over two repositories would write in the wrong one.
 */
final class DeclaredOperation
{
    /** Does this class declare itself an operation? Lets a provider mix both styles in one list. */
    public static function isDeclared(string $class): bool
    {
        return class_exists($class)
            && (new \ReflectionClass($class))->getAttributes(Operation::class) !== [];
    }

    /**
     * Derives the operation a declared class describes — once, at declaration.
     *
     * @param class-string  $class   The declaring class.
     * @param \Closure|null $resolve `fn (string $type): object` — how `run()`'s collaborators are found. One that takes
     *                               a second argument, `fn (string $type, string $parameter): object`, is told the name
     *                               of the parameter too: what tells apart two collaborators of one type.
     *
     * @throws DeclarationException when the declaration cannot be derived without guessing
     */
    public static function from(string $class, ?\Closure $resolve = null): OperationContract
    {
        if (!class_exists($class)) {
            throw new DeclarationException("Cannot derive an operation from '{$class}': the class does not exist.");
        }

        $reflection = new \ReflectionClass($class);
        $declaration = self::attribute($reflection, Operation::class);

        if (!$declaration instanceof Operation) {
            throw new DeclarationException(
                "Class {$class} is not a declared operation: add #[Operation(name: '…', description: '…')]."
            );
        }

        $mutates = self::attribute($reflection, Mutates::class);
        $reads = self::attribute($reflection, Reads::class);

        if ($mutates instanceof Mutates && $reads instanceof Reads) {
            throw new DeclarationException(
                "Operation {$class} declares BOTH #[Mutates] and #[Reads]. It is one or the other — "
                . 'an operation that both writes and does not write has no answer to give a consumer.'
            );
        }

        if (!$mutates instanceof Mutates && !$reads instanceof Reads) {
            throw new DeclarationException(
                "Operation {$class} declares neither #[Mutates] nor #[Reads]. Silence is not an answer: "
                . 'an operation that forgot to say it writes would ship as mutating: false and every '
                . 'consumer would believe it. Declare what this one does.'
            );
        }

        if (!$reflection->hasMethod('run') || !$reflection->getMethod('run')->isPublic()) {
            throw new DeclarationException(
                "Operation {$class} has no public run() method — the handler is a method here, with its "
                . 'collaborators injected and its return type declaring the output.'
            );
        }

        [$schema, $parameters, $namedTarget] = self::inputContract($reflection, $class);
        $run = $reflection->getMethod('run');
        $collaborators = self::collaborators($run, $class, $resolve);
        $names = self::names($run, $class, $collaborators, $resolve);
        $purpose = self::attribute($reflection, Because::class);
        $needs = self::attribute($reflection, Needs::class);
        $needs = $needs instanceof Needs ? $needs : new Needs();

        $httpMethod = $declaration->method !== null ? strtoupper(trim($declaration->method)) : null;

        try {
            return new OperationContract(
                name: $declaration->name,
                description: $purpose instanceof Because
                    ? $declaration->description . ' ' . $purpose->purpose
                    : $declaration->description,
                handler: self::handler($class, $parameters, $collaborators, $names, $resolve),
                inputSchema: $schema,
                mutating: $mutates instanceof Mutates,
                requiresConfirmation: self::attribute($reflection, Confirms::class) instanceof Confirms,
                scopes: $needs->scopes,
                outputSchema: self::outputContract($run),
                version: $declaration->version,
                path: $declaration->path,
                surfaces: $declaration->surfaces,
                permission: $needs->permission,
                namedTarget: $namedTarget,
                effects: ($mutates ?? $reads)->profile(),
                httpMethod: $httpMethod,
            );
        } catch (\InvalidArgumentException $e) {
            throw new DeclarationException($e->getMessage(), 0, $e);
        }
    }

    /**
     * The input schema, the parameter plan the handler closes over, and the named target.
     *
     * @param \ReflectionClass<object> $reflection
     *
     * @return array{0: array<string, mixed>|null, 1: list<array<string, mixed>>, 2: string|null}
     */
    private static function inputContract(\ReflectionClass $reflection, string $class): array
    {
        $constructor = $reflection->getConstructor();

        if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
            return [null, [], null];
        }

        $properties = [];
        $required = [];
        $plan = [];
        $namedTarget = null;

        foreach ($constructor->getParameters() as $parameter) {
            $name = $parameter->getName();
            [$spec, $enum] = self::specOf($parameter, $class);

            if ($parameter->isDefaultValueAvailable()) {
                $spec += self::defaultOf($parameter);
            } else {
                $required[] = $name;
            }

            if ($parameter->getAttributes(Target::class) !== []) {
                if ($namedTarget !== null) {
                    throw new DeclarationException(
                        "Operation {$class} marks two parameters with #[Target] ('{$namedTarget}' and "
                        . "'{$name}'). A named target is the ONE value the human must name; two of them "
                        . 'is not a stricter contract, it is an ambiguous one.'
                    );
                }
                $namedTarget = $name;
            }

            $properties[$name] = $spec;
            $plan[] = [
                'name' => $name,
                'enum' => $enum,
                'optional' => $parameter->isDefaultValueAvailable(),
            ];
        }

        $schema = ['type' => 'object'];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        $schema['properties'] = $properties;

        return [$schema, $plan, $namedTarget];
    }

    /**
     * One parameter's JSON-Schema spec, and the enum class behind it when there is one.
     *
     * The shapes emitted here are the ones the surfaces actually coerce ({@see
     * \Milpa\Console\SchemaCoercer}): a single string `type`, an optional `enum` list, an optional
     * `default`. A nullable parameter is emitted as its non-null type and shows its nullability by
     * being absent from `required` — a union type in `type` would be silently read back as 'string',
     * which is worse than saying less. Its `null` default is not emitted ({@see self::defaultOf()}).
     *
     * @return array{0: array<string, mixed>, 1: class-string|null}
     */
    private static function specOf(\ReflectionParameter $parameter, string $class): array
    {
        $type = $parameter->getType();
        $name = $parameter->getName();

        if (!$type instanceof \ReflectionNamedType) {
            throw new DeclarationException(
                "Operation {$class}: parameter \${$name} has no single type, so its schema cannot be "
                . 'derived. Emitting an open schema here would tell every surface that anything goes — '
                . 'give it one type, or take it out of the input contract.'
            );
        }

        $spec = [];
        $enum = null;
        $named = $type->getName();

        $spec['type'] = match ($named) {
            'string' => 'string',
            'int' => 'integer',
            'float' => 'number',
            'bool' => 'boolean',
            'array' => 'array',
            default => null,
        };

        if ($spec['type'] === null) {
            if (!enum_exists($named)) {
                throw new DeclarationException(
                    "Operation {$class}: parameter \${$name} is typed {$named}, which is not a scalar, "
                    . 'an array or an enum, so no schema describes it. Input crosses a wire — pass an '
                    . 'identifier the operation resolves, or inject the collaborator into run().'
                );
            }

            $cases = $named::cases();
            $backed = $cases !== [] && $cases[0] instanceof \BackedEnum;
            $spec['type'] = $backed && \is_int($cases[0]->value) ? 'integer' : 'string';
            $spec['enum'] = array_map(self::wireValue(...), $cases);
            $enum = $named;
        }

        $because = $parameter->getAttributes(Because::class);
        if ($because !== []) {
            $spec['description'] = $because[0]->newInstance()->purpose;
        }

        $spec = self::applyValidationAttributes($parameter, $class, $spec);

        return [$spec, $enum];
    }

    /**
     * The `default` of an optional parameter, or nothing when it is `null`.
     *
     * The type emitted beside it is the non-null one, so a `null` there would be a default its own schema refuses. Being
     * absent from `required` already says the input may be left out, and PHP applies the `null` when it is.
     *
     * @return array{default?: mixed}
     */
    private static function defaultOf(\ReflectionParameter $parameter): array
    {
        $default = $parameter->getDefaultValue();

        return $default === null ? [] : ['default' => $default instanceof \UnitEnum ? self::wireValue($default) : $default];
    }

    /** How an enum case crosses the wire: a backed one by its value, a pure one by its name. */
    private static function wireValue(\UnitEnum $case): string|int
    {
        return $case instanceof \BackedEnum ? $case->value : $case->name;
    }

    /**
     * Reads declarative validation attributes (`#[Length]`, `#[Range]`, `#[Pattern]`, `#[Format]`)
     * off a constructor parameter and emits the corresponding JSON-Schema constraints.
     *
     * @param array<string, mixed> $spec
     *
     * @return array<string, mixed>
     */
    private static function applyValidationAttributes(\ReflectionParameter $parameter, string $class, array $spec): array
    {
        $name = $parameter->getName();
        $type = $spec['type'] ?? null;

        $lengths = $parameter->getAttributes(Length::class);
        if ($lengths !== []) {
            if ($type !== 'string') {
                throw new DeclarationException(
                    "Operation {$class}: parameter \${$name} declares #[Length] on non-string type '{$type}'."
                );
            }
            $length = $lengths[0]->newInstance();
            if ($length->min !== null) {
                $spec['minLength'] = $length->min;
            }
            if ($length->max !== null) {
                $spec['maxLength'] = $length->max;
            }
        }

        $ranges = $parameter->getAttributes(Range::class);
        if ($ranges !== []) {
            if ($type !== 'integer' && $type !== 'number') {
                throw new DeclarationException(
                    "Operation {$class}: parameter \${$name} declares #[Range] on non-numeric type '{$type}'."
                );
            }
            $range = $ranges[0]->newInstance();
            if ($range->min !== null) {
                $spec['minimum'] = $range->min;
            }
            if ($range->max !== null) {
                $spec['maximum'] = $range->max;
            }
        }

        $patterns = $parameter->getAttributes(Pattern::class);
        if ($patterns !== []) {
            if ($type !== 'string') {
                throw new DeclarationException(
                    "Operation {$class}: parameter \${$name} declares #[Pattern] on non-string type '{$type}'."
                );
            }
            $spec['pattern'] = $patterns[0]->newInstance()->pattern;
        }

        $formats = $parameter->getAttributes(Format::class);
        if ($formats !== []) {
            if ($type !== 'string') {
                throw new DeclarationException(
                    "Operation {$class}: parameter \${$name} declares #[Format] on non-string type '{$type}'."
                );
            }
            $spec['format'] = $formats[0]->newInstance()->format;
        }

        return $spec;
    }

    /**
     * What `run()` needs, checked HERE so a missing collaborator is a declaration error, not a 500.
     *
     * @return list<class-string>
     */
    private static function collaborators(\ReflectionMethod $run, string $class, ?\Closure $resolve): array
    {
        $types = [];

        foreach ($run->getParameters() as $parameter) {
            $type = $parameter->getType();

            // WHO IS RUNNING IT is not a collaborator and not an input: it is the context the surface attributed
            // this call to, handed over per invocation. It must admit null, because a surface that attributes
            // nothing passes nothing — and the operation, not this class, decides what that means for it.
            // It is known however its name is written: PHP tells no case in it.
            if ($type instanceof \ReflectionNamedType && strcasecmp($type->getName(), InvocationContext::class) === 0) {
                if (!$type->allowsNull()) {
                    throw new DeclarationException(
                        "Operation {$class}: run() takes InvocationContext \${$parameter->getName()}, which must be nullable. "
                        . 'A surface that attributes nothing passes null; declare ?InvocationContext and answer for that case.'
                    );
                }
                $types[] = InvocationContext::class;

                continue;
            }

            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                throw new DeclarationException(
                    "Operation {$class}: run() takes \${$parameter->getName()}, which is not a collaborator. "
                    . 'The input contract is the CONSTRUCTOR; run() receives only the services this '
                    . 'operation works through.'
                );
            }

            $types[] = $type->getName();
        }

        $needed = array_values(array_filter($types, static fn (string $type): bool => $type !== InvocationContext::class));

        if ($needed !== [] && $resolve === null) {
            throw new DeclarationException(
                "Operation {$class}: run() needs " . implode(', ', $needed) . ' but no resolver was given '
                . 'to DeclaredOperation::from(). Pass one — a declaration whose collaborators cannot be '
                . 'found should fail at boot, not on the first request.'
            );
        }

        return $types;
    }

    /**
     * The name of each parameter of `run()`, in order, when the resolver is told it — or none, and then no two
     * collaborators may be of one type: the resolver would be asked the same question twice.
     *
     * @param list<class-string> $collaborators
     *
     * @return list<string>
     */
    private static function names(\ReflectionMethod $run, string $class, array $collaborators, ?\Closure $resolve): array
    {
        $names = array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), $run->getParameters());

        if ($resolve !== null && self::takesAName($resolve)) {
            return $names;
        }

        // `Ledger` and `ledger` are one type to PHP, so they are one question to the resolver.
        $sharing = [];
        foreach ($collaborators as $position => $type) {
            $sharing[strtolower($type)][$position] = '$' . $names[$position];
        }
        // The context is no collaborator: it is handed over, and nobody is asked for it.
        unset($sharing[strtolower(InvocationContext::class)]);

        foreach ($sharing as $parameters) {
            if (\count($parameters) > 1) {
                $type = $collaborators[array_key_first($parameters)];

                throw new DeclarationException(
                    "Operation {$class}: run() takes more than one {$type} (" . implode(', ', $parameters) . ') and the '
                    . 'resolver given to DeclaredOperation::from() is only told the type, so each would be handed '
                    . 'the same service. Pass one that is told the parameter too — '
                    . 'fn (string $type, string $parameter): object — and choose by its name.'
                );
            }
        }

        return [];
    }

    /**
     * Whether a resolver takes the name of the parameter beside its type.
     *
     * A second parameter that cannot hold a name is an option of its own — a container's `get()` handed over as it is —
     * and is left with its default, as it always was.
     */
    private static function takesAName(\Closure $resolve): bool
    {
        $resolver = new \ReflectionFunction($resolve);
        $takes = $resolver->getParameters();
        $second = $takes[1] ?? ($resolver->isVariadic() ? $takes[0] : null);

        if ($second === null) {
            return false;
        }

        $type = $second->getType();
        foreach ($type instanceof \ReflectionUnionType ? $type->getTypes() : [$type] as $branch) {
            // Asked of the type and not of how it reads: `string` may be a segment of a namespace.
            if ($branch === null || ($branch instanceof \ReflectionNamedType && $branch->isBuiltin() && \in_array($branch->getName(), ['string', 'mixed'], true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The output schema, read off `run()`'s return type when that type is a result object.
     *
     * `array` and `mixed` return `null` — the same «unspecified» every hand-written operation that
     * never wrote an output schema already returns. Nothing is invented from a shapeless return.
     *
     * @return array<string, mixed>|null
     */
    private static function outputContract(\ReflectionMethod $run): ?array
    {
        $type = $run->getReturnType();

        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin() || !class_exists($type->getName())) {
            return null;
        }

        $result = new \ReflectionClass($type->getName());
        $constructor = $result->getConstructor();

        if ($constructor === null) {
            return null;
        }

        $properties = [];
        foreach ($constructor->getParameters() as $parameter) {
            if (!$parameter->isPromoted()) {
                continue;
            }
            $parameterType = $parameter->getType();
            $properties[$parameter->getName()] = [
                'type' => $parameterType instanceof \ReflectionNamedType
                    ? match ($parameterType->getName()) {
                        'int' => 'integer',
                        'float' => 'number',
                        'bool' => 'boolean',
                        'array' => 'array',
                        default => 'string',
                    }
                    : 'string',
            ];
        }

        return $properties === [] ? null : ['type' => 'object', 'properties' => $properties];
    }

    /**
     * The handler every surface already calls: `($operation->handler)($input, $context): array`.
     *
     * The surfaces call every handler with `($input, $context, $authority)`; the context reaches `run()` when
     * it asks for `?InvocationContext`, and the authority never does — the policy authorizes, the operation
     * attributes.
     *
     * @param list<array<string, mixed>> $parameters
     * @param list<class-string>         $collaborators
     * @param list<string>               $names         what the resolver is told beside each type, or none
     */
    private static function handler(string $class, array $parameters, array $collaborators, array $names, ?\Closure $resolve): \Closure
    {
        return static function (array $input, ?InvocationContext $context = null) use ($class, $parameters, $collaborators, $names, $resolve): array {
            $arguments = [];

            foreach ($parameters as $parameter) {
                $name = $parameter['name'];

                if (!\array_key_exists($name, $input)) {
                    if ($parameter['optional']) {
                        continue;
                    }

                    throw new DeclarationException("Operation {$class}: missing required input '{$name}'.");
                }

                $value = $input[$name];
                $enum = $parameter['enum'];

                if ($enum !== null && !$value instanceof $enum) {
                    // The surfaces validate enum membership before the handler is reached; a caller
                    // that bypassed them still does not get to invent a case.
                    $case = is_a($enum, \BackedEnum::class, true)
                        ? $enum::tryFrom($value)
                        : (\defined("{$enum}::{$value}") ? \constant("{$enum}::{$value}") : null);

                    if ($case === null) {
                        throw new DeclarationException(
                            "Operation {$class}: '{$name}' is not one of " . $enum . "'s cases."
                        );
                    }

                    $value = $case;
                }

                $arguments[$name] = $value;
            }

            $instance = new $class(...$arguments);

            $services = [];
            foreach ($collaborators as $position => $type) {
                if ($type === InvocationContext::class) {
                    $services[] = $context;

                    continue;
                }
                /** @var \Closure $resolve */
                $services[] = $names === [] ? $resolve($type) : $resolve($type, $names[$position]);
            }

            $result = $instance->run(...$services);

            if (\is_array($result)) {
                return $result;
            }

            return \is_object($result) ? get_object_vars($result) : [];
        };
    }

    /**
     * The first instance of an attribute on a class, or null.
     *
     * @param \ReflectionClass<object> $reflection
     */
    private static function attribute(\ReflectionClass $reflection, string $attribute): ?object
    {
        $found = $reflection->getAttributes($attribute);

        return $found === [] ? null : $found[0]->newInstance();
    }
}
