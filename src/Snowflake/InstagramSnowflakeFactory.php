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
use Ramsey\Identifier\Snowflake\Internal\StandardFactory;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Identifier\SnowflakeFactory;

use function max;
use function sprintf;

/**
 * A factory that generates Snowflake identifiers for use with the Instagram
 * photo and video sharing social media platform
 *
 * @link https://www.instagram.com Instagram
 * @see InstagramSnowflake
 */
final class InstagramSnowflakeFactory implements SnowflakeFactory
{
    use StandardFactory;

    private const int TIMESTAMP_BIT_SHIFTS = 23;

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
     * For performance, we'll prepare the shared ID bits and store them for
     * repeated use
     */
    private readonly int $shardIdShifted;

    /**
     * @param int<0, max> $shardId A shard identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 8192,
     *     giving it an effective range of 0-8191 (i.e., 13 bits)
     * @param Clock $clock A clock used to provide a date-time instance;
     *     defaults to {@see SystemClock}
     * @param ClockSequence $sequence A clock sequence value to prevent
     *     collisions; defaults to {@see MonotonicClockSequence}
     *
     * @throws InvalidArgument when the shard identifier is negative
     */
    public function __construct(
        private readonly int $shardId,
        private readonly Clock $clock = new SystemClock(),
        private readonly ClockSequence $sequence = new MonotonicClockSequence(),
    ) {
        if ($this->shardId < 0) {
            throw new InvalidArgument(sprintf(
                'The shard identifier must not be negative; received %d',
                $this->shardId,
            ));
        }

        // Use modular arithmetic to roll over the shard value at mod 0x2000
        // (8192).
        $this->shardIdShifted = $this->shardId % 0x2000 << 10;
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function create(): InstagramSnowflake
    {
        return $this->createFromDateTime($this->clock->now());
    }

    /**
     * @param non-empty-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): InstagramSnowflake
    {
        return new InstagramSnowflake($this->convertFromBytes($identifier));
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): InstagramSnowflake
    {
        $milliseconds = Time::getUnixMilliseconds($dateTime) - Epoch::Instagram->value;

        if ($milliseconds < 0) {
            throw new InvalidArgument(sprintf(
                'Timestamp may not be earlier than the Instagram epoch, %s',
                Epoch::Instagram->toIso8601(),
            ));
        }

        if ($milliseconds > 0x1ffffffffff) {
            throw new InvalidArgument(
                'Instagram Snowflakes cannot have a date-time greater than 2081-04-30T12:54:37.272+00:00',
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

        // Use modular arithmetic to roll over the sequence value at mod 0x0400
        // (1024).
        $sequence = $this->sequence->next((string) $this->shardId, $dateTime) % 0x0400;

        $milliseconds = $this->timestamp;
        $millisecondsShifted = $milliseconds << self::TIMESTAMP_BIT_SHIFTS;

        // If the sequence is currently 0x03ff (1023), move the timestamp ahead
        // for the Snowflakes that follow, since we're rolling over.
        if ($sequence === 0x03ff) {
            $this->timestamp++;
        }

        if ($millisecondsShifted > $milliseconds) {
            /** @var int<0, max> $identifier */
            $identifier = $millisecondsShifted | $this->shardIdShifted | $sequence;
        } else {
            /** @var non-empty-string & numeric-string $identifier */
            $identifier = (string) BigInteger::of($milliseconds)
                ->shiftedLeft(self::TIMESTAMP_BIT_SHIFTS)
                ->or($this->shardIdShifted)
                ->or($sequence);
        }

        return new InstagramSnowflake($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): InstagramSnowflake
    {
        return new InstagramSnowflake($this->convertFromHexadecimal($identifier));
    }

    /**
     * @param int<0, max> | numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): InstagramSnowflake
    {
        return new InstagramSnowflake($identifier);
    }

    /**
     * @param numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): InstagramSnowflake
    {
        return new InstagramSnowflake($identifier);
    }
}
