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

use Ramsey\Identifier\Exception\InvalidArgument;

use function hex2bin;
use function sprintf;
use function strlen;
use function strspn;
use function unpack;

/**
 * Provides common methods for factories of Snowflake identifiers
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait StandardFactory
{
    /**
     * @param non-empty-string $identifier
     *
     * @return int<0, max> | numeric-string
     *
     * @throws InvalidArgument
     */
    private function convertFromBytes(string $identifier): int | string
    {
        if (strlen($identifier) !== 8) {
            throw new InvalidArgument('The identifier must be an 8-byte octet string');
        }

        /** @var array{1: int} $parts */
        $parts = unpack('J', $identifier);

        // An identifier greater than PHP_INT_MAX is a negative integer here,
        // and its unsigned value is a string of decimal digits.

        /** @var int<0, max> | numeric-string */
        return $parts[1] >= 0 ? $parts[1] : sprintf('%u', $parts[1]);
    }

    /**
     * @return int<0, max> | numeric-string
     *
     * @throws InvalidArgument
     */
    private function convertFromHexadecimal(string $identifier): int | string
    {
        if (strlen($identifier) !== 16 || strspn($identifier, Mask::HEX) !== 16) {
            throw new InvalidArgument('The identifier must be a 16-character hexadecimal string');
        }

        /** @var non-empty-string $bytes */
        $bytes = hex2bin($identifier);

        return $this->convertFromBytes($bytes);
    }
}
