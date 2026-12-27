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

namespace Milpa\Command;

use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Effect\Mutation;

/**
 * The atom: one operation defined once — schema of inputs + handler + metadata — that the family
 * projects to N surfaces (CLI, MCP, HTTP, web, TUI). A `SurfaceProjector` turns this into each
 * surface's native shape; the operation is written once and surfaced wherever it is enabled.
 *
 * `readonly` (not `final`) so that the deprecated `Milpa\Runtime\CommandDefinition` can remain a
 * subclass during the transition — a readonly class may only be extended by a readonly class.
 */
readonly class Operation
{
    /**
     * @param callable|array{0: class-string, 1: string} $handler      A plain PHP callable, or a
     *                                                                 `[class-string, method]` pair a host resolves through DI. Typed
     *                                                                 `mixed` because PHP forbids the native `callable` type on a property.
     *                                                                 Called with the coerced `array<string,mixed> $input`; returns domain data.
     * @param array<string, mixed>|null                  $inputSchema  JSON-Schema-shaped input definition; null = no typed inputs.
     * @param list<string>                               $scopes       Auth scopes enforced by a policy gate on surfaces that have
     *                                                                 one wired — MCP via tool-runtime's PolicyGate, and HTTP via
     *                                                                 the HttpProjector's scope gate: a non-empty `$scopes` makes
     *                                                                 the projector attach a per-route RequireScope middleware and
     *                                                                 build the `ToolContext::web()` the same PolicyGate reads, so
     *                                                                 HTTP now enforces scopes instead of ignoring them.
     * @param array<string, mixed>|null                  $outputSchema JSON-Schema-shaped output definition.
     * @param string|null                                $path         HTTP path; declared here, or (null) derived from `$name`.
     * @param list<string>|null                          $surfaces     Surfaces this operation opts into; null = all.
     * @param string|null                                $permission   The semantic permission key (`{namespace}.{resource}:{action}`) a
     *                                                                 permission-aware surface enforces; mutually exclusive with `$scopes`.
     */
    public function __construct(
        public string $name,
        public string $description,
        public mixed $handler,
        public ?array $inputSchema = null,
        public bool $mutating = false,
        public bool $requiresConfirmation = false,
        public array $scopes = [],
        public ?array $outputSchema = null,
        public ?string $version = null,
        public ?string $path = null,
        public ?array $surfaces = null,
        public ?string $permission = null,
        /**
         * El argumento cuyo valor debe venir NOMBRADO por el humano en la petición, o `null` si esta
         * operación no lo exige.
         *
         * Es el contrato de intención de ADR-0044: la duda no la detecta un modelo, la declara la
         * operación. Q-P19-K midió el costo de que nadie la declarara — ante «quita el plugin viejo»,
         * tres corridas mataron un plugin, tres otro, diez ninguno, y ningún hecho dice por qué. Con
         * esto declarado, un objetivo que la petición no nombra no se ejecuta: se pregunta, con la
         * operación y los argumentos en la pregunta.
         *
         * Quién lo hace valer no es esta clase: es el piso de la sesión, que ya es la autoridad
         * no-persuadible y la única que ve los argumentos concretos. Declarar sin ese piso no hace
         * nada — a propósito: un contrato es una exigencia, no una conducta.
         */
        public ?string $namedTarget = null,
        /**
         * What this operation can do AT WORST — the ceiling, declared by the operation itself.
         *
         * `null` means unclassified, and unclassified is NOT «harmless». Under GOV-05 an operation
         * that never declared its effects carries the ceiling of every dimension: unknown mutation,
         * unknown externality, unknown reversibility, unknown authority. That is deliberately
         * unusable for anything sensitive, and the pressure it creates is the point — the way out is
         * to classify, never to invent a permissive default (GOV-13).
         *
         * It does not replace `$mutating`, which eight consumers across four packages already read.
         * It REFINES it: `mutating` says whether, this says what kind, how far it reaches, whether
         * it can be taken back, and whose authority it spends. The two cannot contradict each other,
         * because the contradiction is refused below at construction rather than resolved by
         * whichever consumer happens to read first.
         */
        public ?EffectProfile $effects = null,
        /**
         * What must hold BEFORE this operation can run — each one a condition the handler actually
         * enforces with a refusal that names it.
         *
         * The declaration is additive metadata; the ENFORCEMENT stays where it always was, in the
         * handler. The contract this list creates is for the declaring package's tests: for every
         * condition here, a test violates it and asserts the handler refuses naming it. Declaring
         * what is not enforced must be red, or this list is prose wearing a type.
         *
         * @var list<DeclaredCondition>
         */
        public array $preconditions = [],
        /**
         * What must hold AFTER a successful run — each one a condition a verifier proves.
         *
         * Same discipline as {@see self::$preconditions}, aimed the other way: the names here must
         * come from the SAME source the postcondition verifier emits from, so the declaration and
         * the report cannot drift apart — one authority, cited twice.
         *
         * @var list<DeclaredCondition>
         */
        public array $postconditions = [],
        /**
         * What this operation PRODUCES when it succeeds, as plain names a caller can look for —
         * files by kind, a report, a signed document. Empty means it produces nothing it wants
         * found afterwards.
         *
         * @var list<string>
         */
        public array $artifacts = [],
        /**
         * What PROVES this operation ran — e.g. «the postcondition report in the result; the
         * session's recorded facts» — or `null` when the operation names no evidence. It answers
         * «did it?» with something observable, so the answer is read, never invented.
         */
        public ?string $observableEvidence = null,
        /**
         * Whether {@see $namedTarget} names an entity this operation CREATES, rather than one it
         * selects among what already exists (greenhouse decisions/0187, D-04/D-05).
         *
         * The two are not the same question, and only one is a human's. WHICH class realises the plan
         * — `implement TareaService` materialising the component the objective implies — is the
         * MODEL's interpretive domain: product→human, interpretation→model. WHICH existing plugin to
         * disable, or note to delete, is target SELECTION and stays a decision the human's ask must
         * name. So an operation that MATERIALISES its named target opts out of the «you did not name
         * it» intent question for a non-grave call; one that SELECTS an existing target does not.
         *
         * Defaults to `false` — fail-closed: an operation says «I create this» explicitly, or the gate
         * keeps asking. A grave (privileged/destructive/egress) op still names its target regardless
         * ({@see \Milpa\AppRuntime\Agent\IntentAdmissibility} NEVER tier), so this only ever relaxes
         * the reversible, WriteAsUser, model-domain case.
         */
        public bool $createsNamedTarget = false,
        /**
         * The sequence a call of this operation continues, derived from its arguments — or `null`
         * when this operation continues nothing (greenhouse decisions/0458, 0500).
         *
         * A long task is one sequence and many invocations: a paused recipe resumed after each
         * answer, an agent session driven leg by leg. Only the FIRST call has to carry a signature;
         * the ones after it cite the receipt that signature left in the sequence. For the door to
         * know which receipt a call may cite, the operation has to say which sequence the call
         * belongs to — and only the operation knows how its arguments name one.
         *
         * Declaring it changes nothing on its own. The terminal door reads it, looks for a standing
         * receipt of THAT sequence, and re-verifies it before anything runs; with no receipt, the
         * call is judged exactly as before.
         *
         * @var (\Closure(array<string, mixed>): ?string)|null
         */
        public ?\Closure $continues = null,
        /**
         * The OTHER operations whose standing receipt a call of this one may cite, in the same sequence —
         * empty when it cites only a receipt its own operation signed (greenhouse decisions/0526 §2).
         *
         * A receipt names the operation it signed, and the door refuses a citation by any other: a
         * signature on `agent` consented to driving a session, not to whatever else touches it. Some
         * calls are PART of what the signed one opened — answering the question a signed leg asked
         * is — and only the operation that answers can say so. What it names here widens nothing
         * else: the citation is still re-verified, bound to the SAME sequence (this operation's
         * {@see self::$continues} applied to the arguments the receipt signed), and judged against
         * who the signer is today.
         *
         * Requires {@see self::$continues}: a receipt with no sequence to bind to would be a key
         * that opens every sequence the named operation ever signed.
         *
         * @var list<string>
         */
        public array $citesReceiptsOf = [],
        /**
         * Whether this operation AMENDS the entity {@see $namedTarget} names — changes, in place, one that
         * exists — so that a session's own record can say where that entity came from (greenhouse decisions/0596).
         *
         * {@see $createsNamedTarget} drew the intent contract's line by the verb: `implement` materialises and is
         * not asked, `edit` selects what exists and is. The record drew it elsewhere. Of 34 times a house asked a
         * person to confirm an `edit`, 28 were about a class that same session had brought into the house a moment
         * before: nothing the person already had was being selected. Correcting what one has just materialised is
         * still materialising — the model's interpretive domain; touching what was already there is selecting, and
         * stays the human's.
         *
         * So the target of an operation that declares this is NAMED when the session's record says where it came
         * from: the session brought it into the house and it is still what the session left, or the call repairs a
         * proposal of that same session. Who decides that is not this class: it is the session's floor, reading
         * facts, with no model in the circuit. What the record does not say keeps being asked.
         *
         * Defaults to `false` — fail-closed. The declaration speaks of a target, so it needs one; and an operation
         * cannot both create its target and amend one that exists. Both are refused at declaration.
         */
        public bool $amendsNamedTarget = false,
        /**
         * WHAT a call of this operation acts on, as the digest of its content, derived from the call's
         * arguments — or `null` when this operation does not say (greenhouse decisions/0615).
         *
         * A condition measured on one candidate says nothing about another, and «the same candidate» cannot
         * be a name, a path or a moment: a file is rewritten under its name, and a measurement taken after
         * the act legalizes nothing. So the operation that measures and the operation that acts each declare
         * how their arguments lead to the bytes they touch, and a host joins the two by that digest — by
         * content, never by clock. The value is derived FROM THE BYTES (the sha256 of the candidate's
         * archive, the id of a commit); it never arrives as an argument, because a digest the caller hands
         * in is a statement, not a reading.
         *
         * Declaring it changes nothing on its own. A host that judges a standing grant reads it through
         * {@see self::actsOnDigest()}; an operation that declares none answers `null` there, and not being
         * able to look is not having looked: no grant applies to a call that cannot say what it touches.
         *
         * LAST on purpose, like every field added to this constructor: positional callers keep working.
         *
         * @var (\Closure(array<string, mixed>): ?string)|null
         */
        public ?\Closure $actsOn = null,
        /**
         * Explicit HTTP verb (`GET`, `POST`, `PUT`, `PATCH`, or `DELETE`) for HTTP projection, or
         * `null` to derive the default from `$mutating` (`POST` when mutating, `GET` otherwise).
         *
         * Mutating operations may never declare `GET`. Kept last so positional callers remain
         * source-compatible.
         */
        public ?string $httpMethod = null,
    ) {
        if ($this->httpMethod !== null) {
            $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
            if (! \in_array($this->httpMethod, $allowedMethods, true)) {
                throw new \InvalidArgumentException(
                    "Operation '{$this->name}' declares invalid httpMethod '{$this->httpMethod}'. "
                    . 'Use one of: ' . implode(', ', $allowedMethods) . '.'
                );
            }
            if ($this->mutating && $this->httpMethod === 'GET') {
                throw new \InvalidArgumentException(
                    "Operation '{$this->name}' declares mutating: true with httpMethod 'GET'. "
                    . 'HTTP GET is safe and must not mutate state; use POST, PUT, PATCH, or DELETE.'
                );
            }
        }
        if ($this->amendsNamedTarget && $this->namedTarget === null) {
            throw new \InvalidArgumentException(
                "Operation '{$this->name}' declares that it amends its named target and names none. The declaration "
                . 'speaks of a target: declare namedTarget, or drop it.'
            );
        }
        if ($this->amendsNamedTarget && $this->createsNamedTarget) {
            throw new \InvalidArgumentException(
                "Operation '{$this->name}' declares that it creates its named target AND that it amends it. One that "
                . 'creates its target is never asked about it; one that amends an existing target is asked unless the '
                . "session's record says where the target came from. Declare the one this operation does."
            );
        }
        if ($this->citesReceiptsOf !== [] && $this->continues === null) {
            throw new \InvalidArgumentException(
                "Operation '{$this->name}' names receipts it may cite (" . implode(', ', $this->citesReceiptsOf) . ') '
                . 'but declares no sequence (continues). A citation binds to a sequence; without one it '
                . 'would open every sequence those operations ever signed.'
            );
        }
        foreach ($this->citesReceiptsOf as $cited) {
            if (trim($cited) === '') {
                throw new \InvalidArgumentException(
                    "Operation '{$this->name}' names a blank operation among the receipts it may cite. Name each one."
                );
            }
        }

        // A SECOND SOURCE OF TRUTH IS REFUSED AT DECLARATION, not reconciled at read time.
        //
        // `mutating: true` with `Mutation::None` is not a state anyone should have to resolve later;
        // it is a statement that contradicts itself, and every consumer that reads one of the two
        // fields would get a different answer depending on which one it happens to read. This
        // repository has caught that exact shape four times in a week, always through the consumer
        // that read the stale one.
        if ($this->mutating && $this->effects?->mutation === Mutation::None) {
            throw new \InvalidArgumentException(
                "Operation '{$this->name}' declares mutating: true and an effect profile with "
                . 'mutation: none. One of the two is wrong, and no consumer can be asked to guess '
                . 'which — declare the mutation this operation actually performs.'
            );
        }

        if ($this->scopes !== [] && $this->permission !== null) {
            throw new \InvalidArgumentException(
                "Operation '{$this->name}' declares BOTH scopes and a permission. In this release an "
                . 'operation is typed by scope XOR permission — declare one, not both. Composition '
                . '(allOf/anyOf) is a deliberate future move, not an implicit "both must pass".'
            );
        }
    }

    /**
     * The effect ceiling of this operation — never `null`.
     *
     * An operation that declared nothing gets `unclassified()`, which is every dimension at its
     * maximum. Callers therefore never have to write `?? something-safe`, and cannot accidentally
     * write `?? readOnly()` — which is precisely the permissive default GOV-13 forbids and the shape
     * a tired reviewer would wave through.
     */
    public function effectCeiling(): EffectProfile
    {
        return $this->effects ?? EffectProfile::unclassified();
    }

    /**
     * The ceiling THIS CALL carries, with the handler that is about to run named.
     *
     * The operation is the only place holding both the handler and its declared effects, so it is
     * the only honest place to join them: a caller computing the digest itself would either hand out
     * descents nobody watched or refuse ones that were earned.
     *
     * The policy and the facts travel when the caller has them (greenhouse decisions/0054): the
     * authority axis is judged live by its own producer, and a caller with nothing to offer simply
     * gets no authority descent — fail-closed, not an error.
     *
     * The digest is computed only when a descent is declared (greenhouse decisions/0675): it exists to be compared with a
     * certificate, and reading the source of the handler on every call to compare it with nothing buys nobody anything.
     *
     * @param array<string, mixed> $arguments
     */
    public function ceilingForCall(array $arguments, ?Effect\AuthorityPolicy $policy = null, ?Effect\ContextFacts $facts = null): EffectProfile
    {
        $ceiling = $this->effectCeiling();
        $handler = $ceiling->descents === [] ? null : $this->handlerDigest();

        return $ceiling->forCall($arguments, new Effect\CallSubject($this->name, $handler, $policy, $facts));
    }

    /**
     * The digest of the handler body, which is what a descent certificate is bound to.
     *
     * ITS LIMIT IS PART OF THE CONTRACT, not an oversight: this hashes the CODE OF THE HANDLER ITSELF.
     * A handler that delegates changes behaviour without changing this digest, so a certificate stays
     * valid across a change it never watched. Saying so is half the value — greenhouse
     * decisions/0050 `F-3` exists to be paid, and hiding it would turn currency into a promise.
     *
     * `null` when the handler cannot be read, and `null` buys nothing: a descent whose certificate
     * cannot be compared does not lower anything.
     */
    public function handlerDigest(): ?string
    {
        if (! \is_callable($this->handler)) {
            return null;
        }

        return self::bodyDigest(\Closure::fromCallable($this->handler));
    }

    /**
     * The digest of the content this call acts on, or `null` when this operation cannot say.
     *
     * Asked of the SAME declaration for the call that measures and for the call that acts, so the two
     * meet only when both answers agree. `null` covers every way of not knowing — no declaration, a
     * declaration that answered nothing for these arguments, one that threw because the candidate is
     * not there — and all of them mean the same to a judge: nothing can be bound to this call.
     *
     * @param array<string, mixed> $arguments
     */
    public function actsOnDigest(array $arguments): ?string
    {
        if ($this->actsOn === null) {
            return null;
        }

        try {
            $digest = ($this->actsOn)($arguments);
        } catch (\Throwable) {
            return null;
        }

        return \is_string($digest) && trim($digest) !== '' ? trim($digest) : null;
    }

    /**
     * What makes this operation the INSTRUMENT it is today: its identity, its inputs, its declared
     * effects, the body of its handler and the body of what says what it acts on — in one digest
     * (greenhouse decisions/0615).
     *
     * A condition receipt pins it. A guard that did not see, hardened afterwards, is another
     * instrument: what the old one measured green says nothing about what the new one would find, so a
     * receipt taken by a different digest does not count. It carries the limit {@see self::handlerDigest()}
     * declares — a handler that delegates changes behaviour without changing this — and says so rather
     * than hide it.
     *
     * `null` when either body cannot be read, or when the operation does not say what it acts on: an
     * instrument that cannot be pinned, or that measures nothing in particular, yields no receipt worth
     * keeping.
     */
    public function instrumentDigest(): ?string
    {
        $handler = $this->handlerDigest();
        $subject = $this->actsOn === null ? null : self::bodyDigest($this->actsOn);
        if ($handler === null || $subject === null) {
            return null;
        }

        $effects = $this->effectCeiling();
        $scopes = $this->scopes;
        sort($scopes, \SORT_STRING);

        return 'sha256:' . hash('sha256', Standing\Canonical::json([
            'acts_on' => $subject,
            'effects' => [
                'authority' => $effects->authority->value,
                'externality' => $effects->externality->value,
                'mutation' => $effects->mutation->value,
                'reversibility' => $effects->reversibility->value,
                'subject' => $effects->subject->value,
            ],
            'handler' => $handler,
            ...($this->httpMethod !== null ? ['http_method' => $this->httpMethod] : []),
            'inputs' => $this->inputSchema,
            'mutating' => $this->mutating,
            'operation' => (new Consent\OperationId($this->name))->canonical,
            'permission' => $this->permission,
            'scopes' => $scopes,
        ]));
    }

    /** The digest of a closure's source lines, or `null` when they cannot be read. */
    private static function bodyDigest(\Closure $closure): ?string
    {
        $reflection = new \ReflectionFunction($closure);
        $file = $reflection->getFileName();
        $lines = $file === false ? false : file($file);
        if ($lines === false) {
            return null;
        }

        $body = \array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1);

        return 'sha256:' . hash('sha256', implode('', $body));
    }

    /**
     * Whether this operation is projected to the given surface. `null` $surfaces means every
     * surface; a list is an explicit opt-in.
     */
    public function supportsSurface(string $surface): bool
    {
        return $this->surfaces === null || \in_array($surface, $this->surfaces, true);
    }

    /**
     * The sequence these arguments continue, or null when this operation declares none.
     *
     * Asked of the SAME declaration for the call about to run and for the arguments a receipt
     * signed, so a receipt binds to a sequence only when both answers agree. A blank id is no
     * sequence: an empty string would let every unnamed call cite the same receipt.
     *
     * @param array<string, mixed> $arguments
     */
    public function sequenceFor(array $arguments): ?string
    {
        if ($this->continues === null) {
            return null;
        }
        $sequence = ($this->continues)($arguments);

        return \is_string($sequence) && trim($sequence) !== '' ? trim($sequence) : null;
    }

    /**
     * Whether a call of this operation may cite a standing receipt that `$operation` signed: its own, or one it
     * names in {@see self::$citesReceiptsOf}. The sequence binding is the door's to check, not this answer's.
     */
    public function mayCiteReceiptOf(string $operation): bool
    {
        return $operation === $this->name || \in_array($operation, $this->citesReceiptsOf, true);
    }
}
