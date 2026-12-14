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

/**
 * Everything the version 7 UUID and ULID factories remember from one
 * identifier to the next
 *
 * Every such factory of a process uses the one object that shared() returns,
 * so the identifiers of all of them increase together. When the fast_uuid
 * extension is loaded, the version 7 factories make the UUIDs for the system's
 * time with the extension's own counter, so those UUIDs and the ULIDs increase
 * in separate orders.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class MonotonicState
{
    private static ?self $shared = null;

    /**
     * The sequence for calls without a date-time; null until the first one
     */
    public ?MonotonicSequence $clockSequence = null;

    /**
     * The sequence for calls with a date-time; null until the first one
     */
    public ?MonotonicSequence $datedSequence = null;

    /**
     * The index in $increments of the next random number; 0 when none is left
     */
    public int $incrementIndex = 0;

    /**
     * The identifier of the process that drew the random numbers; false if it
     * cannot be read
     */
    public int | false $incrementProcessId = false;

    /**
     * Random numbers the counters increase by, indexed from 1
     *
     * @var int[]
     */
    public array $increments = [];

    /**
     * The system time last read, in microseconds since the Unix Epoch; null
     * until the first reading
     */
    public ?int $lastMicroseconds = null;

    /**
     * The identifier of the current process as it was last read; false if it
     * cannot be read, and null until the first reading
     */
    public int | false | null $processId = null;

    /**
     * Returns the state that every factory of the process uses
     */
    public static function shared(): self
    {
        return self::$shared ??= new self();
    }
}
