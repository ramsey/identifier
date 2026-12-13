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

namespace Ramsey\Identifier\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use Ramsey\Identifier\Exception\InvalidArgument;

use function sprintf;

use const PHP_VERSION_ID;

/**
 * Converts between Unix timestamps and date-time objects
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class UnixTime
{
    private static ?DateTimeImmutable $epoch = null;

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns the date-time that is the given number of seconds and
     * microseconds after the Unix Epoch, in UTC
     *
     * @param int $seconds The whole seconds since the Unix Epoch; a negative
     *     number is a time before it
     * @param int $microseconds The microseconds to add to the seconds, from 0
     *     to 999999
     *
     * @throws InvalidArgument when the microseconds are not 0 to 999999
     */
    public static function toDateTime(int $seconds, int $microseconds): DateTimeImmutable
    {
        if ($microseconds < 0 || $microseconds > 999999) {
            throw new InvalidArgument(sprintf('The microseconds must be 0 to 999999; received %d', $microseconds));
        }

        // Seconds greater than 59 run over into the minutes, the hours, and
        // the date, so the time needs no string for PHP to parse.
        return (self::$epoch ??= new DateTimeImmutable('@0'))->setTime(0, 0, $seconds, $microseconds);
    }

    /**
     * Returns the number of seconds from the Unix Epoch to the given
     * date-time, with its microseconds as the fraction, as microtime() returns
     * the current time
     *
     * The number is negative for a date-time before the Unix Epoch.
     */
    public static function toSeconds(DateTimeInterface $dateTime): float
    {
        // The microseconds are those after the whole second of the timestamp,
        // also for a date-time before the Unix Epoch, where the timestamp is
        // negative. So the two are added, not joined as digits.
        $microseconds = PHP_VERSION_ID >= 80400 ? $dateTime->getMicrosecond() : (int) $dateTime->format('u');

        return ($dateTime->getTimestamp() * 1_000_000 + $microseconds) / 1_000_000;
    }
}
