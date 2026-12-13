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

namespace Ramsey\Identifier\Internal;

use Ramsey\Identifier\Exception\InvalidArgument;

use function extension_loaded;
use function gmp_export;
use function gmp_import;
use function gmp_init;
use function gmp_intval;
use function gmp_strval;
use function intdiv;
use function ltrim;
use function pack;
use function sprintf;
use function str_pad;
use function strlen;
use function strncmp;
use function strspn;
use function substr;
use function unpack;

use const STR_PAD_LEFT;

/**
 * Converts an unsigned 128-bit integer between its 16 bytes and its decimal
 * digits
 *
 * The bytes are in network byte order, with the most significant byte first.
 *
 * Each conversion uses the GMP extension when it is loaded and arithmetic on
 * native integers otherwise. Both return the same value and refuse the same
 * input.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class Integer128
{
    private const string DIGITS = '0123456789';

    /**
     * The longest decimal string of a 128-bit integer has 39 digits
     */
    private const int MAX_LENGTH = 39;

    private const string MAX = '340282366920938463463374607431768211455';

    /**
     * The first nine bytes of the smallest value that PHP cannot store as an
     * int
     */
    private const string NATIVE_LIMIT = "\x00\x00\x00\x00\x00\x00\x00\x00\x80";

    private static ?bool $hasGmp = null;

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns the 16 bytes of the integer that the decimal digits represent
     *
     * @param string $value One or more of the digits 0 to 9
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument when the value is not a string of decimal digits,
     *     or when it is greater than the largest 128-bit integer
     */
    public static function fromDecimal(string $value): string
    {
        if (self::$hasGmp ??= extension_loaded('gmp')) {
            return self::fromDecimalWithGmp($value);
        }

        return self::fromDecimalWithoutGmp($value);
    }

    /**
     * Returns the 16 bytes of the integer that the decimal digits represent,
     * using the GMP extension
     *
     * @param string $value One or more of the digits 0 to 9
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument when the value is not a string of decimal digits,
     *     or when it is greater than the largest 128-bit integer
     */
    public static function fromDecimalWithGmp(string $value): string
    {
        $bytes = gmp_export(gmp_init(self::significantDigits($value), 10));

        if (strlen($bytes) > 16) {
            throw self::tooLarge($value);
        }

        /** @var non-empty-string */
        return str_pad($bytes, 16, "\x00", STR_PAD_LEFT);
    }

    /**
     * Returns the 16 bytes of the integer that the decimal digits represent,
     * using arithmetic on native integers
     *
     * @param string $value One or more of the digits 0 to 9
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument when the value is not a string of decimal digits,
     *     or when it is greater than the largest 128-bit integer
     */
    public static function fromDecimalWithoutGmp(string $value): string
    {
        $digits = self::significantDigits($value);
        $length = strlen($digits);

        // The integer is held as four 32-bit parts, the least significant
        // first. Each step multiplies it by 10^9 and adds the next nine digits,
        // so no intermediate value needs more than 63 bits.
        $part0 = $part1 = $part2 = $part3 = 0;

        for ($offset = 0, $count = $length % 9 ?: 9; $offset < $length; $offset += $count, $count = 9) {
            $sum = $part0 * 1000000000 + (int) substr($digits, $offset, $count);
            $part0 = $sum & 0xffffffff;
            $sum = $part1 * 1000000000 + ($sum >> 32);
            $part1 = $sum & 0xffffffff;
            $sum = $part2 * 1000000000 + ($sum >> 32);
            $part2 = $sum & 0xffffffff;
            $sum = $part3 * 1000000000 + ($sum >> 32);
            $part3 = $sum & 0xffffffff;

            if ($sum >> 32 !== 0) {
                throw self::tooLarge($value);
            }
        }

        /** @var non-empty-string */
        return pack('N4', $part3, $part2, $part1, $part0);
    }

    /**
     * Returns the integer that the 16 bytes represent, as an int when PHP can
     * store it as one and as a string of decimal digits otherwise
     *
     * @param string $bytes A 16-byte octet string
     *
     * @return int<0, max> | numeric-string
     *
     * @throws InvalidArgument when the value is not 16 bytes
     */
    public static function toInteger(string $bytes): int | string
    {
        if (self::$hasGmp ??= extension_loaded('gmp')) {
            return self::toIntegerWithGmp($bytes);
        }

        return self::toIntegerWithoutGmp($bytes);
    }

    /**
     * Returns the integer that the 16 bytes represent, using the GMP extension
     *
     * @param string $bytes A 16-byte octet string
     *
     * @return int<0, max> | numeric-string
     *
     * @throws InvalidArgument when the value is not 16 bytes
     */
    public static function toIntegerWithGmp(string $bytes): int | string
    {
        if (strlen($bytes) !== 16) {
            throw new InvalidArgument('The value must be a 16-byte octet string');
        }

        $integer = gmp_import($bytes);

        if (strncmp($bytes, self::NATIVE_LIMIT, 9) < 0) {
            /** @var int<0, max> */
            return gmp_intval($integer);
        }

        /** @var numeric-string */
        return gmp_strval($integer);
    }

    /**
     * Returns the integer that the 16 bytes represent, using arithmetic on
     * native integers
     *
     * @param string $bytes A 16-byte octet string
     *
     * @return int<0, max> | numeric-string
     *
     * @throws InvalidArgument when the value is not 16 bytes
     */
    public static function toIntegerWithoutGmp(string $bytes): int | string
    {
        if (strlen($bytes) !== 16) {
            throw new InvalidArgument('The value must be a 16-byte octet string');
        }

        /** @var array{1: int, 2: int} $halves */
        $halves = unpack('J2', $bytes);

        if ($halves[1] === 0) {
            /** @var int<0, max> | numeric-string */
            return $halves[2] >= 0 ? $halves[2] : sprintf('%u', $halves[2]);
        }

        // The integer is held as four 32-bit parts, the most significant
        // first. Each round divides it by 10^9, and the remainder is the next
        // nine decimal digits, counted from the right. After each round the
        // quotient has one part fewer.
        $part0 = $halves[1] >> 32 & 0xffffffff;
        $part1 = $halves[1] & 0xffffffff;
        $part2 = $halves[2] >> 32 & 0xffffffff;
        $part3 = $halves[2] & 0xffffffff;

        $remainder = $part0 % 1000000000;
        $part0 = intdiv($part0, 1000000000);
        $dividend = $remainder << 32 | $part1;
        $remainder = $dividend % 1000000000;
        $part1 = intdiv($dividend, 1000000000);
        $dividend = $remainder << 32 | $part2;
        $remainder = $dividend % 1000000000;
        $part2 = intdiv($dividend, 1000000000);
        $dividend = $remainder << 32 | $part3;
        $digits0 = $dividend % 1000000000;
        $part3 = intdiv($dividend, 1000000000);

        $dividend = $part0 << 32 | $part1;
        $remainder = $dividend % 1000000000;
        $part1 = intdiv($dividend, 1000000000);
        $dividend = $remainder << 32 | $part2;
        $remainder = $dividend % 1000000000;
        $part2 = intdiv($dividend, 1000000000);
        $dividend = $remainder << 32 | $part3;
        $digits1 = $dividend % 1000000000;
        $part3 = intdiv($dividend, 1000000000);

        $dividend = $part1 << 32 | $part2;
        $remainder = $dividend % 1000000000;
        $part2 = intdiv($dividend, 1000000000);
        $dividend = $remainder << 32 | $part3;
        $digits2 = $dividend % 1000000000;
        $part3 = intdiv($dividend, 1000000000);

        $dividend = $part2 << 32 | $part3;
        $digits3 = $dividend % 1000000000;
        $digits4 = intdiv($dividend, 1000000000);

        if ($digits4 !== 0) {
            /** @var numeric-string */
            return sprintf('%d%09d%09d%09d%09d', $digits4, $digits3, $digits2, $digits1, $digits0);
        }

        if ($digits3 !== 0) {
            /** @var numeric-string */
            return sprintf('%d%09d%09d%09d', $digits3, $digits2, $digits1, $digits0);
        }

        /** @var numeric-string */
        return sprintf('%d%09d%09d', $digits2, $digits1, $digits0);
    }

    /**
     * Returns the digits without the zeros that add nothing to the value, so
     * that zeros at the start do not make a small integer look too large
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument when the value is not a string of decimal digits,
     *     or when it has more digits than the largest 128-bit integer
     */
    private static function significantDigits(string $value): string
    {
        $length = strlen($value);

        if ($length === 0 || strspn($value, self::DIGITS) !== $length) {
            throw new InvalidArgument(sprintf('Invalid integer: "%s"', ReadableValue::ofString($value)));
        }

        if ($length <= self::MAX_LENGTH) {
            return $value;
        }

        $digits = ltrim($value, '0');

        if (strlen($digits) > self::MAX_LENGTH) {
            throw self::tooLarge($value);
        }

        return $digits === '' ? '0' : $digits;
    }

    private static function tooLarge(string $value): InvalidArgument
    {
        return new InvalidArgument(sprintf(
            'The integer must not be greater than %s; received %s',
            self::MAX,
            $value,
        ));
    }
}
