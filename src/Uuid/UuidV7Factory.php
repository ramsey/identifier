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
use FastUuid\Exception\UuidExceptionInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Internal\GeneratesMonotonicSequence;
use Ramsey\Identifier\TimeBasedUuidFactory;
use Ramsey\Identifier\Uuid\Internal\StandardFactory;
use Random\RandomException;

use function sprintf;
use function strlen;

/**
 * A factory for creating version 7, Unix Epoch time UUIDs
 *
 * A UUID that create() makes from the system's current time is always
 * greater than the one made before it, even when the system's clock stands
 * still or moves backward. This holds across every UuidV7Factory object in a
 * process, since they all share one timestamp and one counter. When the
 * fast_uuid extension is loaded, the extension keeps one timestamp and one
 * counter for the process, and the random bits of the UUID come from its
 * generator.
 *
 * UUIDs that create() and createFromDateTime() make for the same date-time,
 * in consecutive calls, also increase.
 *
 * A process created by a fork starts its own counter.
 */
final class UuidV7Factory implements TimeBasedUuidFactory
{
    use GeneratesMonotonicSequence;
    use StandardFactory;

    /**
     * @var (Closure(non-empty-string): UuidV7) | null
     */
    private static ?Closure $fromGeneratedString = null;

    /**
     * @param DateTimeInterface | null $dateTime A date-time to use when
     *     creating the identifier
     *
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function create(?DateTimeInterface $dateTime = null): UuidV7
    {
        $fromGeneratedString = self::$fromGeneratedString ??= Closure::bind(
            static fn (): Closure => UuidV7::generatedStringCreator(),
            null,
            UuidV7::class,
        )();

        if ($dateTime === null && (FastUuidExtension::$usable ?? FastUuidExtension::isUsable())) {
            try {
                return $fromGeneratedString(uuid_v7());
            } catch (UuidExceptionInterface | RandomException) {
                // This library's own code, below, creates the UUID.
            }
        }

        $sequence = $dateTime === null
            ? $this->nextForSystemTime()
            : $this->nextForDateTime($dateTime, 'Unix Epoch time UUIDs');

        $millisecond = $sequence->millisecond;
        $counter = $sequence->counter;

        return $fromGeneratedString(sprintf(
            '%08x-%04x-7%03x-%04x-%012x',
            $millisecond >> 16,
            $millisecond & 0xffff,
            $sequence->fraction,
            0x8000 | $counter >> 48,
            $counter & 0xffffffffffff,
        ));
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): UuidV7
    {
        if (strlen($identifier) === 16) {
            return new UuidV7($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): UuidV7
    {
        return $this->create(dateTime: $dateTime);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): UuidV7
    {
        if (strlen($identifier) === 32) {
            try {
                return new UuidV7($identifier);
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
    public function createFromInteger(int | string $identifier): UuidV7
    {
        /** @var UuidV7 */
        return $this->createFromIntegerInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): UuidV7
    {
        if (strlen($identifier) === 36) {
            try {
                return new UuidV7($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation');
    }

    #[Override]
    private function getVersion(): Version
    {
        return Version::UnixTime;
    }
}
