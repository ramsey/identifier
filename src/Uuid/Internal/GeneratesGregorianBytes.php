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

use DateTimeImmutable;
use DateTimeInterface;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\UnixTime;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Random\RandomException;

use function pack;

/**
 * Generates the 16 bytes of a version 1 or version 6 UUID, without the version
 * and the variant: a 60-bit timestamp in 100-nanosecond intervals since the
 * Gregorian epoch, a 14-bit clock sequence, and a 48-bit node
 *
 * Every class that uses this trait shares one timestamp and one clock sequence
 * in a process. A timestamp made from the system's time is always greater than
 * the one before it, whatever the system's time does: a time that is not
 * later than the last timestamp becomes the last timestamp plus one interval.
 *
 * The clock sequence is drawn once and used for every UUID made from the
 * system's time. A process created by a fork draws its own. The identifier of
 * the process is read when the system's time has moved more than 10
 * microseconds since the time was last read, so a fork that completes within 10
 * microseconds of the last call is not noticed.
 *
 * A date-time passed by the caller is used as it is, with a clock sequence
 * drawn for that call, and has no effect on the UUIDs made from the system's
 * time.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 *
 * @link https://www.rfc-editor.org/rfc/rfc9562#section-5.1 RFC 9562, section 5.1. UUID Version 1
 * @link https://www.rfc-editor.org/rfc/rfc9562#section-5.6 RFC 9562, section 5.6. UUID Version 6
 */
trait GeneratesGregorianBytes
{
    /**
     * The largest value of the 60-bit timestamp
     */
    private const int MAX_INTERVALS = 0x0fffffffffffffff;

    /**
     * The count of 100-nanosecond intervals the system's time may move,
     * forward or backward, before the identifier of the process is read
     * again: 10 microseconds
     */
    private const int PROCESS_TEST_INTERVALS = 100;

    private readonly GregorianState $gregorianState;
    private readonly bool $hasGetmypid;
    private readonly bool $hasMicrotime;

    /**
     * The node address last used, kept with its bytes since it is nearly
     * always the same one; null until the first UUID
     */
    private ?string $lastNode = null;

    private string $lastNodeBytes = '';

    /**
     * @param Nic $nic A NIC that provides the system MAC address value;
     *     defaults to {@see RandomNic}
     */
    public function __construct(private readonly Nic $nic = new RandomNic())
    {
        $this->gregorianState = GregorianState::shared();
        $this->hasGetmypid = function_exists('getmypid');
        $this->hasMicrotime = function_exists('microtime');
    }

    /**
     * Returns the bytes for the system's time, or for the date-time when the
     * caller passes one
     *
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node The
     *     node, or null for the address of the factory's NIC
     * @param int | null $clockSequence The clock sequence, of which the last 14
     *     bits are used; or null for the one the factory draws
     * @param bool $reordered True for the layout of version 6, which has the
     *     timestamp in order from its first bit to its last; false for the
     *     layout of version 1
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument if the node is not 1 to 12 hexadecimal
     *     characters, or if the date-time is before 1582-10-15 00:00:00 UTC or
     *     after the last time the timestamp can hold
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     * @throws TimeSourceFailure if the system's time is outside the range of
     *     the timestamp or is not a time at all, or if the timestamp would
     *     have to move past the end of that range
     */
    private function gregorianBytes(
        Nic | int | string | null $node,
        ?int $clockSequence,
        ?DateTimeInterface $dateTime,
        bool $reordered,
    ): string {
        if ($node === null) {
            $node = $this->nic->address();
        } elseif ($node instanceof Nic) {
            $node = $node->address();
        } else {
            $node = (new StaticNic($node))->address();
        }

        if ($node !== $this->lastNode) {
            $this->lastNodeBytes = Binary::getNodeBytes($node);
            $this->lastNode = $node;
        }

        if ($dateTime === null) {
            $intervals = $this->nextIntervals();
            $clockSequence ??= $this->gregorianState->clockSequence ??= $this->randomClockSequence();
        } else {
            $intervals = Time::getIntervalsSinceGregorianEpoch($dateTime);
            $clockSequence ??= $this->randomClockSequence();
        }

        // pack() writes the last 16 bits of the clock sequence, and the
        // variant replaces the first two of them, so the UUID has the last 14
        // bits of any integer the caller passes.
        if ($reordered) {
            // The first 48 bits of the timestamp, four bits for the version,
            // and its last 12 bits.

            /** @var non-empty-string */
            return pack('Jn', $intervals >> 12 << 16 | $intervals & 0x0fff, $clockSequence) . $this->lastNodeBytes;
        }

        // The last 32 bits of the timestamp, its middle 16 bits, four bits for
        // the version, and its first 12 bits.

        /** @var non-empty-string */
        return pack(
            'Jn',
            ($intervals & 0xffffffff) << 32 | $intervals >> 16 & 0xffff0000 | $intervals >> 48,
            $clockSequence,
        ) . $this->lastNodeBytes;
    }

    /**
     * Returns the timestamp for the system's time, and reads the identifier of
     * the process when the time has moved more than 10 microseconds since the
     * time was last read
     *
     * @throws TimeSourceFailure
     */
    private function nextIntervals(): int
    {
        $intervals = Time::getIntervalsForSeconds(
            $this->hasMicrotime ? microtime(true) : UnixTime::toSeconds(new DateTimeImmutable()),
        );

        $state = $this->gregorianState;
        $lastRead = $state->lastReadIntervals;

        if (
            $this->hasGetmypid
            && (
                $lastRead === null
                || $intervals - $lastRead > self::PROCESS_TEST_INTERVALS
                || $lastRead - $intervals > self::PROCESS_TEST_INTERVALS
            )
        ) {
            $processId = getmypid();

            // Another process drew the clock sequence, which happens after a
            // fork, so this one draws its own.
            if ($processId !== $state->processId) {
                $state->processId = $processId;
                $state->clockSequence = null;
            }
        }

        $state->lastReadIntervals = $intervals;

        if ($intervals <= $state->lastIntervals) {
            if ($state->lastIntervals === self::MAX_INTERVALS) {
                throw new TimeSourceFailure('The timestamp cannot move past 5236-03-31 21:21:00.684697 UTC');
            }

            $intervals = $state->lastIntervals + 1;
        }

        return $state->lastIntervals = $intervals;
    }

    /**
     * @return int<0, 16383>
     *
     * @throws RandomSourceFailure
     */
    private function randomClockSequence(): int
    {
        try {
            return random_int(0, 0x3fff);
        } catch (RandomException $exception) {
            throw new RandomSourceFailure('Unable to get a random number from the system', previous: $exception);
        }
    }
}
