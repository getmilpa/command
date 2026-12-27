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

namespace Milpa\Command\Tests\Effect\Fixtures;

/** PHP files that live in memory and count how many times somebody opens them. */
final class CountedSource
{
    private const string SCHEME = 'counted';

    public static int $opened = 0;

    /** @var array<string, string> */
    private static array $files = [];

    /** @var resource|null set by PHP */
    public $context;

    private string $content = '';

    private int $position = 0;

    public static function register(): void
    {
        self::$opened = 0;
        self::$files = [];
        stream_wrapper_register(self::SCHEME, self::class);
    }

    public static function unregister(): void
    {
        stream_wrapper_unregister(self::SCHEME);
    }

    /** Include a file with this source and give back the closure it returns. */
    public static function load(string $source): \Closure
    {
        $path = self::SCHEME . '://handler-' . \count(self::$files) . '.php';
        self::$files[$path] = $source;
        $handler = include $path;

        return $handler instanceof \Closure ? $handler : throw new \LogicException('the source has to return a closure');
    }

    /** Change the file of a closure that is already loaded. */
    public static function rewrite(\Closure $handler, string $source): void
    {
        self::$files[(string) (new \ReflectionFunction($handler))->getFileName()] = $source;
    }

    public function stream_open(string $path): bool
    {
        if (!isset(self::$files[$path])) {
            return false;
        }
        ++self::$opened;
        $this->content = self::$files[$path];

        return true;
    }

    public function stream_read(int $count): string
    {
        $read = substr($this->content, $this->position, $count);
        $this->position += \strlen($read);

        return $read;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen($this->content);
    }

    /** @return array<string, int> */
    public function stream_stat(): array
    {
        return ['size' => \strlen($this->content)];
    }

    public function stream_set_option(): bool
    {
        return false;
    }
}
