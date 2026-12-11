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

use DateTimeInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Snowflake;
use Ramsey\Identifier\Snowflake\Internal\CountsSequences;
use Ramsey\Identifier\Snowflake\Internal\StandardFactory;
use Ramsey\Identifier\Snowflake\Internal\SystemTime;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Identifier\SnowflakeFactory;

use function sprintf;

/**
 * A factory that generates generic Snowflakes identifiers that may use any
 * epoch offset
 *
 * @see GenericSnowflake
 */
final class GenericSnowflakeFactory implements SnowflakeFactory
{
    use CountsSequences;
    use StandardFactory;

    private const int MAX_SEQUENCE = 0x0fff;
    private const int MAX_TIMESTAMP = 0x3ffffffffff;
    private const int TIMESTAMP_BIT_SHIFTS = 22;

    /**
     * For performance, we'll prepare the node ID bits and store for later use
     */
    private readonly int $nodeIdShifted;

    private readonly SystemTime $systemTime;

    private readonly int $epochOffset;

    /**
     * @param int<0, max> $nodeId A node identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 1024,
     *     giving it an effective range of 0-1023 (i.e., 10 bits)
     * @param Epoch | int $epochOffset The offset from the Unix Epoch in
     *     milliseconds to use when creating Snowflake identifiers
     *
     * @throws InvalidArgument when the node identifier is negative
     */
    public function __construct(
        int $nodeId,
        Epoch | int $epochOffset,
    ) {
        if ($nodeId < 0) {
            throw new InvalidArgument(sprintf(
                'The node identifier must not be negative; received %d',
                $nodeId,
            ));
        }

        // Use modular arithmetic to roll over the node value at mod 0x0400
        // (1024).
        $this->nodeIdShifted = $nodeId % 0x0400 << 12;
        $this->epochOffset = $epochOffset instanceof Epoch ? $epochOffset->value : $epochOffset;
        $this->systemTime = new SystemTime();
    }

    /**
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the current time is not one a Snowflake of
     *     this epoch can have
     */
    #[Override]
    public function create(): Snowflake
    {
        $now = $this->systemTime->milliseconds();

        if ($now < $this->epochOffset) {
            throw new TimeSourceFailure(sprintf(
                'The current time is before %s, the first time the factory can use',
                Time::getDateTimeForUnixMilliseconds($this->epochOffset)->format(DateTimeInterface::RFC3339_EXTENDED),
            ));
        }

        // The time is compared with the epoch before the epoch is subtracted
        // from it, since the difference of the two may not fit in an integer.
        if ($this->epochOffset < $now - self::MAX_TIMESTAMP) {
            throw new TimeSourceFailure(sprintf(
                'The current time is after %s, the last time the factory can use',
                Time::getDateTimeForUnixMilliseconds($this->epochOffset + self::MAX_TIMESTAMP)
                    ->format(DateTimeInterface::RFC3339_EXTENDED),
            ));
        }

        return $this->createForMilliseconds($now - $this->epochOffset);
    }

    /**
     * @param non-empty-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): Snowflake
    {
        return new GenericSnowflake($this->convertFromBytes($identifier), $this->epochOffset);
    }

    /**
     * @throws InvalidArgument if the date-time is not one a Snowflake of this
     *     epoch can have
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the timestamp must move past the latest time
     *     a Snowflake of this epoch can have
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): Snowflake
    {
        $milliseconds = Time::getUnixMilliseconds($dateTime) - $this->epochOffset;
        $isExact = Time::hasExactUnixMilliseconds($dateTime);

        // A date-time too early to count exactly is earlier than every epoch
        // that can be counted exactly.
        if ($milliseconds < 0 && ($isExact || $this->epochOffset >= Time::MIN_EXACT_UNIX_MILLISECONDS)) {
            throw new InvalidArgument(sprintf(
                'Timestamp may not be earlier than the epoch, %s',
                Time::getDateTimeForUnixMilliseconds($this->epochOffset)->format(DateTimeInterface::RFC3339_EXTENDED),
            ));
        }

        // A date-time too late to count exactly is later than every latest
        // date-time that can be counted exactly.
        if (
            $milliseconds > self::MAX_TIMESTAMP
            && ($isExact || $this->epochOffset <= Time::MAX_EXACT_UNIX_MILLISECONDS - self::MAX_TIMESTAMP)
        ) {
            $maxDateTime = Time::getDateTimeForUnixMilliseconds(self::MAX_TIMESTAMP + $this->epochOffset);

            throw new InvalidArgument(sprintf(
                'Snowflakes with epoch offset %d cannot have a date-time greater than %s',
                $this->epochOffset,
                $maxDateTime->format(DateTimeInterface::RFC3339_EXTENDED),
            ));
        }

        // The count of a date-time this far from the Unix Epoch is not its true
        // count, so it must not become the timestamp of a snowflake.
        if (!$isExact) {
            throw new InvalidArgument(sprintf(
                'The date-time %s is too far from the Unix Epoch to count in milliseconds',
                $dateTime->format(DateTimeInterface::RFC3339_EXTENDED),
            ));
        }

        return $this->createForMilliseconds($milliseconds);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): Snowflake
    {
        return new GenericSnowflake($this->convertFromHexadecimal($identifier), $this->epochOffset);
    }

    /**
     * @param int<0, max> | numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): Snowflake
    {
        return new GenericSnowflake($identifier, $this->epochOffset);
    }

    /**
     * @param numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): Snowflake
    {
        return new GenericSnowflake($identifier, $this->epochOffset);
    }

    /**
     * @param int $milliseconds The time of the Snowflake, in milliseconds from
     *     the epoch, which is not negative
     *
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function createForMilliseconds(int $milliseconds): Snowflake
    {
        $bits = $this->nextTimestampAndSequence(
            $milliseconds,
            self::MAX_TIMESTAMP,
            self::TIMESTAMP_BIT_SHIFTS,
            self::MAX_SEQUENCE,
        ) | $this->nodeIdShifted;

        // A value greater than PHP_INT_MAX is a negative integer here, and
        // its unsigned value is a string of decimal digits.
        /** @var int<0, max> | numeric-string $identifier */
        $identifier = $bits >= 0 ? $bits : sprintf('%u', $bits);

        return new GenericSnowflake($identifier, $this->epochOffset);
    }
}
