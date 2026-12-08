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

namespace Ramsey\Identifier\Uuid;

use Brick\Math\BigInteger;
use Override;
use Ramsey\Identifier\Exception\BadMethodCall;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Service\BytesGenerator\BytesGenerator;
use Ramsey\Identifier\Service\BytesGenerator\RandomBytesGenerator;
use Ramsey\Identifier\Uuid\Internal\Binary;
use Ramsey\Identifier\Uuid\Internal\StandardFactory;
use Ramsey\Identifier\UuidFactory as UuidFactoryInterface;
use Throwable;

use function chr;
use function is_string;
use function ord;
use function sprintf;
use function str_pad;
use function strlen;
use function substr;

use const STR_PAD_LEFT;

/**
 * A factory for creating Microsoft GUIDs
 *
 * These GUIDs may either be "reserved Microsoft" variant UUIDs or RFC 9562
 * UUIDs using the Microsoft GUID binary encoding. See {@see MicrosoftGuid} for
 * more information on this encoding.
 */
final readonly class MicrosoftGuidFactory implements UuidFactoryInterface
{
    use StandardFactory;

    /**
     * Constructs a factory for creating Microsoft GUIDs
     *
     * @param BytesGenerator $bytesGenerator A random generator used to generate
     *     bytes; defaults to {@see RandomBytesGenerator}
     */
    public function __construct(private BytesGenerator $bytesGenerator = new RandomBytesGenerator())
    {
    }

    /**
     * @throws InvalidArgument when the bytes generator does not return 16 bytes
     */
    #[Override]
    public function create(): MicrosoftGuid
    {
        $bytes = $this->bytesGenerator->bytes();

        if (strlen($bytes) !== 16) {
            throw new InvalidArgument(
                'When applying the version and variant bits, the bytes must be a 16-byte octet string',
            );
        }

        // The first three fields are in little-endian byte order, so the
        // version is in the eighth byte.
        return new MicrosoftGuid(
            $bytes[3] . $bytes[2] . $bytes[1] . $bytes[0] . $bytes[5] . $bytes[4] . $bytes[7]
            . chr(ord($bytes[6]) & 0x0f | 0x40)
            . chr(ord($bytes[8]) & 0x1f | 0xc0)
            . substr($bytes, 9),
        );
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): MicrosoftGuid
    {
        /** @var MicrosoftGuid */
        return $this->createFromBytesInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): MicrosoftGuid
    {
        /** @var MicrosoftGuid */
        return $this->createFromHexadecimalInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): MicrosoftGuid
    {
        // A negative integer string is an integer and is refused below with a
        // negative int.
        if (
            is_string($identifier)
            && !IntegerString::isValid($identifier)
            && !IntegerString::isNegative($identifier)
        ) {
            throw new InvalidArgument(sprintf('Invalid integer: "%s"', $identifier));
        }

        $bigInteger = BigInteger::of($identifier);

        try {
            $bytes = str_pad($bigInteger->toBytes(false), 16, "\x00", STR_PAD_LEFT);

            /** @var MicrosoftGuid */
            return $this->createFromBytesInternal($this->swapBytes($bytes));
        } catch (Throwable $exception) {
            throw new InvalidArgument(sprintf('Invalid Microsoft GUID: %s', $identifier), 0, $exception);
        }
    }

    /**
     * Returns a "reserved Microsoft" variant Microsoft GUID created from the
     * given RFC 9562 UUID
     *
     * The new GUID returned will be of the "reserved Microsoft" variant. This
     * means some bits will change, and the two values will not be equal.
     *
     * @param UuidV1 | UuidV2 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8 $uuid
     *     The UUID to convert to a Microsoft GUID
     */
    public function createFromRfc(UuidV1 | UuidV2 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8 $uuid): MicrosoftGuid // phpcs:ignore
    {
        $bytes = Binary::applyVersionAndVariant($uuid->toBytes(), $uuid->getVersion(), Variant::Microsoft);

        return new MicrosoftGuid($this->swapBytes($bytes));
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): MicrosoftGuid
    {
        /** @var MicrosoftGuid */
        return $this->createFromStringInternal($identifier);
    }

    /**
     * @codeCoverageIgnore
     */
    #[Override]
    private function getVersion(): never
    {
        throw new BadMethodCall('getVersion() called out of context');
    }

    #[Override]
    private function getUuidClass(): string
    {
        return MicrosoftGuid::class;
    }

    /**
     * @param non-empty-string $bytes
     *
     * @return non-empty-string
     */
    private function swapBytes(string $bytes): string
    {
        return $bytes[3] . $bytes[2] . $bytes[1] . $bytes[0]
            . $bytes[5] . $bytes[4] . $bytes[7] . $bytes[6]
            . substr($bytes, 8);
    }
}
