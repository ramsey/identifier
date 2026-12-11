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
 * A factory that generates Snowflake identifiers for use with the Discord
 * voice, text, and streaming video platform
 *
 * @link https://discord.com Discord
 * @see DiscordSnowflake
 */
final class DiscordSnowflakeFactory implements SnowflakeFactory
{
    use CountsSequences;
    use StandardFactory;

    private const int MAX_SEQUENCE = 0x0fff;
    private const int MAX_TIMESTAMP = 0x3ffffffffff;
    private const int TIMESTAMP_BIT_SHIFTS = 22;

    /**
     * For performance, we'll prepare the worker and process ID bits and store
     * them for repeated use
     */
    private readonly int $workerProcessIdShifted;

    private readonly SystemTime $systemTime;

    /**
     * @param int<0, max> $workerId A worker identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 32, giving
     *     it an effective range of 0-31 (i.e., 5 bits)
     * @param int<0, max> $processId A process identifier to use when creating
     *     Snowflakes; we take the modulo of this integer divided by 32, giving
     *     it an effective range of 0-31 (i.e., 5 bits)
     *
     * @throws InvalidArgument when the worker or process identifier is negative
     */
    public function __construct(
        int $workerId,
        int $processId,
    ) {
        if ($workerId < 0) {
            throw new InvalidArgument(sprintf(
                'The worker identifier must not be negative; received %d',
                $workerId,
            ));
        }

        if ($processId < 0) {
            throw new InvalidArgument(sprintf(
                'The process identifier must not be negative; received %d',
                $processId,
            ));
        }

        // Use modular arithmetic to roll over the worker and process IDs at mod
        // 0x20 (32).
        $this->workerProcessIdShifted = $workerId % 0x20 << 17 | $processId % 0x20 << 12;
        $this->systemTime = new SystemTime();
    }

    /**
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the current time is not one a Discord
     *     Snowflake can have
     */
    #[Override]
    public function create(): DiscordSnowflake
    {
        $milliseconds = $this->systemTime->milliseconds() - Epoch::Discord->value;

        if ($milliseconds < 0) {
            throw new TimeSourceFailure(sprintf(
                'The current time is before %s, the first time the factory can use',
                Epoch::Discord->toIso8601(),
            ));
        }

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new TimeSourceFailure(
                'The current time is after 2154-05-15T07:35:11.103+00:00, the last time the factory can use',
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
    public function createFromBytes(string $identifier): DiscordSnowflake
    {
        return new DiscordSnowflake($this->convertFromBytes($identifier));
    }

    /**
     * @throws InvalidArgument if the date-time is not one a Discord Snowflake
     *     can have
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the timestamp must move past the latest time
     *     a Discord Snowflake can have
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): DiscordSnowflake
    {
        $milliseconds = Time::getUnixMilliseconds($dateTime) - Epoch::Discord->value;

        if ($milliseconds < 0) {
            throw new InvalidArgument(sprintf(
                'Timestamp may not be earlier than the Discord epoch, %s',
                Epoch::Discord->toIso8601(),
            ));
        }

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new InvalidArgument(
                'Discord Snowflakes cannot have a date-time greater than 2154-05-15T07:35:11.103+00:00',
            );
        }

        return $this->createForMilliseconds($milliseconds);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): DiscordSnowflake
    {
        return new DiscordSnowflake($this->convertFromHexadecimal($identifier));
    }

    /**
     * @param int<0, max> | numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): DiscordSnowflake
    {
        return new DiscordSnowflake($identifier);
    }

    /**
     * @param numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): DiscordSnowflake
    {
        return new DiscordSnowflake($identifier);
    }

    /**
     * @param int $milliseconds The time of the Snowflake, in milliseconds from
     *     the Discord epoch, which is not negative
     *
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function createForMilliseconds(int $milliseconds): DiscordSnowflake
    {
        $bits = $this->nextTimestampAndSequence(
            $milliseconds,
            self::MAX_TIMESTAMP,
            self::TIMESTAMP_BIT_SHIFTS,
            self::MAX_SEQUENCE,
        ) | $this->workerProcessIdShifted;

        // A value greater than PHP_INT_MAX is a negative integer here, and
        // its unsigned value is a string of decimal digits.
        /** @var int<0, max> | numeric-string $identifier */
        $identifier = $bits >= 0 ? $bits : sprintf('%u', $bits);

        return new DiscordSnowflake($identifier);
    }
}
