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

use Brick\Math\BigInteger;
use DateTimeInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Service\BytesGenerator\BytesGenerator;
use Ramsey\Identifier\Service\BytesGenerator\MonotonicBytesGenerator;
use Ramsey\Identifier\Service\BytesGenerator\RandomSourceFailure;
use Ramsey\Identifier\Service\BytesGenerator\TimeSourceFailure;
use Ramsey\Identifier\Ulid\Internal\Format;
use Ramsey\Identifier\Ulid\Internal\Validation;
use Ramsey\Identifier\UlidFactory as UlidFactoryInterface;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Internal\Binary;

use function is_int;
use function is_string;
use function pack;
use function sprintf;
use function str_pad;
use function strtr;

use const STR_PAD_LEFT;

/**
 * A factory that generates ULIDs
 *
 * @link https://github.com/ulid/spec ULID specification
 * @see Ulid
 */
final class UlidFactory implements UlidFactoryInterface
{
    use Validation;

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
        if ($this->isMax($identifier, Format::Bytes)) {
            return new MaxUlid();
        }

        if ($this->isNil($identifier, Format::Bytes)) {
            return new NilUlid();
        }

        if ($this->isValid($identifier, Format::Bytes)) {
            return new Ulid($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): Ulid
    {
        if ($dateTime->getTimestamp() < 0) {
            throw new InvalidArgument('Timestamp may not be earlier than the Unix Epoch');
        } elseif ((int) $dateTime->format('Uv') > 0x000ffffffffffff) {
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
        if ($this->isMax($identifier, Format::Hex)) {
            return new MaxUlid();
        }

        if ($this->isNil($identifier, Format::Hex)) {
            return new NilUlid();
        }

        if ($this->isValid($identifier, Format::Hex)) {
            return new Ulid($identifier);
        }

        throw new InvalidArgument('The identifier must be a 32-character hexadecimal string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): MaxUlid | NilUlid | Ulid
    {
        if (is_string($identifier)) {
            if (IntegerString::isNegative($identifier)) {
                throw new InvalidArgument('Unable to create a ULID from a negative integer');
            }

            if (!IntegerString::isValid($identifier)) {
                throw new InvalidArgument(sprintf('Invalid integer: "%s"', $identifier));
            }

            if (IntegerString::fitsNativeInteger($identifier)) {
                $identifier = (int) $identifier;
            }
        }

        if (is_int($identifier)) {
            if ($identifier < 0) {
                throw new InvalidArgument('Unable to create a ULID from a negative integer');
            }

            $bytes = pack('J', $identifier);
        } else {
            $bytes = BigInteger::of($identifier)->toBytes(false);
        }

        try {
            return $this->createFromBytes(str_pad($bytes, 16, "\x00", STR_PAD_LEFT));
        } catch (InvalidArgument $exception) {
            throw new InvalidArgument(sprintf('Invalid ULID: %s', $identifier), previous: $exception);
        }
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): MaxUlid | NilUlid | Ulid
    {
        // The letters I, L, and O are read as the digits 1 and 0, so a nil
        // value may be written with the letter O.
        $identifierEncoded = strtr($identifier, ...self::DECODE_SYMBOLS);

        if ($this->isMax($identifierEncoded, Format::Ulid)) {
            return new MaxUlid();
        }

        if ($this->isNil($identifierEncoded, Format::Ulid)) {
            return new NilUlid();
        }

        if ($this->isValid($identifierEncoded, Format::Ulid)) {
            return new Ulid($identifierEncoded);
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
