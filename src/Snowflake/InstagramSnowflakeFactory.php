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
 * A factory that generates Snowflake identifiers for use with the Instagram
 * photo and video sharing social media platform
 *
 * @link https://www.instagram.com Instagram
 * @see InstagramSnowflake
 */
final class InstagramSnowflakeFactory implements SnowflakeFactory
{
    use CountsSequences;
    use StandardFactory;

    private const int MAX_SEQUENCE = 0x03ff;
    private const int MAX_TIMESTAMP = 0x1ffffffffff;
    private const int TIMESTAMP_BIT_SHIFTS = 23;

    /**
     * For performance, we'll prepare the shared ID bits and store them for
     * repeated use
     */
    private readonly int $shardIdShifted;

    private readonly SystemTime $systemTime;

    /**
     * @param int<0, max> $shardId A shard identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 8192,
     *     giving it an effective range of 0-8191 (i.e., 13 bits)
     *
     * @throws InvalidArgument when the shard identifier is negative
     */
    public function __construct(
        int $shardId,
    ) {
        if ($shardId < 0) {
            throw new InvalidArgument(sprintf(
                'The shard identifier must not be negative; received %d',
                $shardId,
            ));
        }

        // Use modular arithmetic to roll over the shard value at mod 0x2000
        // (8192).
        $this->shardIdShifted = $shardId % 0x2000 << 10;
        $this->systemTime = new SystemTime();
    }

    /**
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the current time is not one an Instagram
     *     Snowflake can have
     */
    #[Override]
    public function create(): InstagramSnowflake
    {
        $milliseconds = $this->systemTime->milliseconds() - Epoch::Instagram->value;

        if ($milliseconds < 0) {
            throw new TimeSourceFailure(sprintf(
                'The current time is before %s, the first time the factory can use',
                Epoch::Instagram->toIso8601(),
            ));
        }

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new TimeSourceFailure(
                'The current time is after 2081-04-30T12:54:37.272+00:00, the last time the factory can use',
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
    public function createFromBytes(string $identifier): InstagramSnowflake
    {
        return new InstagramSnowflake($this->convertFromBytes($identifier));
    }

    /**
     * @throws InvalidArgument if the date-time is not one an Instagram
     *     Snowflake can have
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the timestamp must move past the latest time
     *     an Instagram Snowflake can have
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

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new InvalidArgument(
                'Instagram Snowflakes cannot have a date-time greater than 2081-04-30T12:54:37.272+00:00',
            );
        }

        return $this->createForMilliseconds($milliseconds);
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

    /**
     * @param int $milliseconds The time of the Snowflake, in milliseconds from
     *     the Instagram epoch, which is not negative
     *
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function createForMilliseconds(int $milliseconds): InstagramSnowflake
    {
        $bits = $this->nextTimestampAndSequence(
            $milliseconds,
            self::MAX_TIMESTAMP,
            self::TIMESTAMP_BIT_SHIFTS,
            self::MAX_SEQUENCE,
        ) | $this->shardIdShifted;

        // A value greater than PHP_INT_MAX is a negative integer here, and
        // its unsigned value is a string of decimal digits.
        /** @var int<0, max> | numeric-string $identifier */
        $identifier = $bits >= 0 ? $bits : sprintf('%u', $bits);

        return new InstagramSnowflake($identifier);
    }
}
