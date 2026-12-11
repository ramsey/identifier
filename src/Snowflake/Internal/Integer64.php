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

namespace Ramsey\Identifier\Snowflake\Internal;

use function strcmp;
use function strlen;
use function strspn;
use function substr;

/**
 * Reads unsigned 64-bit integers into native integers
 *
 * PHP's integers are signed, so a native integer holds the 64 bits of a value
 * above PHP_INT_MAX as the negative integer that has the same bits.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class Integer64
{
    private const string DIGITS = '0123456789';

    /**
     * The largest integer PHP stores as an int, in decimal digits
     */
    private const string NATIVE_MAX = '9223372036854775807';

    /**
     * The largest unsigned 64-bit integer, in decimal digits
     */
    private const string UNSIGNED_MAX = '18446744073709551615';

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns the 64 bits of the integer that the decimal digits name, or null
     * when the value is not an integer string from 0 to 18446744073709551615
     *
     * An integer string is one or more of the digits 0 to 9, and only the
     * value zero begins with a zero.
     */
    public static function fromDecimal(string $value): ?int
    {
        $length = strlen($value);

        if ($length === 0 || $length > 20 || strspn($value, self::DIGITS) !== $length) {
            return null;
        }

        if ($value[0] === '0') {
            return $length === 1 ? 0 : null;
        }

        if ($length < 19 || ($length === 19 && strcmp($value, self::NATIVE_MAX) <= 0)) {
            return (int) $value;
        }

        // Two strings of digits are compared as strings, since PHP compares
        // two numeric strings as numbers and loses digits above 2^53.
        if ($length === 20 && strcmp($value, self::UNSIGNED_MAX) > 0) {
            return null;
        }

        // The value is 2^63 to 2^64 - 1. Subtracting 2^64 in two parts gives
        // the negative integer with the same bits, and neither part leaves
        // the range of a native integer.
        return ((int) substr($value, 0, -2) - 184467440737095516) * 100 + (int) substr($value, -2) - 16;
    }
}
