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
use DateTimeInterface;
use DateTimeZone;
use Override;
use Psr\Clock\ClockInterface as Clock;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Service\Clock\ClockSequence;
use Ramsey\Identifier\Service\Clock\MonotonicClockSequence;
use Ramsey\Identifier\Service\Clock\SystemClock;
use Ramsey\Identifier\Snowflake\Internal\StandardFactory;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Identifier\SnowflakeFactory;

use function max;
use function sprintf;

/**
 * A factory that generates Snowflake identifiers for use with the X (formerly
 * Twitter) social media platform
 *
 * @link https://x.com X/Twitter
 * @see TwitterSnowflake
 */
final class TwitterSnowflakeFactory implements SnowflakeFactory
{
    use StandardFactory;

    private const int TIMESTAMP_BIT_SHIFTS = 22;

    /**
     * For performance, we'll prepare the machine ID bits and store them for
     * repeated use
     */
    private readonly int $machineIdShifted;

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
     * @param int<0, max> $machineId A machine identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 1024,
     *     giving it an effective range of 0-1023 (i.e., 10 bits)
     * @param Clock $clock A clock used to provide a date-time instance;
     *     defaults to {@see SystemClock}
     * @param ClockSequence $sequence A clock sequence value to prevent
     *     collisions; defaults to {@see MonotonicClockSequence}
     *
     * @throws InvalidArgument when the machine identifier is negative
     */
    public function __construct(
        private readonly int $machineId,
        private readonly Clock $clock = new SystemClock(),
        private readonly ClockSequence $sequence = new MonotonicClockSequence(),
    ) {
        if ($this->machineId < 0) {
            throw new InvalidArgument(sprintf(
                'The machine identifier must not be negative; received %d',
                $this->machineId,
            ));
        }

        // Use modular arithmetic to roll over the machine ID value at mod
        // 0x0400 (1024).
        $this->machineIdShifted = $this->machineId % 0x0400 << 12;
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function create(): TwitterSnowflake
    {
        return $this->createFromDateTime($this->clock->now());
    }

    /**
     * @param non-empty-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): TwitterSnowflake
    {
        return new TwitterSnowflake($this->convertFromBytes($identifier));
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): TwitterSnowflake
    {
        $milliseconds = Time::getUnixMilliseconds($dateTime) - Epoch::Twitter->value;

        if ($milliseconds < 0) {
            throw new InvalidArgument(sprintf(
                'Timestamp may not be earlier than the Twitter epoch, %s',
                Epoch::Twitter->toIso8601(),
            ));
        }

        if ($milliseconds > 0x1ffffffffff) {
            throw new InvalidArgument(
                'Twitter Snowflakes cannot have a date-time greater than 2080-07-10T17:30:30.208+00:00',
            );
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
        $sequence = $this->sequence->next((string) $this->machineId, $dateTime) % 0x1000;

        $milliseconds = $this->timestamp;
        $millisecondsShifted = $milliseconds << self::TIMESTAMP_BIT_SHIFTS;

        // If the sequence is currently 0x0fff (4095), move the timestamp ahead
        // for the Snowflakes that follow, since we're rolling over.
        if ($sequence === 0x0fff) {
            $this->timestamp++;
        }

        /** @var int<0, max> $identifier */
        $identifier = $millisecondsShifted | $this->machineIdShifted | $sequence;

        return new TwitterSnowflake($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): TwitterSnowflake
    {
        return new TwitterSnowflake($this->convertFromHexadecimal($identifier));
    }

    /**
     * @param int<0, max> | numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): TwitterSnowflake
    {
        return new TwitterSnowflake($identifier);
    }

    /**
     * @param numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): TwitterSnowflake
    {
        return new TwitterSnowflake($identifier);
    }
}
