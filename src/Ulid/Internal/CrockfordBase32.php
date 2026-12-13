<?php

/**
 * This file is part of ramsey/identifier
 *
 * Copyright © Ben Ramsey <ben@ramsey.dev> and Contributors
 *
 * ramsey/identifier is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Lesser General Public License as published by the
 * Free Software Foundation, either version 3 of the License, or (at your
 * option) any later version.
 *
 * ramsey/identifier is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU Lesser General Public License
 * for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with ramsey/identifier. If not, see <https://www.gnu.org/licenses/>.
 *
 * SPDX-License-Identifier: LGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Ulid\Internal;

use Ramsey\Identifier\Exception\InvalidArgument;

use function extension_loaded;
use function gmp_export;
use function gmp_import;
use function gmp_init;
use function gmp_strval;
use function intval;
use function pack;
use function str_pad;
use function strlen;
use function strspn;
use function strtr;
use function substr;
use function unpack;

use const STR_PAD_LEFT;

/**
 * Converts a ULID between its 16 bytes and its 26 characters of Crockford
 * base 32
 *
 * Each conversion uses the GMP extension when it is loaded and arithmetic on
 * native integers otherwise. Both return the same value and refuse the same
 * input.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 *
 * @link https://www.crockford.com/base32.html Crockford base-32 specification
 */
final class CrockfordBase32
{
    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * The digits that PHP and GMP read and write in base 32, in the order of
     * the Crockford alphabet
     */
    private const string BASE_32_DIGITS = '0123456789abcdefghijklmnopqrstuv';

    /**
     * Every character that decode() accepts: the alphabet in both cases, and
     * the letters I, L, and O, which are read as the digits 1 and 0
     */
    private const string DECODE_MASK = Mask::CROCKFORD32 . 'IiLlOo';

    private const string DECODE_FROM = 'ABCDEFGHJKMNPQRSTVWXYZabcdefghjkmnpqrstvwxyzIiLlOo';
    private const string DECODE_TO = 'abcdefghijklmnopqrstuvabcdefghijklmnopqrstuv111100';

    private static ?bool $hasGmp = null;

    /**
     * The 1,024 strings of two characters, in the order of their 10-bit values
     *
     * @var list<non-empty-string>
     */
    private static array $pairs = [];

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns the 16 bytes of the ULID string, or null when the value is not a
     * ULID string
     *
     * A ULID string is 26 characters of the Crockford base 32 alphabet, in
     * uppercase or lowercase, and is no greater than
     * 7ZZZZZZZZZZZZZZZZZZZZZZZZZ. The letters I and L are read as the digit 1,
     * and the letter O as the digit 0.
     *
     * @return non-empty-string | null
     */
    public static function decode(string $ulid): ?string
    {
        if (self::$hasGmp ??= extension_loaded('gmp')) {
            return self::decodeWithGmp($ulid);
        }

        return self::decodeWithoutGmp($ulid);
    }

    /**
     * Returns the 16 bytes of the ULID string, using the GMP extension, or null
     * when the value is not a ULID string
     *
     * @return non-empty-string | null
     */
    public static function decodeWithGmp(string $ulid): ?string
    {
        $digits = self::base32Digits($ulid);

        if ($digits === null) {
            return null;
        }

        /** @var non-empty-string */
        return str_pad(gmp_export(gmp_init($digits, 32)), 16, "\x00", STR_PAD_LEFT);
    }

    /**
     * Returns the 16 bytes of the ULID string, using arithmetic on native
     * integers, or null when the value is not a ULID string
     *
     * @return non-empty-string | null
     */
    public static function decodeWithoutGmp(string $ulid): ?string
    {
        $digits = self::base32Digits($ulid);

        if ($digits === null) {
            return null;
        }

        // The first 13 characters are 63 bits, since the first holds only 3;
        // the next character is 5 bits; and the last 12 are 60 bits.
        $first = intval(substr($digits, 0, 13), 32);
        $middle = intval($digits[13], 32);
        $last = intval(substr($digits, 14), 32);

        /** @var non-empty-string */
        return pack('J2', $first << 1 | $middle >> 4, ($middle & 0x0f) << 60 | $last);
    }

    /**
     * Returns the 26 characters of the ULID string for the 16 bytes, in
     * uppercase
     *
     * @param string $bytes A 16-byte octet string
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument when the value is not 16 bytes
     */
    public static function encode(string $bytes): string
    {
        if (self::$hasGmp ??= extension_loaded('gmp')) {
            return self::encodeWithGmp($bytes);
        }

        return self::encodeWithoutGmp($bytes);
    }

    /**
     * Returns the 26 characters of the ULID string for the 16 bytes, in
     * uppercase, using the GMP extension
     *
     * @param string $bytes A 16-byte octet string
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument when the value is not 16 bytes
     */
    public static function encodeWithGmp(string $bytes): string
    {
        if (strlen($bytes) !== 16) {
            throw new InvalidArgument('The value must be a 16-byte octet string');
        }

        /** @var non-empty-string */
        return strtr(
            str_pad(gmp_strval(gmp_import($bytes), 32), 26, '0', STR_PAD_LEFT),
            self::BASE_32_DIGITS,
            self::ALPHABET,
        );
    }

    /**
     * Returns the 26 characters of the ULID string for the 16 bytes, in
     * uppercase, using arithmetic on native integers
     *
     * @param string $bytes A 16-byte octet string
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument when the value is not 16 bytes
     */
    public static function encodeWithoutGmp(string $bytes): string
    {
        if (strlen($bytes) !== 16) {
            throw new InvalidArgument('The value must be a 16-byte octet string');
        }

        /** @var array{1: int, 2: int} $halves */
        $halves = unpack('J2', $bytes);

        return self::encodeIntegers($halves[1], $halves[2]);
    }

    /**
     * Returns the 26 characters of the ULID string for a value given as its
     * first and last 64 bits, in uppercase
     *
     * @param int $high The first 64 bits of the value
     * @param int $low The last 64 bits of the value
     *
     * @return non-empty-string
     */
    public static function encodeIntegers(int $high, int $low): string
    {
        $pairs = self::$pairs ?: self::pairs();

        // The first pair of characters is 8 bits, since the first character
        // holds only 3, and each of the other twelve pairs is 10 bits.
        return $pairs[$high >> 56 & 0xff]
            . $pairs[$high >> 46 & 0x3ff]
            . $pairs[$high >> 36 & 0x3ff]
            . $pairs[$high >> 26 & 0x3ff]
            . $pairs[$high >> 16 & 0x3ff]
            . $pairs[$high >> 6 & 0x3ff]
            . $pairs[($high & 0x3f) << 4 | $low >> 60 & 0x0f]
            . $pairs[$low >> 50 & 0x3ff]
            . $pairs[$low >> 40 & 0x3ff]
            . $pairs[$low >> 30 & 0x3ff]
            . $pairs[$low >> 20 & 0x3ff]
            . $pairs[$low >> 10 & 0x3ff]
            . $pairs[$low & 0x3ff];
    }

    /**
     * Returns the ULID string as 26 digits of base 32 that PHP and GMP can
     * read, or null when the value is not a ULID string
     *
     * @return non-empty-string | null
     */
    private static function base32Digits(string $ulid): ?string
    {
        if (strlen($ulid) !== 26 || strspn($ulid, self::DECODE_MASK) !== 26) {
            return null;
        }

        $digits = strtr($ulid, self::DECODE_FROM, self::DECODE_TO);

        // The first character holds only 3 bits, so it is no greater than 7.
        if ($digits[0] > '7') {
            return null;
        }

        return $digits;
    }

    /**
     * @return list<non-empty-string>
     */
    private static function pairs(): array
    {
        $pairs = [];

        for ($value = 0; $value < 1024; $value++) {
            $pairs[] = self::ALPHABET[$value >> 5] . self::ALPHABET[$value & 31];
        }

        return self::$pairs = $pairs;
    }
}
