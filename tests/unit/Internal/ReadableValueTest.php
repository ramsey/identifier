<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Test\Identifier\TestCase;

use function ini_set;

class ReadableValueTest extends TestCase
{
    #[DataProvider('bytesProvider')]
    public function testOfBytesEscapesEveryByte(string $bytes, string $expected): void
    {
        $this->assertSame($expected, ReadableValue::ofBytes($bytes));
    }

    /**
     * @return array<string, array{bytes: string, expected: string}>
     */
    public static function bytesProvider(): array
    {
        return [
            'no bytes' => ['bytes' => '', 'expected' => ''],
            'a null byte' => ['bytes' => "\x00", 'expected' => '\x00'],
            'printable bytes and lowercase digits' => ['bytes' => "AZ\xff", 'expected' => '\x41\x5a\xff'],
            'sixteen bytes' => [
                'bytes' => "\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0a\x0b\x0c\x0d\x0e\x0f\x10",
                'expected' => '\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0a\x0b\x0c\x0d\x0e\x0f\x10',
            ],
        ];
    }

    #[DataProvider('stringProvider')]
    public function testOfStringEscapesOnlyWhatCannotBeRead(string $value, string $expected): void
    {
        $this->assertSame($expected, ReadableValue::ofString($value));
    }

    /**
     * @return array<string, array{value: string, expected: string}>
     */
    public static function stringProvider(): array
    {
        return [
            'an empty string' => ['value' => '', 'expected' => ''],
            'printable ASCII' => ['value' => 'foo', 'expected' => 'foo'],
            'the first and last printable ASCII characters' => ['value' => ' ~', 'expected' => ' ~'],
            'a backslash and a quotation mark' => ['value' => 'a\x41"b', 'expected' => 'a\x41"b'],
            'UTF-8 text' => ['value' => 'café', 'expected' => 'café'],
            'a null byte' => ['value' => "foo\x00", 'expected' => 'foo\x00'],
            'a newline and a tab' => ['value' => "a\nb\tc", 'expected' => 'a\x0ab\x09c'],
            'the delete character' => ['value' => "\x7f", 'expected' => '\x7f'],
            'UTF-8 text with the control character U+0085' => [
                'value' => "caf\xc3\xa9\xc2\x85",
                'expected' => 'café\xc2\x85',
            ],
            'the line and paragraph separators' => [
                'value' => "a\xe2\x80\xa8b\xe2\x80\xa9c",
                'expected' => 'a\xe2\x80\xa8b\xe2\x80\xa9c',
            ],
            'a zero-width space' => ['value' => "a\xe2\x80\x8bb", 'expected' => 'a\xe2\x80\x8bb'],
            'a right-to-left override' => ['value' => "a\xe2\x80\xaeb", 'expected' => 'a\xe2\x80\xaeb'],
            'a private-use character' => ['value' => "a\xee\x80\x80b", 'expected' => 'a\xee\x80\x80b'],
            'a code point with no character assigned' => ['value' => "a\xcd\xb8b", 'expected' => 'a\xcd\xb8b'],
            'a no-break space' => ['value' => "a\xc2\xa0b", 'expected' => "a\xc2\xa0b"],
            'an emoji' => ['value' => "\xf0\x9f\x98\x80", 'expected' => "\xf0\x9f\x98\x80"],
            'a byte that is not valid UTF-8' => ['value' => "caf\xe9", 'expected' => 'caf\xe9'],
            'UTF-8 text beside a byte that is not valid UTF-8' => [
                'value' => "caf\xc3\xa9\xff",
                'expected' => 'caf\xc3\xa9\xff',
            ],
            'the bytes on each side of printable ASCII, not valid UTF-8' => [
                'value' => " ~\x1f\x7f\x80",
                'expected' => ' ~\x1f\x7f\x80',
            ],
        ];
    }

    #[RunInSeparateProcess]
    public function testOfStringEscapesEveryByteWhenThePatternCannotRun(): void
    {
        $jit = ini_set('pcre.jit', '0');
        $limit = ini_set('pcre.backtrack_limit', '1');

        try {
            $readable = ReadableValue::ofString("foo\x00");
        } finally {
            ini_set('pcre.jit', (string) $jit);
            ini_set('pcre.backtrack_limit', (string) $limit);
        }

        $this->assertSame('\x66\x6f\x6f\x00', $readable);
    }

    #[DataProvider('identifierProvider')]
    public function testOfIdentifierReadsSixteenBytesAsBytes(string $value, string $expected): void
    {
        $this->assertSame($expected, ReadableValue::ofIdentifier($value));
    }

    /**
     * @return array<string, array{value: string, expected: string}>
     */
    public static function identifierProvider(): array
    {
        return [
            'an empty string' => ['value' => '', 'expected' => ''],
            '15 characters' => ['value' => 'abcdefghijklmno', 'expected' => 'abcdefghijklmno'],
            '16 printable characters' => [
                'value' => 'abcdefghijklmnop',
                'expected' => '\x61\x62\x63\x64\x65\x66\x67\x68\x69\x6a\x6b\x6c\x6d\x6e\x6f\x70',
            ],
            '17 characters' => ['value' => 'abcdefghijklmnopq', 'expected' => 'abcdefghijklmnopq'],
            '15 bytes with a null byte' => ['value' => "abcdefghijklmn\x00", 'expected' => 'abcdefghijklmn\x00'],
        ];
    }
}
