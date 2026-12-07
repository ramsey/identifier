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

use Brick\Math\BigInteger;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Override;
use Psr\Clock\ClockInterface as Clock;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Service\Clock\ClockSequence;
use Ramsey\Identifier\Service\Clock\MonotonicClockSequence;
use Ramsey\Identifier\Service\Clock\SystemClock;
use Ramsey\Identifier\Snowflake;
use Ramsey\Identifier\Snowflake\Internal\StandardFactory;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Identifier\SnowflakeFactory;

use function max;
use function sprintf;

/**
 * A factory that generates generic Snowflakes identifiers that may use any
 * epoch offset
 *
 * @see GenericSnowflake
 */
final class GenericSnowflakeFactory implements SnowflakeFactory
{
    use StandardFactory;

    private const int TIMESTAMP_BIT_SHIFTS = 22;

    /**
     * The time given for the last Snowflake, in milliseconds from the epoch
     */
    private int $lastMilliseconds = 0;

    /**
     * The timestamp of the last Snowflake, in milliseconds from the epoch, or
     * one more when that Snowflake had the largest sequence value
     *
     * The timestamp moves ahead of the time when the sequence value rolls
     * over, so that the values are monotonically increasing. It stays there
     * until the time passes it.
     */
    private int $timestamp = 0;

    /**
     * For performance, we'll prepare the node ID bits and store for later use
     */
    private readonly int $nodeIdShifted;

    private readonly int $epochOffset;

    /**
     * @param int<0, max> $nodeId A node identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 1024,
     *     giving it an effective range of 0-1023 (i.e., 10 bits)
     * @param Epoch | int $epochOffset The offset from the Unix Epoch in
     *     milliseconds to use when creating Snowflake identifiers
     * @param Clock $clock A clock used to provide a date-time instance;
     *     defaults to {@see SystemClock}
     * @param ClockSequence $sequence A clock sequence value to prevent
     *     collisions; defaults to {@see MonotonicClockSequence}
     *
     * @throws InvalidArgument when the node identifier is negative
     */
    public function __construct(
        private readonly int $nodeId,
        Epoch | int $epochOffset,
        private readonly Clock $clock = new SystemClock(),
        private readonly ClockSequence $sequence = new MonotonicClockSequence(),
    ) {
        if ($this->nodeId < 0) {
            throw new InvalidArgument(sprintf(
                'The node identifier must not be negative; received %d',
                $this->nodeId,
            ));
        }

        // Use modular arithmetic to roll over the node value at mod 0x0400
        // (1024).
        $this->nodeIdShifted = $this->nodeId % 0x0400 << 12;
        $this->epochOffset = $epochOffset instanceof Epoch ? $epochOffset->value : $epochOffset;
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function create(): Snowflake
    {
        return $this->createFromDateTime($this->clock->now());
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
     * @throws InvalidArgument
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
            $milliseconds > 0x3ffffffffff
            && ($isExact || $this->epochOffset <= Time::MAX_EXACT_UNIX_MILLISECONDS - 0x3ffffffffff)
        ) {
            $maxDateTime = Time::getDateTimeForUnixMilliseconds(0x3ffffffffff + $this->epochOffset);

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

        // The timestamp returns to the time once the time passes it. A time
        // earlier than the one given before it is used as given.
        $this->timestamp = $milliseconds < $this->lastMilliseconds
            ? $milliseconds
            : max($milliseconds, $this->timestamp);

        $this->lastMilliseconds = $milliseconds;

        // The sequence counts the Snowflakes of the timestamp's millisecond,
        // which is later than the date-time's when the timestamp is ahead.
        if ($this->timestamp !== $milliseconds) {
            $dateTime = DateTimeImmutable::createFromInterface($dateTime)
                ->setTimezone(new DateTimeZone('UTC'))
                ->modify(sprintf('+%d milliseconds', $this->timestamp - $milliseconds));
        }

        // Use modular arithmetic to roll over the sequence value at mod 0x1000
        // (4096).
        $sequence = $this->sequence->next((string) $this->nodeId, $dateTime) % 0x1000;

        $milliseconds = $this->timestamp;
        $millisecondsShifted = $milliseconds << self::TIMESTAMP_BIT_SHIFTS;

        // If the sequence is currently 0x0fff (4095), move the timestamp ahead
        // for the Snowflakes that follow, since we're rolling over.
        if ($sequence === 0x0fff) {
            $this->timestamp++;
        }

        if ($millisecondsShifted > $milliseconds) {
            /** @var int<0, max> $identifier */
            $identifier = $millisecondsShifted | $this->nodeIdShifted | $sequence;
        } else {
            /** @var non-empty-string & numeric-string $identifier */
            $identifier = (string) BigInteger::of($milliseconds)
                ->shiftedLeft(self::TIMESTAMP_BIT_SHIFTS)
                ->or($this->nodeIdShifted)
                ->or($sequence);
        }

        return new GenericSnowflake($identifier, $this->epochOffset);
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
}
