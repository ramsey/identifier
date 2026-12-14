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

namespace Ramsey\Identifier\Ulid;

use Closure;
use DateTimeInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\GeneratesMonotonicSequence;
use Ramsey\Identifier\Internal\Integer128;
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Internal\MonotonicSequence;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Ulid\Internal\CrockfordBase32;
use Ramsey\Identifier\UlidFactory as UlidFactoryInterface;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Internal\Binary;

use function is_int;
use function pack;
use function sprintf;
use function strlen;
use function strtolower;
use function strtoupper;
use function strtr;

/**
 * A factory that generates ULIDs
 *
 * A ULID that create() makes from the system's current time is always
 * greater than the one made before it, even when the system's clock stands
 * still or moves backward. This holds across every UlidFactory object in a
 * process, since they all share one timestamp and one counter.
 *
 * ULIDs that createFromDateTime() makes for the same date-time, in
 * consecutive calls, also increase.
 *
 * A process created by a fork starts its own counter.
 *
 * When the fast_uuid extension is loaded, the random numbers that start and
 * increase the counter of a ULID come from the extension's generator.
 *
 * @link https://github.com/ulid/spec ULID specification
 * @see Ulid
 */
final class UlidFactory implements UlidFactoryInterface
{
    use GeneratesMonotonicSequence;

    private const string MAX_BYTES = "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff";
    private const string MAX_HEXADECIMAL = 'ffffffffffffffffffffffffffffffff';
    private const string MAX_STRING = '7ZZZZZZZZZZZZZZZZZZZZZZZZZ';
    private const string NIL_BYTES = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00";
    private const string NIL_HEXADECIMAL = '00000000000000000000000000000000';
    private const string NIL_STRING = '00000000000000000000000000';

    /**
     * @var (Closure(non-empty-string): Ulid) | null
     */
    private static ?Closure $fromGeneratedString = null;

    /**
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function create(): Ulid
    {
        return $this->fromSequence($this->nextForSystemTime());
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): MaxUlid | NilUlid | Ulid
    {
        if (strlen($identifier) !== 16) {
            throw new InvalidArgument('The identifier must be a 16-byte octet string');
        }

        if ($identifier === self::MAX_BYTES) {
            return new MaxUlid();
        }

        if ($identifier === self::NIL_BYTES) {
            return new NilUlid();
        }

        return new Ulid($identifier);
    }

    /**
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): Ulid
    {
        return $this->fromSequence($this->nextForDateTime($dateTime, 'ULIDs'));
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): MaxUlid | NilUlid | Ulid
    {
        if (strlen($identifier) === 32) {
            if ($identifier === self::NIL_HEXADECIMAL) {
                return new NilUlid();
            }

            if (strtolower($identifier) === self::MAX_HEXADECIMAL) {
                return new MaxUlid();
            }

            try {
                return new Ulid($identifier);
            } catch (InvalidArgument) {
                // The message below describes the identifier for this method.
            }
        }

        throw new InvalidArgument('The identifier must be a 32-character hexadecimal string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): MaxUlid | NilUlid | Ulid
    {
        if (is_int($identifier)) {
            if ($identifier < 0) {
                throw new InvalidArgument('Unable to create a ULID from a negative integer');
            }

            return $this->createFromBytes("\x00\x00\x00\x00\x00\x00\x00\x00" . pack('J', $identifier));
        }

        if (IntegerString::isNegative($identifier)) {
            throw new InvalidArgument('Unable to create a ULID from a negative integer');
        }

        if (!IntegerString::isValid($identifier)) {
            throw new InvalidArgument(sprintf('Invalid integer: "%s"', ReadableValue::ofString($identifier)));
        }

        try {
            $bytes = Integer128::fromDecimal($identifier);
        } catch (InvalidArgument $exception) {
            throw new InvalidArgument(sprintf('Invalid ULID: %s', $identifier), previous: $exception);
        }

        return $this->createFromBytes($bytes);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): MaxUlid | NilUlid | Ulid
    {
        if (strlen($identifier) === 26) {
            // The letters I, L, and O are read as the digits 1 and 0, so a nil
            // value may be written with the letter O.
            $replaced = strtr($identifier, 'IiLlOo', '111100');

            if ($replaced === self::NIL_STRING) {
                return new NilUlid();
            }

            if (strtoupper($replaced) === self::MAX_STRING) {
                return new MaxUlid();
            }

            try {
                return new Ulid($replaced);
            } catch (InvalidArgument) {
                // The message below describes the identifier for this method.
            }
        }

        throw new InvalidArgument('The identifier must be a valid ULID string representation');
    }

    /**
     * Returns a ULID created from the value of a UUID
     *
     * ULIDs are defined as being generated from a timestamp based on a count of
     * milliseconds since the Unix Epoch. The only type of UUID that is binary
     * compatible with the ULID specification is version 7. Only version 7 UUIDs
     * will produce sortable ULIDs with meaningful timestamps.
     *
     * That said, any type of UUID may be converted to a ULID representation,
     * though the ULID produced may not be sortable or contain any meaningful
     * timestamp information.
     */
    public function createFromUuid(Uuid $uuid): MaxUlid | NilUlid | Ulid
    {
        return $this->createFromBytes(Binary::getNetworkBytes($uuid));
    }

    /**
     * Creates a Max ULID with all bits set to one (1)
     */
    public function max(): MaxUlid
    {
        return new MaxUlid();
    }

    /**
     * Creates a Nil ULID with all bits set to zero (0)
     */
    public function nil(): NilUlid
    {
        return new NilUlid();
    }

    /**
     * Returns the ULID for the timestamp, fraction, and counter of the sequence
     *
     * The four bits before the fraction and the two bits before the counter are
     * zero. They are where a version 7 UUID has its version and its variant.
     */
    private function fromSequence(MonotonicSequence $sequence): Ulid
    {
        return (self::$fromGeneratedString ??= Closure::bind(
            static fn (): Closure => Ulid::generatedStringCreator(),
            null,
            Ulid::class,
        )())(CrockfordBase32::encodeIntegers(
            $sequence->millisecond << 16 | $sequence->fraction,
            $sequence->counter,
        ));
    }
}
