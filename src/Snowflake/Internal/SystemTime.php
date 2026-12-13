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
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\UnixTime;

use function floor;
use function intdiv;
use function sprintf;
use function var_export;

/**
 * Reads the current time from the system, in milliseconds
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final readonly class SystemTime
{
    /**
     * The count of seconds, before or after the Unix Epoch, within which the
     * microseconds of a float are sure to fit in an integer
     */
    private const float SECONDS_LIMIT = 9_000_000_000_000.0;

    private bool $hasMicrotime;

    public function __construct()
    {
        $this->hasMicrotime = function_exists('microtime');
    }

    /**
     * Returns the number of milliseconds from the Unix Epoch to the current
     * time, which is negative for a time before the Unix Epoch
     *
     * @throws TimeSourceFailure if the system does not return the current time
     *     as a count of seconds
     */
    public function milliseconds(): int
    {
        $seconds = $this->hasMicrotime ? microtime(true) : UnixTime::toSeconds(new DateTimeImmutable());

        // A float that is not a number fails both comparisons.
        if (!($seconds > -self::SECONDS_LIMIT && $seconds < self::SECONDS_LIMIT)) {
            throw new TimeSourceFailure(sprintf(
                'The system must return the current time as a count of seconds; received %s',
                var_export($seconds, true),
            ));
        }

        // The float is rounded to microseconds first, since the nearest float
        // to a count of seconds may be a little below it. On PHP 8.3, round()
        // returns a number of 1e15 or more unchanged, so it cannot round a
        // count of microseconds for a current time.
        $microseconds = (int) floor($seconds * 1_000_000 + 0.5);
        $milliseconds = intdiv($microseconds, 1000);

        // Dividing a negative number rounds toward zero, and a millisecond
        // begins at or before the time within it.
        return $microseconds % 1000 < 0 ? $milliseconds - 1 : $milliseconds;
    }
}
