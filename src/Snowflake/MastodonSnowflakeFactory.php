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
use Ramsey\Identifier\Snowflake\Internal\StandardFactory;
use Ramsey\Identifier\Snowflake\Internal\SystemTime;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Identifier\SnowflakeFactory;
use Random\RandomException;

use function bin2hex;
use function md5;
use function sprintf;
use function unpack;

/**
 * A factory that generates Snowflake identifiers for use with the Mastodon open
 * source platform for decentralized social networking
 *
 * @link https://joinmastodon.org Mastodon
 * @see MastodonSnowflake
 */
final class MastodonSnowflakeFactory implements SnowflakeFactory
{
    use StandardFactory;

    private const int MAX_TIMESTAMP = 0xffffffffffff;
    private const int SEQUENCE_STEP = 5;
    private const int TIMESTAMP_BIT_SHIFTS = 16;

    /**
     * A count that goes up for each Snowflake and stays within 16 bits, so
     * that the Snowflakes of one millisecond differ
     */
    private int $sequence = 0;

    private readonly SystemTime $systemTime;

    /**
     * @param non-empty-string | null $tableName An optional database table name
     *     to ensure different tables derive separate sequence bases
     */
    public function __construct(private readonly ?string $tableName = null)
    {
        $this->systemTime = new SystemTime();
    }

    /**
     * @throws RandomSourceFailure if PHP cannot get random bytes from the
     *     system
     * @throws TimeSourceFailure if the current time is not one a Mastodon
     *     Snowflake can have
     */
    #[Override]
    public function create(): MastodonSnowflake
    {
        $milliseconds = $this->systemTime->milliseconds();

        if ($milliseconds < 0) {
            throw new TimeSourceFailure(sprintf(
                'The current time is before %s, the first time the factory can use',
                Epoch::Mastodon->toIso8601(),
            ));
        }

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new TimeSourceFailure(
                'The current time is after 10889-08-02T05:31:50.655+00:00, the last time the factory can use',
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
    public function createFromBytes(string $identifier): MastodonSnowflake
    {
        return new MastodonSnowflake($this->convertFromBytes($identifier));
    }

    /**
     * @throws InvalidArgument if the date-time is not one a Mastodon Snowflake
     *     can have
     * @throws RandomSourceFailure if PHP cannot get random bytes from the
     *     system
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): MastodonSnowflake
    {
        $milliseconds = Time::getUnixMilliseconds($dateTime);

        if ($milliseconds < 0) {
            throw new InvalidArgument(sprintf(
                'Timestamp may not be earlier than the Mastodon epoch, %s',
                Epoch::Mastodon->toIso8601(),
            ));
        }

        if ($milliseconds > self::MAX_TIMESTAMP) {
            throw new InvalidArgument(
                'Mastodon Snowflakes cannot have a date-time greater than 10889-08-02T05:31:50.655+00:00',
            );
        }

        return $this->createForMilliseconds($milliseconds);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): MastodonSnowflake
    {
        return new MastodonSnowflake($this->convertFromHexadecimal($identifier));
    }

    /**
     * @param int<0, max> | numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): MastodonSnowflake
    {
        return new MastodonSnowflake($identifier);
    }

    /**
     * @param numeric-string $identifier
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): MastodonSnowflake
    {
        return new MastodonSnowflake($identifier);
    }

    /**
     * @param int<0, 281474976710655> $milliseconds The time of the Snowflake,
     *     in milliseconds from the Unix Epoch
     *
     * @throws RandomSourceFailure
     */
    private function createForMilliseconds(int $milliseconds): MastodonSnowflake
    {
        // A timestamp of 48 bits fills the highest of the 64 bits, so the
        // result may be a negative integer, and "%u" writes its unsigned
        // value.
        $bits = $milliseconds << self::TIMESTAMP_BIT_SHIFTS;

        try {
            $salt = random_bytes(16);
        } catch (RandomException $exception) {
            throw new RandomSourceFailure('Unable to get random bytes from the system', previous: $exception);
        }

        // Create a hash of the table name, random string (salt), and timestamp.
        $hash = md5($this->tableName . bin2hex($salt) . sprintf('%u', $bits), true);

        /** @var array{1: int<0, 65535>} $sequenceBase */
        $sequenceBase = unpack('n', $hash);

        $this->sequence = $this->sequence + self::SEQUENCE_STEP & 0xffff;

        // Add the next sequence to the base and chop the value to the last two
        // bytes.
        $bits |= $sequenceBase[1] + $this->sequence & 0xffff;

        /** @var int<0, max> | numeric-string $identifier */
        $identifier = $bits >= 0 ? $bits : sprintf('%u', $bits);

        return new MastodonSnowflake($identifier);
    }
}
