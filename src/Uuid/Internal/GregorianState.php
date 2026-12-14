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

namespace Ramsey\Identifier\Uuid\Internal;

/**
 * Everything the version 1 and version 6 UUID factories remember from one UUID
 * to the next
 *
 * Every such factory of a process uses the one object that shared() returns,
 * so the timestamps of all of them increase together. A UUID that the
 * fast_uuid extension makes from the system's time uses the extension's own
 * last timestamp and not this object's. It uses this object's clock sequence
 * only when the node is not a RandomNic and the caller passes no clock
 * sequence.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class GregorianState
{
    private static ?self $shared = null;

    /**
     * The clock sequence for UUIDs made from the system's time; null until
     * one is drawn, and again when another process is found
     *
     * @var int<0, 16383> | null
     */
    public ?int $clockSequence = null;

    /**
     * The timestamp last used for the system's time, in 100-nanosecond
     * intervals since the Gregorian epoch; -1 until the first one
     */
    public int $lastIntervals = -1;

    /**
     * The system time last read, in 100-nanosecond intervals since the
     * Gregorian epoch; null until the first reading
     */
    public ?int $lastReadIntervals = null;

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
