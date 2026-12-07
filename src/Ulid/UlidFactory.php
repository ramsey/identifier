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

use DateTimeInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\Integer128;
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Service\BytesGenerator\BytesGenerator;
use Ramsey\Identifier\Service\BytesGenerator\MonotonicBytesGenerator;
use Ramsey\Identifier\Service\BytesGenerator\RandomSourceFailure;
use Ramsey\Identifier\Service\BytesGenerator\TimeSourceFailure;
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
 * @link https://github.com/ulid/spec ULID specification
 * @see Ulid
 */
final class UlidFactory implements UlidFactoryInterface
{
    private const string MAX_BYTES = "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff";
    private const string MAX_HEXADECIMAL = 'ffffffffffffffffffffffffffffffff';
    private const string MAX_STRING = '7ZZZZZZZZZZZZZZZZZZZZZZZZZ';
    private const string NIL_BYTES = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00";
    private const string NIL_HEXADECIMAL = '00000000000000000000000000000000';
    private const string NIL_STRING = '00000000000000000000000000';

    /**
     * The last whole second that a ULID's timestamp can hold, and the last
     * millisecond of that second
     */
    private const int MAX_SECONDS = 281474976710;
    private const int MAX_MILLISECONDS_OF_MAX_SECONDS = 655;

    /**
     * @param BytesGenerator $bytesGenerator A generator used to generate bytes;
     *     defaults to {@see MonotonicBytesGenerator}
     */
    public function __construct(private readonly BytesGenerator $bytesGenerator = new MonotonicBytesGenerator())
    {
    }

    /**
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function create(): Ulid
    {
        return new Ulid($this->bytesGenerator->bytes());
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
        $seconds = $dateTime->getTimestamp();

        if ($seconds < 0) {
            throw new InvalidArgument('Timestamp may not be earlier than the Unix Epoch');
        }

        if (
            $seconds > self::MAX_SECONDS
            || (
                $seconds === self::MAX_SECONDS
                && (int) $dateTime->format('v') > self::MAX_MILLISECONDS_OF_MAX_SECONDS
            )
        ) {
            throw new InvalidArgument(sprintf(
                'The date exceeds the maximum value allowed for ULIDs: %s',
                $dateTime->format('Y-m-d H:i:s.u P'),
            ));
        }

        return new Ulid($this->bytesGenerator->bytes(dateTime: $dateTime));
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
            throw new InvalidArgument(sprintf('Invalid integer: "%s"', $identifier));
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
}
