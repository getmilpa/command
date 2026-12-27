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

namespace Milpa\Command\Tests\Effect;

use Milpa\Command\Effect\Authority;
use Milpa\Command\Effect\AuthorityClaim;
use Milpa\Command\Effect\AuthorityPolicy;
use Milpa\Command\Effect\CallSubject;
use Milpa\Command\Effect\ContextFacts;
use Milpa\Command\Effect\DeclaredAuthorityPolicy;
use Milpa\Command\Effect\Descent;
use Milpa\Command\Effect\DescentCertificate;
use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Effect\Externality;
use Milpa\Command\Effect\Mutation;
use Milpa\Command\Effect\Reversibility;
use Milpa\Command\Effect\Subject;
use Milpa\Command\Operation;
use Milpa\Command\Tests\Effect\Fixtures\CountedSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only a descent compares the digest of the handler, so only an operation that declares one pays for reading it
 * (greenhouse decisions/0675).
 *
 * The handlers here live behind {@see CountedSource}, which counts every time their source is opened: what is asserted
 * is the reading itself, not the time it takes.
 */
final class OnlyADescentReadsTheHandlerTest extends TestCase
{
    private const string BODY = '<?php return static fn (array $input): string => "the rehearsal prints and returns";';

    private const string OTHER_BODY = '<?php return static fn (array $input): string => "the rehearsal installs for real";';

    private string $public = '';

    private string $secret = '';

    protected function setUp(): void
    {
        CountedSource::register();
        $pair = sodium_crypto_sign_keypair();
        $this->public = base64_encode(sodium_crypto_sign_publickey($pair));
        $this->secret = sodium_crypto_sign_secretkey($pair);
    }

    protected function tearDown(): void
    {
        CountedSource::unregister();
    }

    /** @return iterable<string, array{bool, EffectProfile|null}> */
    public static function operationsWithoutADescent(): iterable
    {
        yield 'a read' => [false, EffectProfile::readOnly()];
        yield 'a read that declares no effects' => [false, null];
        yield 'a change that declares no effects' => [true, null];
        yield 'a change that demands consent' => [true, self::installs()];
        yield 'a change that escalates' => [true, new EffectProfile(Mutation::Persistent, Externality::SamePrincipal, Reversibility::ManualRecovery, Authority::WriteAsUser, ['target'], Subject::Data)];
    }

    /** The control goes last: the same operation, asked for the digest itself, does open the source. */
    #[DataProvider('operationsWithoutADescent')]
    public function testWithoutADescentTheSourceIsNeverOpenedAndTheCeilingIsTheDeclaredOne(bool $mutating, ?EffectProfile $effects): void
    {
        $handler = CountedSource::load(self::BODY);
        $operation = new Operation('capabilities:enable', 'installs a capability', $handler, mutating: $mutating, effects: $effects);
        $facts = new ContextFacts(principal: 'rod', scopes: ['capabilities:write'], verified: true);
        $policy = new DeclaredAuthorityPolicy('table', ['capabilities:enable' => ['scopes' => ['capabilities:write'], 'authority' => Authority::Read]]);
        $opened = CountedSource::$opened;

        $answers = [];
        foreach ([[], ['dry_run' => true], ['dry_run' => false], ['target' => 'x']] as $arguments) {
            $answers[] = [$arguments, null, null, $operation->ceilingForCall($arguments)];
            $answers[] = [$arguments, $policy, $facts, $operation->ceilingForCall($arguments, $policy, $facts)];
        }
        self::assertSame($opened, CountedSource::$opened, 'no answer needed the source of the handler');

        $digest = $operation->handlerDigest();
        self::assertIsString($digest);
        self::assertSame($opened + 1, CountedSource::$opened, 'control: the count does see a reading');
        foreach ($answers as [$arguments, $by, $who, $ceiling]) {
            self::assertEquals($operation->effectCeiling(), $ceiling);
            self::assertEquals($operation->effectCeiling()->forCall($arguments, new CallSubject($operation->name, $digest, $by, $who)), $ceiling, 'what the digest would have bought');
        }
    }

    /** What demands consent keeps demanding it: nothing here lowered the two axes it is read from. */
    public function testAChangeThatDemandsConsentStillDoes(): void
    {
        $operation = new Operation('capabilities:enable', 'installs a capability', CountedSource::load(self::BODY), mutating: true, requiresConfirmation: true, effects: self::installs());

        $ceiling = $operation->ceilingForCall(['dry_run' => true]);

        self::assertSame([Subject::Executable, Authority::Privileged, Mutation::Persistent], [$ceiling->subject, $ceiling->authority, $ceiling->mutation]);
        self::assertTrue($operation->requiresConfirmation);
    }

    /** A valid certificate over this very body lowers the ceiling, and that is worth one reading per call. */
    public function testACertifiedDescentStillReadsTheHandlerAndLowersTheCeiling(): void
    {
        $handler = CountedSource::load(self::BODY);
        $operation = $this->certified($handler, $handler);
        $opened = CountedSource::$opened;

        self::assertEquals(self::rehearses(), $this->ceiling($operation, ['dry_run' => true]));
        self::assertSame($opened + 1, CountedSource::$opened);
    }

    /** The policy of a descent is told which handler runs, as before. */
    public function testThePolicyOfADescentIsGivenTheDigest(): void
    {
        $policy = new class () implements AuthorityPolicy {
            /** @var list<string|null> */
            public array $digests = [];

            public function judge(ContextFacts $facts, CallSubject $subject): ?AuthorityClaim
            {
                $this->digests[] = $subject->handlerDigest;

                return null;
            }

            public function digest(): string
            {
                return 'sha256:spy';
            }
        };
        $handler = CountedSource::load(self::BODY);
        $operation = $this->certified($handler, $handler);

        $operation->ceilingForCall(['dry_run' => true], $policy, new ContextFacts(principal: 'rod', verified: true));

        self::assertSame([$operation->handlerDigest()], $policy->digests);
    }

    /** Same operation, same certificate, and the file of the handler changed underneath after it was signed. */
    public function testABodyThatChangedAfterItsCertificateKeepsTheCeiling(): void
    {
        $handler = CountedSource::load(self::BODY);
        $operation = $this->certified($handler, $handler);
        self::assertEquals(self::rehearses(), $this->ceiling($operation, ['dry_run' => true]), 'control: before the change it holds');

        CountedSource::rewrite($handler, self::OTHER_BODY);

        self::assertEquals($operation->effectCeiling(), $this->ceiling($operation, ['dry_run' => true]));
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function whatLowersNothing(): iterable
    {
        yield 'no certificate' => ['none', ['dry_run' => true]];
        yield 'a certificate nobody signed' => ['unsigned', ['dry_run' => true]];
        yield 'a certificate of another predicate' => ['other predicate', ['dry_run' => true]];
        yield 'a certificate of another operation' => ['other operation', ['dry_run' => true]];
        yield 'a certificate that names no handler' => ['no handler', ['dry_run' => true]];
        yield 'the argument says no' => ['valid', ['dry_run' => false]];
        yield 'the argument is text' => ['valid', ['dry_run' => 'true']];
        yield 'the argument is absent' => ['valid', []];
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('whatLowersNothing')]
    public function testWithoutAValidCertificateForThisCallTheCeilingStays(string $certificate, array $arguments): void
    {
        $handler = CountedSource::load(self::BODY);
        $operation = $this->certified($handler, $handler, $certificate);

        self::assertEquals($operation->effectCeiling(), $this->ceiling($operation, $arguments));
    }

    /** @param array<string, mixed> $arguments */
    private function ceiling(Operation $operation, array $arguments): EffectProfile
    {
        return $operation->ceilingForCall(
            $arguments,
            new DeclaredAuthorityPolicy('table', ['capabilities:enable' => ['scopes' => [], 'authority' => Authority::Read]]),
            new ContextFacts(principal: 'rod', verified: true),
        );
    }

    private static function installs(Descent ...$descents): EffectProfile
    {
        return new EffectProfile(Mutation::Persistent, Externality::ThirdParty, Reversibility::Compensatable, Authority::Privileged, [], Subject::Executable, null, array_values($descents));
    }

    private static function rehearses(): EffectProfile
    {
        return new EffectProfile(Mutation::None, Externality::None, Reversibility::NotApplicable, Authority::Read, [], Subject::None);
    }

    private function certified(\Closure $handler, \Closure $watched, string $certificate = 'valid'): Operation
    {
        $earned = new DescentCertificate(
            verifier: 'verify-descent',
            operation: $certificate === 'other operation' ? 'capabilities:refresh' : 'capabilities:enable',
            predicate: ['dry_run' => $certificate !== 'other predicate'],
            covers: ['mutation', 'externality', 'reversibility', 'subject'],
            to: self::rehearses(),
            handlerSha256: $certificate === 'no handler' ? null : (new Operation('capabilities:enable', 'watched', $watched))->handlerDigest(),
            verifierPublicKey: $this->public,
        );

        return new Operation('capabilities:enable', 'installs a capability', $handler, mutating: true, effects: self::installs(new Descent(
            argument: 'dry_run',
            whenValue: true,
            to: self::rehearses(),
            because: 'the handler prints the command it would run and returns before running it',
            certificate: match ($certificate) {
                'none' => null,
                'unsigned' => $earned,
                default => $earned->signedWith($this->secret),
            },
        )));
    }
}
