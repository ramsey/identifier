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

namespace Ramsey\Identifier\Uuid\Internal;

/**
 * Regular expressions that match the string and hexadecimal forms of UUIDs
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class Pattern
{
    /**
     * A pattern that matches the string form of any UUID
     */
    public const string STRING = '/\A[0-9A-Fa-f]{8}(?:-[0-9A-Fa-f]{4}){3}-[0-9A-Fa-f]{12}\z/';

    /**
     * Patterns that match the string form of an RFC 9562 variant UUID, by
     * version
     */
    public const array RFC_STRING = [
        1 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-1[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
        2 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-2[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
        3 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-3[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
        4 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-4[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
        5 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-5[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
        6 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-6[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
        7 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-7[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
        8 => '/\A[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-8[0-9A-Fa-f]{3}-[89ABab][0-9A-Fa-f]{3}-[0-9A-Fa-f]{12}\z/',
    ];

    /**
     * Patterns that match the hexadecimal form of an RFC 9562 variant UUID, by
     * version
     */
    public const array RFC_HEXADECIMAL = [
        1 => '/\A[0-9A-Fa-f]{12}1[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
        2 => '/\A[0-9A-Fa-f]{12}2[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
        3 => '/\A[0-9A-Fa-f]{12}3[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
        4 => '/\A[0-9A-Fa-f]{12}4[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
        5 => '/\A[0-9A-Fa-f]{12}5[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
        6 => '/\A[0-9A-Fa-f]{12}6[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
        7 => '/\A[0-9A-Fa-f]{12}7[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
        8 => '/\A[0-9A-Fa-f]{12}8[0-9A-Fa-f]{3}[89ABab][0-9A-Fa-f]{15}\z/',
    ];

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }
}
