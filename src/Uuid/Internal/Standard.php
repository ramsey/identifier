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

use FastUuid\Exception\UuidExceptionInterface;
use Identifier\Identifier;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\NotComparable;
use Ramsey\Identifier\Internal\ComparesBySortKey;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Internal\Integer128;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Variant;

use function bin2hex;
use function hex2bin;
use function is_string;
use function ord;
use function preg_match;
use function sprintf;
use function str_replace;
use function strcasecmp;
use function strcmp;
use function strlen;
use function strtolower;
use function substr_replace;

/**
 * Provides common methods for UUIDs
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait Standard
{
    use ComparesBySortKey;
    use Validation;

    /**
     * The 16 bytes, once they are known
     *
     * @var non-empty-string | null
     */
    private ?string $bytes = null;

    /**
     * The hexadecimal string in lowercase, once it is known
     *
     * @var non-empty-string | null
     */
    private ?string $hexadecimal = null;

    /**
     * The string with dashes in lowercase, once it is known
     *
     * @var non-empty-string | null
     */
    private ?string $string = null;

    /**
     * @param non-empty-string $uuid A representation of the UUID as a string
     *     with dashes, hexadecimal, or byte string; the length of the value
     *     says which form it is: 16 bytes, 32 hexadecimal characters, or 36
     *     characters with dashes
     *
     * @throws InvalidArgument
     */
    public function __construct(private readonly string $uuid)
    {
        if (!$this->isValid($this->uuid)) {
            throw new InvalidArgument(sprintf(
                'Invalid version %d UUID: "%s"',
                $this->getVersion()->value,
                ReadableValue::ofIdentifier($this->uuid),
            ));
        }
    }

    /**
     * @return array{uuid: non-empty-string}
     */
    public function __serialize(): array
    {
        return ['uuid' => $this->uuid];
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function __toString(): string
    {
        return $this->string ?? $this->toString();
    }

    /**
     * @param array{uuid?: non-empty-string} $data
     *
     * @throws InvalidArgument if the data has no string for the key "uuid", or
     *     the string is not a valid identifier
     */
    public function __unserialize(array $data): void
    {
        if (!is_string($data['uuid'] ?? null)) {
            throw new InvalidArgument('The serialized data must have a string value for "uuid"');
        }

        $this->__construct($data['uuid']);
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
        if ($other instanceof self) {
            $length = strlen($this->uuid);

            // Two values in the same text form have their digits in the same
            // places, so the order of the text is the order of the values.
            if ($length !== 16 && $length === strlen($other->uuid)) {
                return strcasecmp($this->uuid, $other->uuid) <=> 0;
            }

            return strcmp($this->bytes ?? $this->toBytes(), $other->bytes ?? $other->toBytes()) <=> 0;
        }

        return $this->compareBySortKey($other);
    }

    #[Override]
    public function equals(mixed $other): bool
    {
        if ($other instanceof self) {
            $length = strlen($this->uuid);

            if ($length !== 16 && $length === strlen($other->uuid)) {
                return strcasecmp($this->uuid, $other->uuid) === 0;
            }

            return ($this->bytes ?? $this->toBytes()) === ($other->bytes ?? $other->toBytes());
        }

        return $this->equalsBySortKey($other);
    }

    /**
     * Returns a string of bytes that places the identifier in order among other
     * identifiers
     *
     * @return non-empty-string
     */
    #[Override]
    public function getSortKey(): string
    {
        return $this->bytes ?? $this->toBytes();
    }

    #[Override]
    public function getVariant(): Variant
    {
        return Variant::Rfc;
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function jsonSerialize(): string
    {
        return $this->string ?? $this->toString();
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toBytes(): string
    {
        if ($this->bytes !== null) {
            return $this->bytes;
        }

        if (strlen($this->uuid) === 36 && (FastUuidExtension::$usable ?? FastUuidExtension::isUsable())) {
            try {
                return $this->bytes = uuid_to_bin($this->uuid);
            } catch (UuidExceptionInterface) {
                // This library's own code, below, converts the string.
            }
        }

        /** @var non-empty-string $bytes */
        $bytes = match (strlen($this->uuid)) {
            16 => $this->uuid,
            32 => hex2bin($this->uuid),
            default => hex2bin(str_replace('-', '', $this->uuid)),
        };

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
            16 => bin2hex($this->uuid),
            32 => strtolower($this->uuid),
            default => strtolower(str_replace('-', '', $this->uuid)),
        };

        return $this->hexadecimal = $hexadecimal;
    }

    /**
     * @return int<0, max> | numeric-string
     */
    #[Override]
    public function toInteger(): int | string
    {
        return Integer128::toInteger($this->getSortKey());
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

        if (strlen($this->uuid) === 16 && (FastUuidExtension::$usable ?? FastUuidExtension::isUsable())) {
            try {
                return $this->string = uuid_from_bin($this->uuid);
            } catch (UuidExceptionInterface) {
                // This library's own code, below, converts the bytes.
            }
        }

        // The string is made from the hexadecimal characters, which are not
        // kept here: only a call to toHexadecimal() keeps that form.
        switch (strlen($this->uuid)) {
            case 16:
                $hexadecimal = bin2hex($this->uuid);

                break;
            case 32:
                $hexadecimal = strtolower($this->uuid);

                break;
            default:
                /** @var lowercase-string & non-empty-string $string */
                $string = strtolower($this->uuid);

                return $this->string = $string;
        }

        // Four calls put the dashes into the hexadecimal characters, which is
        // less work than cutting five pieces and joining them with dashes. The
        // dashes go in from the last to the first, so that putting one in does
        // not move the place of the next.
        return $this->string = substr_replace(
            substr_replace(substr_replace(substr_replace($hexadecimal, '-', 20, 0), '-', 16, 0), '-', 12, 0),
            '-',
            8,
            0,
        );
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toUrn(): string
    {
        return 'urn:uuid:' . ($this->string ?? $this->toString());
    }

    #[Override]
    private function isSameKind(Identifier $other): bool
    {
        return $other instanceof Uuid;
    }

    /**
     * Validates a UUID according to the RFC 9562 layout
     *
     * The UUID may be in standard string, hexadecimal, or byte representation.
     * It is valid when it has the RFC 9562 variant and the version of the
     * class that uses this trait.
     */
    private function isValid(string $uuid): bool
    {
        return match (strlen($uuid)) {
            16 => (ord($uuid[8]) & 0xc0) === 0x80 && ord($uuid[6]) >> 4 === $this->getVersion()->value,
            32 => preg_match(Pattern::RFC_HEXADECIMAL[$this->getVersion()->value], $uuid) === 1,
            36 => preg_match(Pattern::RFC_STRING[$this->getVersion()->value], $uuid) === 1,
            default => false,
        };
    }

    /**
     * @return non-empty-string | null
     */
    #[Override]
    private function sortKeyFromString(string $value): ?string
    {
        if (preg_match(Pattern::STRING, $value) !== 1) {
            return null;
        }

        if (FastUuidExtension::$usable ?? FastUuidExtension::isUsable()) {
            try {
                return uuid_to_bin($value);
            } catch (UuidExceptionInterface) {
                // This library's own code, below, converts the string.
            }
        }

        /** @var non-empty-string */
        return hex2bin(str_replace('-', '', $value));
    }
}
