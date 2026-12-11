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

namespace Ramsey\Identifier\Snowflake;

use DateTimeImmutable;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Snowflake;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Identifier\Snowflake\Internal\Value;

use function is_int;
use function is_string;

/**
 * A generic Snowflake identifier that may use any epoch offset
 *
 * @link https://en.wikipedia.org/wiki/Snowflake_ID Snowflake ID
 */
final readonly class GenericSnowflake implements Snowflake
{
    use Value;

    private const int TIMESTAMP_BIT_SHIFTS = 22;

    private int $epochOffset;

    /**
     * @param int<0, max> | numeric-string $snowflake A representation of the
     *     Snowflake in integer or numeric string form
     * @param Epoch | int $epochOffset The Snowflake identifier's offset from
     *     the Unix Epoch in milliseconds
     *
     * @throws InvalidArgument
     */
    public function __construct(
        private int | string $snowflake,
        Epoch | int $epochOffset,
    ) {
        $this->bits = self::readBits($this->snowflake);
        $this->epochOffset = $epochOffset instanceof Epoch ? $epochOffset->value : $epochOffset;
    }

    /**
     * @return array{
     *     snowflake: int<0, max> | numeric-string,
     *     epochOffset: int,
     * }
     */
    public function __serialize(): array
    {
        return ['snowflake' => $this->snowflake, 'epochOffset' => $this->epochOffset];
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function __toString(): string
    {
        return (string) $this->snowflake;
    }

    /**
     * @param array{
     *     snowflake?: int<0, max> | numeric-string,
     *     epochOffset?: int,
     * } $data
     *
     * @throws InvalidArgument if the data has no integer or string for the key
     *     "snowflake" or no integer for the key "epochOffset", or the values
     *     are not a valid identifier
     */
    public function __unserialize(array $data): void
    {
        $snowflake = $data['snowflake'] ?? null;
        $epochOffset = $data['epochOffset'] ?? null;

        if (!is_int($snowflake) && !is_string($snowflake)) {
            throw new InvalidArgument('The serialized data must have an integer or string value for "snowflake"');
        }

        if (!is_int($epochOffset)) {
            throw new InvalidArgument('The serialized data must have an integer value for "epochOffset"');
        }

        $this->__construct($snowflake, $epochOffset);
    }

    #[Override]
    public function getDateTime(): DateTimeImmutable
    {
        return Time::getDateTimeForBits($this->bits, $this->epochOffset, self::TIMESTAMP_BIT_SHIFTS);
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function jsonSerialize(): string
    {
        return (string) $this->snowflake;
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toString(): string
    {
        return (string) $this->snowflake;
    }
}
