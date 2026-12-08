<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid\Internal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Uuid\Internal\Pattern;
use Ramsey\Test\Identifier\TestCase;

use function array_keys;
use function dechex;
use function preg_match;
use function sprintf;
use function str_replace;
use function strtoupper;

class PatternTest extends TestCase
{
    public function testThereIsOnePatternForEachVersion(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_keys(Pattern::RFC_STRING));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_keys(Pattern::RFC_HEXADECIMAL));
    }

    #[DataProvider('versionAndVariantProvider')]
    public function testMatchesOnlyItsOwnVersionOfTheRfcVariant(int $version, string $variant, bool $isRfc): void
    {
        $string = sprintf('01234567-89ab-%scde-%sf01-23456789abcd', dechex($version), $variant);
        $hexadecimal = str_replace('-', '', $string);

        foreach (Pattern::RFC_STRING as $patternVersion => $pattern) {
            $expected = (int) ($isRfc && $patternVersion === $version);

            $this->assertSame($expected, preg_match($pattern, $string));
            $this->assertSame($expected, preg_match($pattern, strtoupper($string)));
            $this->assertSame(0, preg_match($pattern, $hexadecimal));
        }

        foreach (Pattern::RFC_HEXADECIMAL as $patternVersion => $pattern) {
            $expected = (int) ($isRfc && $patternVersion === $version);

            $this->assertSame($expected, preg_match($pattern, $hexadecimal));
            $this->assertSame($expected, preg_match($pattern, strtoupper($hexadecimal)));
            $this->assertSame(0, preg_match($pattern, $string));
        }

        $this->assertSame(1, preg_match(Pattern::STRING, $string));
        $this->assertSame(1, preg_match(Pattern::STRING, strtoupper($string)));
        $this->assertSame(0, preg_match(Pattern::STRING, $hexadecimal));
    }

    /**
     * @return iterable<string, array{version: int, variant: string, isRfc: bool}>
     */
    public static function versionAndVariantProvider(): iterable
    {
        foreach ([0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 15] as $version) {
            foreach (['0', '7', '8', '9', 'a', 'b', 'c', 'd', 'e', 'f'] as $variant) {
                yield sprintf('version %d, variant digit %s', $version, $variant) => [
                    'version' => $version,
                    'variant' => $variant,
                    'isRfc' => $variant >= '8' && $variant <= 'b',
                ];
            }
        }
    }

    #[TestWith(["01234567-89ab-4cde-8f01-23456789abcd\n"])]
    #[TestWith(["\n01234567-89ab-4cde-8f01-23456789abcd"])]
    #[TestWith([' 01234567-89ab-4cde-8f01-23456789abcd'])]
    #[TestWith(['01234567-89ab-4cde-8f01-23456789abcd0'])]
    #[TestWith(['01234567-89ab-4cde-8f01-23456789abc'])]
    #[TestWith(['01234567-89ab-4cde-8f01-23456789abcg'])]
    #[TestWith(['01234567-89ab-4cde-8f0123456789-abcd'])]
    #[TestWith(['0123456789ab-4cde-8f01-2345-6789abcd'])]
    #[TestWith(['01234567x89ab-4cde-8f01-23456789abcd'])]
    #[TestWith(["0123456789ab4cde8f0123456789abcd\n"])]
    #[TestWith(['0123456789ab4cde8f0123456789abcg'])]
    #[TestWith(['0123456789ab4cde8f0123456789abc'])]
    #[TestWith(['0123456789ab4cde8f0123456789abcd0'])]
    #[TestWith([''])]
    public function testMatchesNothingThatIsNotAUuid(string $value): void
    {
        $this->assertSame(0, preg_match(Pattern::STRING, $value));
        $this->assertSame(0, preg_match(Pattern::RFC_STRING[4], $value));
        $this->assertSame(0, preg_match(Pattern::RFC_HEXADECIMAL[4], $value));
    }
}
