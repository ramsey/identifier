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
use Ramsey\Identifier\Exception\BadMethodCall;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Internal\UnixTime;
use Ramsey\Identifier\TimeBasedUuid;
use Ramsey\Identifier\Uuid\MicrosoftGuid;
use Ramsey\Identifier\Uuid\Version;

use function floor;
use function intdiv;
use function pack;
use function sprintf;
use function strlen;
use function unpack;
use function var_export;

/**
 * A utility for getting time values from UUIDs
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class Time
{
    /**
     * The number of 100-nanosecond intervals between the Gregorian epoch and
     * the Unix epoch
     */
    private const int GREGORIAN_OFFSET = 0x01b21dd213814000;

    /**
     * The maximum timestamp allowed in 100-nanosecond intervals since the
     * Gregorian epoch
     */
    private const int MAX_GREGORIAN_TIME = 0x0fffffffffffffff;

    /**
     * The first second of the Gregorian epoch, as a count of seconds since the
     * Unix Epoch
     */
    private const float FIRST_SECOND = -12_219_292_800.0;

    /**
     * The second in which the 60-bit timestamp reaches its greatest value, as
     * a count of seconds since the Unix Epoch
     */
    private const float LAST_SECOND = 103_072_857_660.0;

    /**
     * The number of microseconds in one second
     */
    private const int MICROSECONDS = 1_000_000;

    /**
     * The number of 100-nanosecond intervals in one second
     */
    private const int INTERVALS_PER_SECOND = 10_000_000;

    /**
     * The number of 100-nanosecond intervals in one microsecond
     */
    private const int INTERVALS_PER_MICROSECOND = 10;

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns a date-time instance created from the timestamp extracted from a
     * time-based UUID
     *
     * @throws InvalidArgument when the UUID does not have 16 bytes
     * @throws BadMethodCall when the version of the UUID has no timestamp
     */
    public static function getDateTimeForUuid(TimeBasedUuid $uuid): DateTimeImmutable
    {
        $bytes = Binary::getNetworkBytes($uuid);

        if (strlen($bytes) !== 16) {
            throw new InvalidArgument('The UUID must have 16 bytes to have a timestamp');
        }

        $version = $uuid->getVersion();

        if (!$uuid instanceof MicrosoftGuid && (FastUuidExtension::$usable ?? FastUuidExtension::isUsable())) {
            try {
                return FastUuid::fromBytes($bytes)->getDateTime();
            } catch (UuidExceptionInterface) {
                // This library's own code, below, reads the timestamp.
            }
        }

        // The first eight bytes hold every bit of the timestamp of each
        // time-based version.
        /** @var array{1: int} $parts */
        $parts = unpack('J', $bytes);
        $field = $parts[1];

        switch ($version) {
            case Version::UnixTime:
                // The timestamp is the first 48 bits, in milliseconds.
                $milliseconds = $field >> 16 & 0xffffffffffff;

                return UnixTime::toDateTime(intdiv($milliseconds, 1000), $milliseconds % 1000 * 1000);
            case Version::GregorianTime:
                return self::toDateTimeFromGregorian(
                    ($field & 0x0fff) << 48 | ($field >> 16 & 0xffff) << 32 | $field >> 32 & 0xffffffff,
                );
            case Version::DceSecurity:
                // The local identifier is where the low 32 bits of the
                // timestamp would be, so those bits are read as zeros.
                return self::toDateTimeFromGregorian(($field & 0x0fff) << 48 | ($field >> 16 & 0xffff) << 32);
            case Version::ReorderedGregorianTime:
                return self::toDateTimeFromGregorian(($field >> 16 & 0xffffffffffff) << 12 | $field & 0x0fff);
            default:
                throw new BadMethodCall('method called out of context');
        }
    }

    /**
     * Returns an 8-byte string representing a count of 100-nanosecond intervals
     * since the Gregorian epoch
     *
     * The Gregorian epoch starts at 1582-10-15 00:00:00.
     *
     * @param DateTimeInterface $dateTime The date-time for which to construct a
     *     count of 100-nanosecond intervals since the Gregorian epoch
     *
     * @return non-empty-string
     *
     * @throws InvalidArgument
     */
    public static function getTimeBytesForGregorianEpoch(DateTimeInterface $dateTime): string
    {
        /** @var non-empty-string */
        return pack('J', self::getIntervalsSinceGregorianEpoch($dateTime));
    }

    /**
     * Returns a count of 100-nanosecond intervals since the Gregorian epoch
     *
     * The Gregorian epoch starts at 1582-10-15 00:00:00. The count fits in 60
     * bits.
     *
     * @param DateTimeInterface $dateTime The date-time for which to count the
     *     100-nanosecond intervals since the Gregorian epoch
     *
     * @throws InvalidArgument
     */
    public static function getIntervalsSinceGregorianEpoch(DateTimeInterface $dateTime): int
    {
        $timestamp = $dateTime->getTimestamp();

        if ($timestamp < -intdiv(self::GREGORIAN_OFFSET, self::INTERVALS_PER_SECOND)) {
            throw new InvalidArgument(sprintf(
                'The date is earlier than the minimum value allowed for Gregorian time UUIDs: %s',
                $dateTime->format('Y-m-d H:i:s.u P'),
            ));
        }

        // Test the range before multiplying, so the multiplication stays within
        // the range of an int.
        if ($timestamp > intdiv(self::MAX_GREGORIAN_TIME - self::GREGORIAN_OFFSET, self::INTERVALS_PER_SECOND)) {
            throw self::exceedsMaximum($dateTime);
        }

        // The timestamp is whole seconds, rounded down, and the fraction of a
        // second is never negative, so adding them counts the intervals right
        // on both sides of the Unix Epoch.
        $intervals = $timestamp * self::INTERVALS_PER_SECOND
            + (int) $dateTime->format('u') * self::INTERVALS_PER_MICROSECOND
            + self::GREGORIAN_OFFSET;

        if ($intervals > self::MAX_GREGORIAN_TIME) {
            throw self::exceedsMaximum($dateTime);
        }

        return $intervals;
    }

    /**
     * Returns a count of 100-nanosecond intervals since the Gregorian epoch
     * for a count of seconds since the Unix Epoch, as microtime() returns it
     *
     * The seconds are rounded to the nearest microsecond.
     *
     * @throws TimeSourceFailure if the time is before 1582-10-15 00:00:00 UTC,
     *     is 5236-03-31 21:21:00 UTC or later, or is not a time at all
     */
    public static function getIntervalsForSeconds(float $seconds): int
    {
        // A float that is not a number fails both comparisons.
        if (!($seconds >= self::FIRST_SECOND && $seconds < self::LAST_SECOND)) {
            throw new TimeSourceFailure(sprintf(
                'The system must return the current time as a count of seconds from 1582-10-15 00:00:00 UTC '
                . 'to 5236-03-31 21:21:00 UTC; received %s',
                var_export($seconds, true),
            ));
        }

        // On PHP 8.3, round() returns a number of 1e15 or more unchanged, so
        // it cannot round a count of microseconds for a current time.
        return (int) floor($seconds * self::MICROSECONDS + 0.5) * self::INTERVALS_PER_MICROSECOND
            + self::GREGORIAN_OFFSET;
    }

    private static function exceedsMaximum(DateTimeInterface $dateTime): InvalidArgument
    {
        return new InvalidArgument(sprintf(
            'The date exceeds the maximum value allowed for Gregorian time UUIDs: %s',
            $dateTime->format('Y-m-d H:i:s.u P'),
        ));
    }

    /**
     * Returns the date-time for a count of 100-nanosecond intervals since the
     * Gregorian epoch
     *
     * The whole seconds are rounded down, and the rest of the time is rounded
     * to the nearest microsecond, with a half rounded up.
     */
    private static function toDateTimeFromGregorian(int $timestamp): DateTimeImmutable
    {
        $intervals = $timestamp - self::GREGORIAN_OFFSET;

        // Round the seconds down, so the remainder is never negative.
        $seconds = intdiv($intervals, self::INTERVALS_PER_SECOND);
        $remainder = $intervals % self::INTERVALS_PER_SECOND;

        if ($remainder < 0) {
            $seconds--;
            $remainder += self::INTERVALS_PER_SECOND;
        }

        // Round the remainder to the nearest microsecond, with halves rounded
        // up. A remainder that rounds up to a whole second adds to the seconds.
        $microseconds = intdiv(
            $remainder + intdiv(self::INTERVALS_PER_MICROSECOND, 2),
            self::INTERVALS_PER_MICROSECOND,
        );

        if ($microseconds === self::MICROSECONDS) {
            $seconds++;
            $microseconds = 0;
        }

        return UnixTime::toDateTime($seconds, $microseconds);
    }
}
