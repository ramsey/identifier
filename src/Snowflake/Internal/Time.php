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

use DateTimeImmutable;
use DateTimeInterface;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\UnixTime;

use function intdiv;
use function sprintf;

use const PHP_INT_MAX;
use const PHP_INT_MIN;

/**
 * A utility for getting the date-time from a Snowflake identifier
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class Time
{
    /**
     * The latest date-time that getUnixMilliseconds() counts exactly, in
     * milliseconds from the Unix Epoch
     */
    public const int MAX_EXACT_UNIX_MILLISECONDS = PHP_INT_MAX - PHP_INT_MAX % self::MILLISECONDS - 1;

    /**
     * The earliest date-time that getUnixMilliseconds() counts exactly, in
     * milliseconds from the Unix Epoch
     */
    public const int MIN_EXACT_UNIX_MILLISECONDS = PHP_INT_MIN - PHP_INT_MIN % self::MILLISECONDS;

    /**
     * The number of milliseconds in one second
     */
    private const int MILLISECONDS = 1000;

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns the date-time of the timestamp in the 64 bits of a Snowflake
     *
     * @param int $bits The 64 bits of the Snowflake, which are a negative
     *     integer when its value is greater than PHP_INT_MAX
     * @param int $epochOffset The number of milliseconds from the Unix Epoch to
     *     the epoch of the Snowflake
     * @param int $rightShifts The number of bits below the timestamp
     *
     * @throws InvalidArgument when the number of right shifts is negative
     */
    public static function getDateTimeForBits(int $bits, int $epochOffset, int $rightShifts): DateTimeImmutable
    {
        if ($rightShifts < 0) {
            throw new InvalidArgument(sprintf(
                'The number of right shifts must not be negative; received %d',
                $rightShifts,
            ));
        }

        if ($rightShifts > 0) {
            // PHP's right shift copies the sign bit into the bits it frees, so
            // those bits are cleared. A shift of 64 bits or more leaves zero.
            $bits = $bits >> $rightShifts & PHP_INT_MAX >> $rightShifts - 1;
        }

        // The timestamp may be greater than PHP_INT_MAX, and so may the sum of
        // the timestamp and the epoch offset. Half of the timestamp fits a
        // native integer, and the timestamp and the epoch offset are each
        // divided into seconds and milliseconds before they are added, so no
        // step leaves the range of a native integer.
        $half = $bits >> 1 & PHP_INT_MAX;
        $seconds = intdiv($half, 500) + intdiv($epochOffset, self::MILLISECONDS);
        $milliseconds = $half % 500 * 2 + ($bits & 1) + $epochOffset % self::MILLISECONDS;

        if ($milliseconds < 0) {
            $seconds--;
            $milliseconds += self::MILLISECONDS;
        } elseif ($milliseconds >= self::MILLISECONDS) {
            $seconds++;
            $milliseconds -= self::MILLISECONDS;
        }

        return UnixTime::toDateTime($seconds, $milliseconds * 1000);
    }

    /**
     * Returns the date-time that is the given number of milliseconds after the
     * Unix Epoch, or before it when the number is negative
     */
    public static function getDateTimeForUnixMilliseconds(int $milliseconds): DateTimeImmutable
    {
        $seconds = intdiv($milliseconds, self::MILLISECONDS);
        $remainder = $milliseconds % self::MILLISECONDS;

        // The remainder of a negative number is negative, and the fraction of
        // a second is counted forward from the whole second before it.
        if ($remainder < 0) {
            $seconds--;
            $remainder += self::MILLISECONDS;
        }

        return UnixTime::toDateTime($seconds, $remainder * 1000);
    }

    /**
     * Returns the number of milliseconds from the Unix Epoch to the date-time,
     * which is negative for a date-time before the Unix Epoch
     *
     * A date-time too far from the Unix Epoch to count in milliseconds as an
     * int returns the largest or the smallest int. So does a date-time in the
     * last second that an int can count.
     */
    public static function getUnixMilliseconds(DateTimeInterface $dateTime): int
    {
        $timestamp = $dateTime->getTimestamp();

        if ($timestamp > intdiv(PHP_INT_MAX, self::MILLISECONDS) - 1) {
            return PHP_INT_MAX;
        }

        if ($timestamp < intdiv(PHP_INT_MIN, self::MILLISECONDS)) {
            return PHP_INT_MIN;
        }

        // The timestamp is whole seconds, rounded down, and the fraction of a
        // second is never negative, so adding them gives the right number of
        // milliseconds on both sides of the Unix Epoch.
        return $timestamp * self::MILLISECONDS + (int) $dateTime->format('v');
    }

    /**
     * Returns true if getUnixMilliseconds() counts the date-time exactly, and
     * false if the date-time is so far from the Unix Epoch that it returns the
     * largest or the smallest int in its place
     */
    public static function hasExactUnixMilliseconds(DateTimeInterface $dateTime): bool
    {
        $timestamp = $dateTime->getTimestamp();

        return $timestamp <= intdiv(self::MAX_EXACT_UNIX_MILLISECONDS, self::MILLISECONDS)
            && $timestamp >= intdiv(self::MIN_EXACT_UNIX_MILLISECONDS, self::MILLISECONDS);
    }
}
