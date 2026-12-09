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
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Random\RandomException;

use function floor;
use function intdiv;
use function pack;
use function sprintf;
use function unpack;
use function var_export;

use const PHP_VERSION_ID;

/**
 * Generates 16 bytes that hold a 48-bit timestamp in milliseconds since the
 * Unix Epoch, a 12-bit fraction of the millisecond, and a 62-bit counter that
 * starts at a random value
 *
 * The fraction follows RFC 9562 section 6.2, method 3: the part of the time
 * below one millisecond, multiplied by 4096 and rounded down. The counter
 * follows method 2 of the same section.
 *
 * Bytes generated in one process without a date-time always increase, whatever
 * the system's time does. Bytes generated for the same date-time, in one call
 * after another, always increase too. A date-time passed to one call has no
 * effect on the calls made without one.
 *
 * The four bits before the fraction and the two bits before the counter are
 * zero. They are where a version 7 UUID has its version and its variant.
 *
 * Every class that uses this trait shares one timestamp and one counter in a
 * process, so the bytes of all of them increase together.
 *
 * A process created by a fork starts a new counter. The identifier of the
 * process is read when the system's time has moved more than 10 microseconds
 * since the time was last read, so a fork that completes within 10 microseconds
 * of the last call is not noticed.
 *
 * Code and concepts within this trait are borrowed from the symfony/uid package
 * and are used under the terms of the MIT license distributed with symfony/uid.
 *
 * symfony/uid is copyright (c) Fabien Potencier.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 *
 * @link https://www.rfc-editor.org/rfc/rfc9562#section-6.2 RFC 9562, section 6.2. Monotonicity and Counters
 * @link https://symfony.com/components/Uid Symfony Uid component
 * @link https://github.com/symfony/uid/blob/v7.2.0/UuidV7.php Symfony UuidV7 class
 * @link https://github.com/symfony/uid/blob/7.2/LICENSE MIT License
 */
trait GeneratesMonotonicBytes
{
    /**
     * The number of random bytes that make one batch of 21 numbers
     */
    private const int BATCH_LENGTH = 64;

    /**
     * The largest value of the 62-bit counter
     */
    private const int MAX_COUNTER = 0x3fffffffffffffff;

    /**
     * The largest value of the 12-bit fraction of a millisecond
     */
    private const int MAX_FRACTION = 0x0fff;

    /**
     * The largest count of milliseconds since the Unix Epoch that fits in the
     * 48-bit timestamp
     */
    private const int MAX_MILLISECOND = 0x0000ffffffffffff;

    /**
     * The whole seconds of the largest count of milliseconds
     */
    private const int MAX_SECOND = 281474976710;

    /**
     * The count of microseconds the system's time may move, forward or
     * backward, before the identifier of the process is read again
     */
    private const int PROCESS_TEST_INTERVAL = 10;

    /**
     * A count of seconds, far outside the range of the timestamp, below which
     * the microseconds of a float are sure to fit in an integer
     */
    private const float SECONDS_LIMIT = 9_000_000_000_000.0;

    private readonly bool $hasGetmypid;
    private readonly bool $hasMicrotime;
    private readonly MonotonicState $monotonicState;

    public function __construct()
    {
        $this->hasGetmypid = function_exists('getmypid');
        $this->hasMicrotime = function_exists('microtime');
        $this->monotonicState = MonotonicState::shared();
    }

    /**
     * Returns the bytes for the system's time
     *
     * @return non-empty-string
     *
     * @throws RandomSourceFailure if PHP cannot get random bytes from the
     *     system
     * @throws TimeSourceFailure if the system's time is after 10889-08-02
     *     05:31:50.655 UTC, is before 1970-01-01 00:00:00.000 UTC when no
     *     earlier call set a time to continue from, or is not a time at all;
     *     or if the timestamp would have to move past the end of that range
     */
    private function monotonicBytes(): string
    {
        $sequence = $this->nextForSystemTime();

        // The first number is the timestamp, four zero bits, and the fraction.
        // The second is two zero bits and the counter.

        /** @var non-empty-string */
        return pack('JJ', $sequence->millisecond << 16 | $sequence->fraction, $sequence->counter);
    }

    /**
     * Returns the bytes for a date-time
     *
     * A date-time equal, to the microsecond, to the one in the call before it
     * continues that call's counter. Any other date-time starts a new counter.
     *
     * @param string $identifiers What the message for a date-time that is too
     *     late calls the identifiers, such as "ULIDs"
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument if the date-time is before 1970-01-01
     *     00:00:00.000 UTC or after 10889-08-02 05:31:50.655 UTC
     * @throws RandomSourceFailure if PHP cannot get random bytes from the
     *     system
     * @throws TimeSourceFailure if the timestamp would have to move past the
     *     end of that range
     */
    private function monotonicBytesForDateTime(DateTimeInterface $dateTime, string $identifiers): string
    {
        $sequence = $this->nextForDateTime($dateTime, $identifiers);

        /** @var non-empty-string */
        return pack('JJ', $sequence->millisecond << 16 | $sequence->fraction, $sequence->counter);
    }

    /**
     * Returns the timestamp and counter for the system's time
     *
     * When the time has not passed the last millisecond used, whether it
     * stands still or has moved backward, the last millisecond is used again
     * and the counter increases.
     *
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function nextForSystemTime(): MonotonicSequence
    {
        $seconds = $this->hasMicrotime ? microtime(true) : (float) (new DateTimeImmutable())->format('U.u');

        // A float that is not a number fails both comparisons.
        if (!($seconds > -self::SECONDS_LIMIT && $seconds < self::SECONDS_LIMIT)) {
            throw new TimeSourceFailure(sprintf(
                'The system must return the current time as a count of seconds; received %s',
                var_export($seconds, true),
            ));
        }

        // On PHP 8.3, round() returns a number of 1e15 or more unchanged, so
        // it cannot round a count of microseconds for a current time.
        $microseconds = (int) floor($seconds * 1_000_000 + 0.5);

        $state = $this->monotonicState;
        $last = $state->lastMicroseconds;
        $processId = $state->processId;

        if (
            $last === null
            || $processId === null
            || $microseconds - $last > self::PROCESS_TEST_INTERVAL
            || $last - $microseconds > self::PROCESS_TEST_INTERVAL
        ) {
            $processId = $state->processId = $this->hasGetmypid ? getmypid() : false;
        }

        $state->lastMicroseconds = $microseconds;

        $millisecond = intdiv($microseconds, 1000);
        $fraction = intdiv($microseconds % 1000 * (self::MAX_FRACTION + 1), 1000);

        $sequence = $state->clockSequence;

        if ($sequence === null || $millisecond > $sequence->millisecond) {
            if ($microseconds < 0) {
                throw new TimeSourceFailure(
                    'The current time is before 1970-01-01 00:00:00.000 UTC, the first time the factory can use',
                );
            }

            if ($millisecond > self::MAX_MILLISECOND) {
                throw new TimeSourceFailure(
                    'The current time is after 10889-08-02 05:31:50.655 UTC, the last time the factory can use',
                );
            }

            return $state->clockSequence = $this->start($millisecond, $fraction, $processId);
        }

        if ($millisecond === $sequence->millisecond && $fraction > $sequence->fraction) {
            $sequence->fraction = $fraction;
        }

        // The same result as increase(), without the method calls.
        if (
            $sequence->processId === $processId
            && $state->incrementProcessId === $processId
            && $state->incrementIndex !== 0
        ) {
            $counter = $sequence->counter + 1 + ($state->increments[$state->incrementIndex] & 0xffffff);

            if ($counter <= self::MAX_COUNTER) {
                $state->incrementIndex--;
                $sequence->counter = $counter;

                return $sequence;
            }
        }

        $this->increase($sequence, $processId);

        return $sequence;
    }

    /**
     * Returns the timestamp and counter for a date-time
     *
     * The timestamp and counter for the system's time are left alone.
     *
     * A date-time that repeats the one before it uses that one's counter
     * again, so the identifier of the process is read first. Any other
     * date-time starts a counter from new random bytes, which a parent process
     * and its child cannot share, so the identifier is not read for it.
     *
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function nextForDateTime(DateTimeInterface $dateTime, string $identifiers): MonotonicSequence
    {
        $seconds = $dateTime->getTimestamp();

        if ($seconds < 0) {
            throw new InvalidArgument('Timestamp may not be earlier than the Unix Epoch');
        }

        // The seconds are checked before they are multiplied, since a
        // date-time can be too far from the Unix Epoch to count in
        // milliseconds.
        if ($seconds > self::MAX_SECOND) {
            throw $this->dateTimeTooLate($dateTime, $identifiers);
        }

        $microseconds = PHP_VERSION_ID >= 80400 ? $dateTime->getMicrosecond() : (int) $dateTime->format('u');
        $millisecond = $seconds * 1000 + intdiv($microseconds, 1000);

        if ($millisecond > self::MAX_MILLISECOND) {
            throw $this->dateTimeTooLate($dateTime, $identifiers);
        }

        $fraction = intdiv($microseconds % 1000 * (self::MAX_FRACTION + 1), 1000);

        $state = $this->monotonicState;
        $sequence = $state->datedSequence;

        if (
            $sequence !== null
            && $sequence->givenMillisecond === $millisecond
            && $sequence->givenFraction === $fraction
        ) {
            $this->increase($sequence, $state->processId = $this->hasGetmypid ? getmypid() : false);

            return $sequence;
        }

        // The identifier of the process is read here only when it has never
        // been read.
        $processId = $state->processId ??= $this->hasGetmypid ? getmypid() : false;

        $sequence = $this->start($millisecond, $fraction, $processId);
        $sequence->givenMillisecond = $millisecond;
        $sequence->givenFraction = $fraction;

        return $state->datedSequence = $sequence;
    }

    private function dateTimeTooLate(DateTimeInterface $dateTime, string $identifiers): InvalidArgument
    {
        return new InvalidArgument(sprintf(
            'The date exceeds the maximum value allowed for %s: %s',
            $identifiers,
            $dateTime->format('Y-m-d H:i:s.u P'),
        ));
    }

    /**
     * Returns a sequence at the given timestamp with a new random counter
     *
     * @throws RandomSourceFailure
     */
    private function start(int $millisecond, int $fraction, int | false $processId): MonotonicSequence
    {
        return new MonotonicSequence($millisecond, $fraction, $this->randomCounter(), $processId);
    }

    /**
     * Gives the sequence a new random counter and the identifier of the
     * current process
     *
     * @throws RandomSourceFailure
     */
    private function restart(MonotonicSequence $sequence, int | false $processId): void
    {
        $sequence->counter = $this->randomCounter();
        $sequence->processId = $processId;
    }

    /**
     * Returns a random 62-bit number
     *
     * @throws RandomSourceFailure
     */
    private function randomCounter(): int
    {
        /** @var array{1: int} $random */
        $random = unpack('J', $this->randomBytes(8));

        return $random[1] & self::MAX_COUNTER;
    }

    /**
     * Increases the counter of the sequence by 1 plus a random 24-bit number
     *
     * When the counter has no room for the number, or when another process
     * started the counter, which happens after a fork, the timestamp moves
     * forward and the counter starts again.
     *
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function increase(MonotonicSequence $sequence, int | false $processId): void
    {
        if ($sequence->processId !== $processId) {
            $this->step($sequence, $processId);

            return;
        }

        $counter = $sequence->counter + $this->nextIncrement($processId);

        if ($counter > self::MAX_COUNTER) {
            $this->step($sequence, $processId);

            return;
        }

        $sequence->counter = $counter;
    }

    /**
     * Moves the sequence one fraction forward, or to the start of the next
     * millisecond when the fraction is at its largest value, and gives it a
     * new random counter
     *
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    private function step(MonotonicSequence $sequence, int | false $processId): void
    {
        if ($sequence->fraction < self::MAX_FRACTION) {
            $sequence->fraction++;
            $this->restart($sequence, $processId);

            return;
        }

        if ($sequence->millisecond === self::MAX_MILLISECOND) {
            throw new TimeSourceFailure('The timestamp cannot move past 10889-08-02 05:31:50.655 UTC');
        }

        $sequence->millisecond++;
        $sequence->fraction = 0;
        $this->restart($sequence, $processId);
    }

    /**
     * Returns 1 plus the next random 24-bit number
     *
     * The numbers are drawn in batches, since drawing each one from the system
     * is slow. A batch is 64 random bytes. unpack() splits them into sixteen
     * 32-bit numbers, and the highest byte of each of the first fifteen makes
     * five more 24-bit numbers. Each of the 21 numbers is used once, and then
     * a new batch is drawn.
     *
     * A process that did not draw the batch, which happens after a fork, draws
     * its own, so a parent and a child never use the same numbers.
     *
     * @throws RandomSourceFailure
     */
    private function nextIncrement(int | false $processId): int
    {
        $state = $this->monotonicState;

        if ($state->incrementIndex === 0 || $state->incrementProcessId !== $processId) {
            // The byte order is fixed, so the same bytes give the same numbers
            // on every machine.
            /** @var int[] $s */
            $s = unpack('V*', $this->randomBytes(self::BATCH_LENGTH));
            $s[] = ($s[1] >> 8 & 0xff0000) | ($s[2] >> 16 & 0xff00) | ($s[3] >> 24 & 0xff);
            $s[] = ($s[4] >> 8 & 0xff0000) | ($s[5] >> 16 & 0xff00) | ($s[6] >> 24 & 0xff);
            $s[] = ($s[7] >> 8 & 0xff0000) | ($s[8] >> 16 & 0xff00) | ($s[9] >> 24 & 0xff);
            $s[] = ($s[10] >> 8 & 0xff0000) | ($s[11] >> 16 & 0xff00) | ($s[12] >> 24 & 0xff);
            $s[] = ($s[13] >> 8 & 0xff0000) | ($s[14] >> 16 & 0xff00) | ($s[15] >> 24 & 0xff);

            $state->increments = $s;
            $state->incrementProcessId = $processId;
            $state->incrementIndex = 21;
        }

        return 1 + ($state->increments[$state->incrementIndex--] & 0xffffff);
    }

    /**
     * @param int<1, max> $length
     *
     * @return non-empty-string
     *
     * @throws RandomSourceFailure
     */
    private function randomBytes(int $length): string
    {
        try {
            return random_bytes($length);
        } catch (RandomException $exception) {
            throw new RandomSourceFailure('Unable to get random bytes from the system', previous: $exception);
        }
    }
}
