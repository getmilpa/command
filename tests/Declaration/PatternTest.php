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

use Milpa\Command\Declaration\Pattern;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Pattern::class)]
final class PatternTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function validRawPatterns(): iterable
    {
        yield 'iso window without delimiters' => ['\A\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?Z?\z', '2026-12-24T10:00:00Z'];
        yield 'date with slash' => ['^\d{2}/\d{2}$', '12/24'];
        yield 'anchored path' => ['^/api/v1/users$', '/api/v1/users'];
        yield 'unanchored path substring' => ['/api/v1/', 'https://example.invalid/api/v1/items'];
        yield 'unanchored path ending in flag letter' => ['/api/v1/i', '/api/v1/i'];
        yield 'escaped slash inside raw pattern' => ['^a\/b$', 'a/b'];
        yield 'unicode letters' => ['^[\p{L}]+$', 'café'];
        yield 'literal hash markers without anchors' => ['#tag#', '#tag#'];
    }

    #[DataProvider('validRawPatterns')]
    public function testAcceptsRawJsonSchemaPatternsAndDelimitersPreserveEscapes(string $raw, string $sample): void
    {
        $pattern = new Pattern($raw);
        self::assertSame($raw, $pattern->pattern);
        self::assertFalse(Pattern::isPcreDelimited($raw));
        self::assertSame(1, preg_match(Pattern::delimit($raw), $sample));
    }

    /** @return iterable<string, array{string}> */
    public static function delimitedPcrePatterns(): iterable
    {
        yield 'slash with \\A and \\z anchors (1321 R4)' => ['/\A\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?Z?\z/'];
        yield 'slash with ^ and $ anchors' => ['/^[a-z0-9-]+$/'];
        yield 'slash with trailing flags' => ['/[a-z]+/i'];
        yield 'slash with escaped interior slash' => ['/foo\/bar/'];
        yield 'tilde with anchors' => ['~^\d{4}-\d{2}-\d{2}$~'];
        yield 'hash with anchors and flag' => ['#^[a-z]+$#u'];
    }

    #[DataProvider('delimitedPcrePatterns')]
    public function testRejectsPcreDelimitedPatternsFailClosed(string $delimited): void
    {
        self::assertTrue(Pattern::isPcreDelimited($delimited));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('without PCRE delimiters');
        new Pattern($delimited);
    }

    public function testRejectsEmptyAndSyntacticallyInvalidPatterns(): void
    {
        try {
            new Pattern('');
            self::fail('Expected empty pattern to throw.');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString('non-empty', $error->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid regular expression');
        new Pattern('[unterminated');
    }
}
