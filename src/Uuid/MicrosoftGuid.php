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

use DateTimeImmutable;
use Override;
use Ramsey\Identifier\Exception\BadMethodCall;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\NotComparable;
use Ramsey\Identifier\Exception\NotConvertible;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\NodeBasedUuid;
use Ramsey\Identifier\TimeBasedUuid;
use Ramsey\Identifier\Uuid\Internal\Binary;
use Ramsey\Identifier\Uuid\Internal\NodeBased;
use Ramsey\Identifier\Uuid\Internal\Standard;
use Ramsey\Identifier\Uuid\Internal\TimeBased;

use function bin2hex;
use function hex2bin;
use function hexdec;
use function is_string;
use function ord;
use function sprintf;
use function str_replace;
use function strcasecmp;
use function strlen;
use function strtolower;
use function substr;

/**
 * Microsoft GUIDs are identical to RFC 9562 UUIDs, except for the endianness of
 * the most-significant 8 bytes when stored or transmitted in binary form
 *
 * While RFC 9562 UUIDs use "network," or big-endian, byte order for all 16
 * bytes, Microsoft GUIDs store the most-significant 8 bytes in "native," or
 * little-endian, byte order and the least-significant 8 bytes in network byte
 * order.
 *
 * For backwards compatibility, Microsoft GUIDs may be encoded using the
 * "reserved Microsoft" {@see Variant variant} bits. However, in practice, they
 * are often encoded as standard RFC 9562 variant UUIDs and stored using the
 * Microsoft GUID byte order. Since it is impossible to determine whether the
 * UUID bytes are stored in network byte order or using Microsoft's GUID byte
 * order, applications must keep track of this information or encode the UUIDs
 * as "reserved Microsoft" variant UUIDs.
 *
 * > [!WARNING]
 * > This class supports both "reserved Microsoft" and RFC 9562 variants. Please
 * > understand that, if using this class with RFC 9562 variants, bytes will be
 * > treated as if they are in Microsoft's GUID byte order. This might cause
 * > problems if your application receives UUID bytes stored or transmitted in
 * > network byte order.
 *
 * There is no difference between the string and hexadecimal representations of
 * Microsoft GUIDs and standard UUIDs.
 *
 * @link https://learn.microsoft.com/en-us/dotnet/api/system.guid.tobytearray?view=net-7.0 Microsoft documentation remarks on GUID byte order
 */
final class MicrosoftGuid implements NodeBasedUuid, TimeBasedUuid
{
    use Standard;
    use NodeBased {
        getNode as private baseGetNode;
    }
    use TimeBased {
        getDateTime as private baseGetDateTime;
    }

    private readonly Variant $variant;
    private readonly Version $version;

    /**
     * @param non-empty-string $uuid A representation of the GUID as a string
     *     with dashes, hexadecimal, or byte string
     *
     * @throws InvalidArgument
     */
    public function __construct(private readonly string $uuid)
    {
        // The bytes of a GUID have the version in the high bits of the eighth
        // byte, and the variant in the ninth, as every form has.
        if (strlen($this->uuid) === 16) {
            $version = Version::tryFrom(ord($this->uuid[7]) >> 4);
            $variant = ord($this->uuid[8]) >> 5;

            if ($version === null || $variant < 4 || $variant > 6) {
                throw new InvalidArgument(sprintf('Invalid Microsoft GUID: "%s"', ReadableValue::ofBytes($this->uuid)));
            }

            $this->variant = $variant === 6 ? Variant::Microsoft : Variant::Rfc;
            $this->version = $version;

            return;
        }

        $variant = null;
        $version = null;

        if ($this->hasValidFormat($this->uuid)) {
            $variant = $this->getVariantFromUuid($this->uuid);
            $version = Version::tryFrom($this->getVersionFromUuid($this->uuid));
        }

        // We'll assume RFC 9562 as valid GUIDs and trust that, if a developer
        // is using MicrosoftGuid, it's because they know the bytes of the time
        // fields are stored in "native" (little-endian) byte order.
        if ($version === null || ($variant !== Variant::Microsoft && $variant !== Variant::Rfc)) {
            throw new InvalidArgument(sprintf('Invalid Microsoft GUID: "%s"', ReadableValue::ofString($this->uuid)));
        }

        $this->variant = $variant;
        $this->version = $version;
    }

    /**
     * @return array{guid: non-empty-string}
     */
    public function __serialize(): array
    {
        return ['guid' => $this->uuid];
    }

    /**
     * @param array{guid?: non-empty-string} $data
     *
     * @throws InvalidArgument if the data has no string for the key "guid", or
     *     the string is not a valid identifier
     */
    public function __unserialize(array $data): void
    {
        if (!is_string($data['guid'] ?? null)) {
            throw new InvalidArgument('The serialized data must have a string value for "guid"');
        }

        $this->__construct($data['guid']);
    }

    /**
     * @return int<-1, 1>
     *
     * @throws NotComparable when the other value is not an identifier or a
     *     string in the identifier's own string form
     */
    #[Override]
    public function compareTo(mixed $other): int
    {
        // The bytes of a GUID are not in the order of its value, so only two
        // GUIDs in the same text form have a shorter comparison.
        if ($other instanceof self) {
            $length = strlen($this->uuid);

            if ($length !== 16 && $length === strlen($other->uuid)) {
                return strcasecmp($this->uuid, $other->uuid) <=> 0;
            }
        }

        return $this->compareBySortKey($other);
    }

    /**
     * @throws NotConvertible when called on a GUID that does not support
     *     date-time values
     */
    #[Override]
    public function getDateTime(): DateTimeImmutable
    {
        return match ($this->getVersion()) {
            Version::GregorianTime, Version::DceSecurity,
            Version::ReorderedGregorianTime, Version::UnixTime => $this->baseGetDateTime(),
            default => throw new NotConvertible(sprintf(
                'Version %d GUIDs do not contain date-time values',
                $this->getVersion()->value,
            )),
        };
    }

    /**
     * Returns the local domain to which the local identifier belongs
     *
     * @see UuidV2::getLocalDomain()
     *
     * @throws BadMethodCall when called on a GUID that does not support local
     *     domain values
     * @throws NotConvertible when the local domain value of this GUID is not
     *     one of the {@see DceDomain} cases
     */
    public function getLocalDomain(): DceDomain
    {
        return match ($this->getVersion()) {
            Version::DceSecurity => $this->getLocalDomainFromUuid($this->uuid)
                ?? throw new NotConvertible(sprintf(
                    'Unknown local domain value %d in GUID "%s"',
                    ord($this->toBytes()[9]),
                    $this->toString(),
                )),
            default => throw new BadMethodCall(sprintf(
                'Version %d GUIDs do not contain local domain values',
                $this->getVersion()->value,
            )),
        };
    }

    /**
     * Returns an identifier meaningful to the local host where this UUID was
     * created
     *
     * @see UuidV2::getLocalIdentifier()
     *
     * @return int<0, 4294967295>
     *
     * @throws BadMethodCall when called on a GUID that does not support local
     *     identifier values
     */
    public function getLocalIdentifier(): int
    {
        /** @var int<0, 4294967295> */
        return match ($this->getVersion()) {
            Version::DceSecurity => (int) hexdec(substr($this->string ?? $this->toString(), 0, 8)),
            default => throw new BadMethodCall(sprintf(
                'Version %d GUIDs do not contain local identifier values',
                $this->getVersion()->value,
            )),
        };
    }

    /**
     * @throws BadMethodCall when called on a GUID that does not support node
     *     values
     */
    #[Override]
    public function getNode(): string
    {
        /** @var non-empty-string */
        return match ($this->getVersion()) {
            Version::GregorianTime, Version::DceSecurity, Version::ReorderedGregorianTime => $this->baseGetNode(),
            default => throw new BadMethodCall(sprintf(
                'Version %d GUIDs do not contain node values',
                $this->getVersion()->value,
            )),
        };
    }

    /**
     * Returns a string of bytes that places the identifier in order among other
     * identifiers
     *
     * The bytes are in RFC 9562 layout, so a GUID sorts with the UUID that has
     * the same string form.
     *
     * @return non-empty-string
     */
    #[Override]
    public function getSortKey(): string
    {
        /** @var non-empty-string */
        return strlen($this->uuid) === 16
            ? $this->swapBytes($this->uuid)
            : hex2bin($this->hexadecimal ?? $this->toHexadecimal());
    }

    #[Override]
    public function getVariant(): Variant
    {
        return $this->variant;
    }

    #[Override]
    public function getVersion(): Version
    {
        return $this->version;
    }

    /**
     * Returns the bytes of the GUID, with its first three fields in
     * little-endian byte order
     *
     * @return non-empty-string
     */
    #[Override]
    public function toBytes(): string
    {
        if ($this->bytes !== null) {
            return $this->bytes;
        }

        /** @var non-empty-string $bytes */
        $bytes = strlen($this->uuid) === 16 ? $this->uuid : $this->swapBytes($this->getSortKey());

        return $this->bytes = $bytes;
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toHexadecimal(): string
    {
        if ($this->hexadecimal !== null) {
            return $this->hexadecimal;
        }

        /** @var non-empty-string $hexadecimal */
        $hexadecimal = match (strlen($this->uuid)) {
            16 => bin2hex($this->swapBytes($this->uuid)),
            32 => strtolower($this->uuid),
            default => strtolower(str_replace('-', '', $this->uuid)),
        };

        return $this->hexadecimal = $hexadecimal;
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toString(): string
    {
        if ($this->string !== null) {
            return $this->string;
        }

        // The string is made from the hexadecimal characters, which are not
        // kept here: only a call to toHexadecimal() keeps that form.
        switch (strlen($this->uuid)) {
            case 16:
                $hexadecimal = $this->hexadecimal ?? bin2hex($this->swapBytes($this->uuid));

                break;
            case 32:
                $hexadecimal = strtolower($this->uuid);

                break;
            default:
                /** @var lowercase-string & non-empty-string $string */
                $string = strtolower($this->uuid);

                return $this->string = $string;
        }

        return $this->string = substr($hexadecimal, 0, 8)
            . '-' . substr($hexadecimal, 8, 4)
            . '-' . substr($hexadecimal, 12, 4)
            . '-' . substr($hexadecimal, 16, 4)
            . '-' . substr($hexadecimal, 20);
    }

    /**
     * Returns an RFC 9562 variant version of this Microsoft GUID
     *
     * The new UUID returned will be of the RFC 9562 variant. If this GUID is of
     * the "reserved Microsoft" variant, this means some bits will change, and
     * the two values will not be equal.
     */
    public function toRfc(): UuidV1 | UuidV2 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8
    {
        $bytes = $this->getSortKey();

        return match ($this->getVersion()) {
            Version::V1 => UuidV1::fromRawBytes($bytes),
            Version::V2 => new UuidV2(Binary::applyVersionAndVariant($bytes, Version::V2)),
            Version::V3 => UuidV3::fromRawBytes($bytes),
            Version::V4 => UuidV4::fromRawBytes($bytes),
            Version::V5 => UuidV5::fromRawBytes($bytes),
            Version::V6 => UuidV6::fromRawBytes($bytes),
            Version::V7 => UuidV7::fromRawBytes($bytes),
            Version::V8 => UuidV8::fromRawBytes($bytes),
        };
    }

    /**
     * Swaps the bytes in the first three fields of a GUID to/from network byte
     * order
     *
     * @link https://en.wikipedia.org/w/index.php?title=Universally_unique_identifier&oldid=1116582443#Encoding Encoding
     *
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
