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
use FastUuid\Exception\UuidExceptionInterface;
use FastUuid\Uuid as FastUuid;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Internal\UnixTime;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Random\RandomException;

use function bin2hex;
use function in_array;
use function sprintf;
use function strcasecmp;
use function strtolower;

use const PHP_SAPI;

/**
 * Generates the standard string representation of a version 1 or version 6
 * UUID: a 60-bit timestamp in 100-nanosecond intervals since the Gregorian
 * epoch, a 14-bit clock sequence, and a 48-bit node
 *
 * When the fast_uuid extension is loaded, it makes the UUID, except a version 6
 * UUID for a date-time from the caller. For the UUIDs it makes from the
 * system's time, the extension keeps one last timestamp of its own. For a UUID
 * it makes with a RandomNic or for a date-time, and without a clock sequence
 * from the caller, the extension draws a clock sequence. For any other UUID it
 * makes without one from the caller, this library passes the clock sequence it
 * keeps for the process, after it reads the identifier of the process. The rest
 * of this description is of what this library does without the extension.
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
trait GeneratesGregorianString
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

    /**
     * True when getmypid() exists and this process may fork, so that a fork
     * can be noticed by reading the identifier of the process
     */
    private readonly bool $readsProcessId;

    private readonly bool $hasMicrotime;

    /**
     * The node address last converted, kept with its 12 hexadecimal characters
     * since it is nearly always the same one; null until the first conversion
     */
    private ?string $lastNode = null;

    private string $lastNodeHexadecimal = '';

    /**
     * @param Nic $nic A NIC that provides the system MAC address value;
     *     defaults to {@see RandomNic}
     */
    public function __construct(private readonly Nic $nic = new RandomNic())
    {
        $this->gregorianState = GregorianState::shared();
        $this->readsProcessId = function_exists('getmypid') && self::mayFork();
        $this->hasMicrotime = function_exists('microtime');
    }

    /**
     * Returns the string for the system's time, or for the date-time when the
     * caller passes one
     *
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node The
     *     node, or null for the address of the factory's NIC; the fast_uuid
     *     extension draws its own node when the node is a RandomNic, whether
     *     the caller passes it or it is the factory's NIC
     * @param int | null $clockSequence The clock sequence, of which the last 14
     *     bits are used; or null for the one this library keeps for the
     *     process, or for one drawn for this UUID when there is a date-time or
     *     when the fast_uuid extension draws the node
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
    private function gregorianString(
        Nic | int | string | null $node,
        ?int $clockSequence,
        ?DateTimeInterface $dateTime,
        bool $reordered,
    ): string {
        $node ??= $this->nic;

        // A RandomNic is asked for its address only when this library makes the
        // UUID, since the extension draws its own random node.
        $isRandomNode = $node instanceof RandomNic;

        if (!$isRandomNode) {
            $this->keepNode($node instanceof Nic ? $node->address() : (new StaticNic($node))->address());
        }

        // The fast_uuid extension has no function for version 6 with date-time.
        if ((FastUuidExtension::$usable ?? FastUuidExtension::isUsable()) && !($reordered && $dateTime !== null)) {
            $string = $this->gregorianStringFromExtension(
                $isRandomNode ? null : $this->lastNodeHexadecimal,
                $clockSequence,
                $dateTime,
                $reordered,
            );

            if ($string !== null) {
                return $string;
            }
        }

        if ($isRandomNode) {
            $this->keepNode($node->address());
        }

        if ($dateTime === null) {
            $intervals = $this->nextIntervals();
            $clockSequence ??= $this->gregorianState->clockSequence ??= $this->randomClockSequence();
        } else {
            $intervals = Time::getIntervalsSinceGregorianEpoch($dateTime);
            $clockSequence ??= $this->randomClockSequence();
        }

        // The fourth group is the two bits of the variant and then the last 14
        // bits of any integer the caller passes as the clock sequence.
        if ($reordered) {
            // The first 32 bits of the timestamp, its next 16 bits, and the
            // version followed by the last 12 bits of the timestamp.

            /** @var non-empty-string */
            return sprintf(
                '%08x-%04x-6%03x-%04x-',
                $intervals >> 28,
                $intervals >> 12 & 0xffff,
                $intervals & 0x0fff,
                $clockSequence & 0x3fff | 0x8000,
            ) . $this->lastNodeHexadecimal;
        }

        // The last 32 bits of the timestamp, its middle 16 bits, and the
        // version followed by the first 12 bits of the timestamp.

        /** @var non-empty-string */
        return sprintf(
            '%08x-%04x-1%03x-%04x-',
            $intervals & 0xffffffff,
            $intervals >> 32 & 0xffff,
            $intervals >> 48,
            $clockSequence & 0x3fff | 0x8000,
        ) . $this->lastNodeHexadecimal;
    }

    /**
     * Returns the string that the fast_uuid extension makes, or null when the
     * extension throws
     *
     * When the caller passes no clock sequence, the fast_uuid extension draws
     * one for a random node or a date-time; otherwise this method passes the
     * one that this library keeps for the process.
     *
     * @param string | null $node The 12 hexadecimal characters of the node, or
     *     null for a random node, which the extension draws
     * @param int | null $clockSequence The clock sequence, of which the last 14
     *     bits are used; or null when the caller passes none
     *
     * @return non-empty-string | null
     *
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     */
    private function gregorianStringFromExtension(
        ?string $node,
        ?int $clockSequence,
        ?DateTimeInterface $dateTime,
        bool $reordered,
    ): ?string {
        // Other UUIDs made with this node may come from other processes, so each
        // process uses its own clock sequence. The draw is outside the try,
        // since RandomSourceFailure is a RandomException and the catch would
        // hide it.
        if ($node !== null && $clockSequence === null && $dateTime === null) {
            $this->forgetClockSequenceOfAnotherProcess();
            $clockSequence = $this->gregorianState->clockSequence ??= $this->randomClockSequence();
        }

        // The extension refuses a clock sequence of more than 14 bits.
        if ($clockSequence !== null) {
            $clockSequence &= 0x3fff;
        }

        try {
            if ($dateTime !== null) {
                return FastUuid::fromDateTime($dateTime, $node, $clockSequence)->toString();
            }

            if ($node === null && $clockSequence === null) {
                return $reordered ? uuid_v6() : uuid_v1();
            }

            return $reordered
                ? FastUuid::uuid6($node, $clockSequence)->toString()
                : FastUuid::uuid1($node, $clockSequence)->toString();
        } catch (UuidExceptionInterface | RandomException) {
            return null;
        }
    }

    /**
     * Keeps the node address and its 12 hexadecimal characters, since the
     * address is nearly always the same one
     *
     * @throws InvalidArgument if the node is not 1 to 12 hexadecimal
     *     characters
     */
    private function keepNode(string $node): void
    {
        if ($node !== $this->lastNode) {
            $this->lastNodeHexadecimal = bin2hex(Binary::getNodeBytes($node));
            $this->lastNode = $node;
        }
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
            $lastRead === null
            || $intervals - $lastRead > self::PROCESS_TEST_INTERVALS
            || $lastRead - $intervals > self::PROCESS_TEST_INTERVALS
        ) {
            $this->forgetClockSequenceOfAnotherProcess();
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
     * Reads the identifier of the process, and forgets the clock sequence when
     * another process drew it, which happens after a fork, so that this process
     * draws its own
     *
     * Does nothing where getmypid() does not exist or this process cannot fork.
     */
    private function forgetClockSequenceOfAnotherProcess(): void
    {
        if (!$this->readsProcessId) {
            return;
        }

        $processId = getmypid();
        $state = $this->gregorianState;

        if ($processId !== $state->processId) {
            $state->processId = $processId;
            $state->clockSequence = null;
        }
    }

    /**
     * Returns true when this process may fork while a script runs: through
     * pcntl, through FFI, or under Swoole or OpenSwoole
     */
    private static function mayFork(): bool
    {
        return function_exists('pcntl_fork')
            || function_exists('pcntl_rfork')
            || function_exists('pcntl_forkx')
            || extension_loaded('swoole')
            || extension_loaded('openswoole')
            || self::mayUseFfi();
    }

    /**
     * Returns true when a script may call C functions through FFI, which can
     * fork the process
     *
     * PHP reads ffi.enable as "preload" or as a boolean. With "preload", FFI
     * works on the command line and in preloaded code. The setting does not
     * exist when FFI is not loaded.
     */
    private static function mayUseFfi(): bool
    {
        $enable = ini_get('ffi.enable');

        if ($enable === false) {
            return false;
        }

        if (strcasecmp($enable, 'preload') === 0) {
            return PHP_SAPI === 'cli' || (string) ini_get('opcache.preload') !== '';
        }

        return in_array(strtolower($enable), ['on', 'true', 'yes'], true) || (int) $enable !== 0;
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
