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

namespace Ramsey\Identifier\Snowflake\Internal;

use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Random\RandomException;

use function array_key_first;
use function count;
use function max;

/**
 * Provides the timestamp and the sequence value of each Snowflake a factory
 * creates
 *
 * A factory counts the Snowflakes of each millisecond, so that those of one
 * millisecond differ, and it moves the timestamp one millisecond ahead when
 * the count of a millisecond reaches its largest value, so that each Snowflake
 * is greater than the one before it.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait CountsSequences
{
    /**
     * The number of milliseconds a factory holds a sequence value for
     */
    private const int MILLISECONDS_HELD = 100;

    /**
     * The earliest timestamp the next Snowflake may have when the time does not
     * move backward, in milliseconds from the epoch
     *
     * This is one millisecond ahead of the last timestamp when the last
     * Snowflake had the largest sequence value, and the timestamp stays there
     * until the time passes it.
     */
    private int $earliestTimestamp = 0;

    /**
     * The time given for the last Snowflake, in milliseconds from the epoch
     */
    private int $lastMilliseconds = 0;

    /**
     * The last sequence value of each millisecond, from the one that was first
     * used the longest time ago to the one that was first used most recently
     *
     * @var array<int, int>
     */
    private array $sequences = [];

    /**
     * Returns the bits of the timestamp and the sequence value of the next
     * Snowflake
     *
     * The sequence value of a millisecond begins at a random number and goes
     * up by one for each Snowflake, returning to zero after the largest value.
     *
     * @param int $milliseconds The time of the Snowflake, in milliseconds from
     *     the epoch, which is not negative
     * @param int<0, max> $maxTimestamp The largest timestamp of a Snowflake
     * @param int<1, 63> $timestampShifts The number of bits below the timestamp
     * @param int<0, max> $maxSequence The largest sequence value, which is one
     *     less than a power of two
     *
     * @return int The timestamp, moved left by the number of bits below it,
     *     with the sequence value in the lowest bits; this is a negative
     *     integer when the highest of the 64 bits is set
     *
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the timestamp must move past the largest
     *     timestamp
     */
    private function nextTimestampAndSequence(
        int $milliseconds,
        int $maxTimestamp,
        int $timestampShifts,
        int $maxSequence,
    ): int {
        // The timestamp returns to the time once the time passes it. A time
        // earlier than the one given before it is used as given.
        $timestamp = $milliseconds < $this->lastMilliseconds
            ? $milliseconds
            : max($milliseconds, $this->earliestTimestamp);

        if ($timestamp > $maxTimestamp) {
            throw new TimeSourceFailure(
                'The timestamp cannot move past the latest time a Snowflake of this kind can have',
            );
        }

        $sequence = $this->sequences[$timestamp] ?? null;

        if ($sequence !== null) {
            $sequence = $sequence + 1 & $maxSequence;
        } else {
            try {
                $sequence = random_int(0, $maxSequence);
            } catch (RandomException $exception) {
                throw new RandomSourceFailure('Unable to get a random number from the system', previous: $exception);
            }

            if (count($this->sequences) >= self::MILLISECONDS_HELD) {
                unset($this->sequences[array_key_first($this->sequences)]);
            }
        }

        $this->sequences[$timestamp] = $sequence;
        $this->lastMilliseconds = $milliseconds;
        $this->earliestTimestamp = $sequence === $maxSequence ? $timestamp + 1 : $timestamp;

        return $timestamp << $timestampShifts | $sequence;
    }
}
