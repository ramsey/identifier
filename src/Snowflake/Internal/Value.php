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

use Identifier\Identifier;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\ComparesBySortKey;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Snowflake;

use function is_int;
use function pack;
use function sprintf;

/**
 * Provides the methods of a Snowflake identifier that read its 64 bits
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait Value
{
    use ComparesBySortKey;

    /**
     * The 64 bits of the value, which are a negative integer when the value is
     * greater than PHP_INT_MAX
     */
    private readonly int $bits;

    /**
     * Returns a string of bytes that places the identifier in order among other
     * identifiers
     *
     * @return non-empty-string
     */
    #[Override]
    public function getSortKey(): string
    {
        /** @var non-empty-string */
        return pack('J', $this->bits);
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toBytes(): string
    {
        /** @var non-empty-string */
        return pack('J', $this->bits);
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toHexadecimal(): string
    {
        return sprintf('%016x', $this->bits);
    }

    /**
     * @return int<0, max> | numeric-string
     */
    #[Override]
    public function toInteger(): int | string
    {
        /** @var int<0, max> | numeric-string */
        return $this->bits >= 0 ? $this->bits : sprintf('%u', $this->bits);
    }

    /**
     * Returns the 64 bits of a Snowflake given as an integer or as decimal
     * digits
     *
     * @throws InvalidArgument if the value is negative, is a string that is not
     *     an integer string, or is greater than the largest unsigned 64-bit
     *     integer
     */
    private static function readBits(int | string $snowflake): int
    {
        if (is_int($snowflake)) {
            if ($snowflake >= 0) {
                return $snowflake;
            }
        } else {
            $bits = Integer64::fromDecimal($snowflake);

            if ($bits !== null) {
                return $bits;
            }
        }

        throw new InvalidArgument(sprintf('Invalid Snowflake: "%s"', ReadableValue::ofString((string) $snowflake)));
    }

    #[Override]
    private function isSameKind(Identifier $other): bool
    {
        return $other instanceof Snowflake;
    }

    /**
     * @return non-empty-string | null
     */
    #[Override]
    private function sortKeyFromString(string $value): ?string
    {
        $bits = Integer64::fromDecimal($value);

        if ($bits === null) {
            return null;
        }

        /** @var non-empty-string */
        return pack('J', $bits);
    }
}
