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

use function bin2hex;
use function chunk_split;
use function preg_match;
use function preg_replace_callback;
use function rtrim;
use function strlen;

/**
 * Writes a string so that an exception message can show it
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class ReadableValue
{
    /**
     * Matches each character of a string that is valid UTF-8 that does not
     * print: a control, format, or private-use character, a code point with no
     * character assigned, a line separator, or a paragraph separator
     */
    private const string UNREADABLE_CHARACTER = '/[\p{C}\p{Zl}\p{Zp}]/u';

    /**
     * Matches each byte outside printable ASCII
     */
    private const string UNREADABLE_BYTE = '/[^\x20-\x7e]/';

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns every byte as an escape, a backslash, an "x", and two lowercase
     * hexadecimal digits, as PHP writes a byte in a double-quoted string
     */
    public static function ofBytes(string $bytes): string
    {
        if ($bytes === '') {
            return '';
        }

        return '\x' . rtrim(chunk_split(bin2hex($bytes), 2, '\x'), '\x');
    }

    /**
     * Returns a value given as a UUID or a ULID: every byte as an escape when
     * the value has the 16 bytes of the bytes form, and otherwise the value as
     * ofString() returns it
     */
    public static function ofIdentifier(string $value): string
    {
        return strlen($value) === 16 ? self::ofBytes($value) : self::ofString($value);
    }

    /**
     * Returns the string with only its unreadable parts as escapes
     *
     * In a string that is valid UTF-8, each character that does not print, such
     * as a control character or a zero-width space, becomes one escape for each
     * of its bytes. In any other string, each byte outside printable ASCII
     * becomes an escape. When PCRE cannot do either, every byte becomes an
     * escape.
     */
    public static function ofString(string $value): string
    {
        $pattern = preg_match('//u', $value) === 1 ? self::UNREADABLE_CHARACTER : self::UNREADABLE_BYTE;

        return preg_replace_callback(
            $pattern,
            static fn (array $matches): string => self::ofBytes($matches[0]),
            $value,
        ) ?? self::ofBytes($value);
    }
}
