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

namespace Ramsey\Identifier\Uuid;

use Closure;
use DateTimeInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\TimeBasedUuidFactory;
use Ramsey\Identifier\Uuid\Internal\GeneratesGregorianString;
use Ramsey\Identifier\Uuid\Internal\StandardFactory;

use function strlen;

/**
 * A factory for creating version 6, reordered Gregorian time UUIDs
 *
 * When the fast_uuid extension creates a UUID whose node is a RandomNic, which
 * is the default, this factory does not ask the RandomNic for its address, and
 * the extension draws a random node for that UUID. The extension also draws a
 * clock sequence for that UUID when the caller passes none. With any other
 * node, the UUIDs that a process creates without a clock sequence or a
 * date-time from the caller have the one clock sequence that this library
 * keeps for the process.
 */
final class UuidV6Factory implements TimeBasedUuidFactory
{
    use GeneratesGregorianString;
    use StandardFactory;

    /**
     * @var (Closure(non-empty-string): UuidV6) | null
     */
    private static ?Closure $fromGeneratedString = null;

    /**
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node The
     *     hardware address of the machine where this identifier was generated,
     *     as a 48-bit integer, a hexadecimal string, or a NIC that provides it
     * @param int | null $clockSequence A number used to help avoid duplicates
     *     that could arise when the clock is set backwards in time or the node
     *     ID changes; we take the modulo of this integer divided by 16,384,
     *     giving it an effective range of 0-16383 (i.e., 14 bits)
     * @param DateTimeInterface | null $dateTime A date-time to use when
     *     creating the identifier
     *
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function create(
        Nic | int | string | null $node = null,
        ?int $clockSequence = null,
        ?DateTimeInterface $dateTime = null,
    ): UuidV6 {
        return (self::$fromGeneratedString ??= Closure::bind(
            static fn (): Closure => UuidV6::generatedStringCreator(),
            null,
            UuidV6::class,
        )())($this->gregorianString($node, $clockSequence, $dateTime, true));
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): UuidV6
    {
        if (strlen($identifier) === 16) {
            return new UuidV6($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): UuidV6
    {
        return $this->create(dateTime: $dateTime);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): UuidV6
    {
        if (strlen($identifier) === 32) {
            try {
                return new UuidV6($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a 32-character hexadecimal string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): UuidV6
    {
        /** @var UuidV6 */
        return $this->createFromIntegerInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): UuidV6
    {
        if (strlen($identifier) === 36) {
            try {
                return new UuidV6($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation');
    }

    #[Override]
    private function getVersion(): Version
    {
        return Version::ReorderedGregorianTime;
    }
}
