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
use Ramsey\Identifier\Snowflake\Internal\CountsSequences;
use Ramsey\Identifier\Snowflake\Internal\StandardFactory;
use Ramsey\Identifier\Snowflake\Internal\SystemTime;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Identifier\SnowflakeFactory;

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
    use CountsSequences;
    use StandardFactory;

    private const int MAX_SEQUENCE = 0x0fff;
    private const int MAX_TIMESTAMP = 0x1ffffffffff;
    private const int TIMESTAMP_BIT_SHIFTS = 22;

    /**
     * For performance, we'll prepare the machine ID bits and store them for
     * repeated use
     */
    private readonly int $machineIdShifted;

    private readonly SystemTime $systemTime;

    /**
     * @param int<0, max> $machineId A machine identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 1024,
     *     giving it an effective range of 0-1023 (i.e., 10 bits)
     *
     * @throws InvalidArgument when the machine identifier is negative
     */
    public function __construct(int $machineId)
    {
        if ($machineId < 0) {
            throw new InvalidArgument(sprintf(
                'The machine identifier must not be negative; received %d',
                $machineId,
            ));
        }

        // Use modular arithmetic to roll over the machine ID value at mod
        // 0x0400 (1024).
        $this->machineIdShifted = $machineId % 0x0400 << 12;
        $this->systemTime = new SystemTime();
    }

    /**
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the current time is not one a Twitter
     *     Snowflake can have
     */
    #[Override]
    public function create(): TwitterSnowflake
    {
        $milliseconds = $this->systemTime->milliseconds() - Epoch::Twitter->value;

        if ($milliseconds < 0) {
            throw new TimeSourceFailure(sprintf(
                'The current time is before %s, the first time the factory can use',
                Epoch::Twitter->toIso8601(),
            ));
        }

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new TimeSourceFailure(
                'The current time is after 2080-07-10T17:30:30.208+00:00, the last time the factory can use',
            );
        }

        return $this->createForMilliseconds($milliseconds);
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
     * @throws InvalidArgument if the date-time is not one a Twitter Snowflake
     *     can have
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the timestamp must move past the latest time
     *     a Twitter Snowflake can have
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

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new InvalidArgument(
                'Twitter Snowflakes cannot have a date-time greater than 2080-07-10T17:30:30.208+00:00',
            );
        }

        return $this->createForMilliseconds($milliseconds);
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

    /**
     * @param int $milliseconds The time of the Snowflake, in milliseconds from
     *     the Twitter epoch, which is not negative
     *
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function createForMilliseconds(int $milliseconds): TwitterSnowflake
    {
        $bits = $this->nextTimestampAndSequence(
            $milliseconds,
            self::MAX_TIMESTAMP,
            self::TIMESTAMP_BIT_SHIFTS,
            self::MAX_SEQUENCE,
        );

        // The largest timestamp leaves the highest of the 64 bits clear.
        /** @var int<0, max> $identifier */
        $identifier = $bits | $this->machineIdShifted;

        return new TwitterSnowflake($identifier);
    }
}
