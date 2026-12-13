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

namespace Ramsey\Identifier\Ulid\Internal;

use Closure;
use DateTimeImmutable;
use Identifier\Identifier;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\NotComparable;
use Ramsey\Identifier\Internal\ComparesBySortKey;
use Ramsey\Identifier\Internal\Integer128;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Internal\UnixTime;
use Ramsey\Identifier\Ulid;
use Ramsey\Identifier\Uuid\UntypedUuid;
use Ramsey\Identifier\Uuid\UuidV7;
use ReflectionClass;

use function assert;
use function bin2hex;
use function hex2bin;
use function intdiv;
use function is_string;
use function sprintf;
use function strcmp;
use function strlen;
use function strspn;
use function strtolower;
use function strtoupper;
use function strtr;
use function unpack;

/**
 * Provides common methods for ULIDs
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait Standard
{
    use ComparesBySortKey;

    /**
     * The value as it was given, with the letters I, L, and O of a ULID string
     * replaced by the digits they are read as
     *
     * Its length says which form it is: 16 bytes, 26 characters of Crockford
     * base 32, or 32 hexadecimal characters.
     *
     * @var non-empty-string
     */
    private readonly string $ulid;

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
     * The ULID string in uppercase, once it is known
     *
     * @var non-empty-string | null
     */
    private ?string $string = null;

    /**
     * @param non-empty-string $ulid A representation of a ULID in
     *     Crockford base-32, hexadecimal, or byte form
     *
     * @throws InvalidArgument
     */
    public function __construct(string $ulid)
    {
        switch (strlen($ulid)) {
            case 16:
                $this->ulid = $ulid;
                $this->bytes = $ulid;

                return;
            case 26:
                $replaced = strtr($ulid, 'IiLlOo', '111100');

                if (strspn($replaced, Mask::CROCKFORD32) === 26 && $replaced[0] <= '7') {
                    $this->ulid = $replaced;

                    return;
                }

                break;
            case 32:
                if (strspn($ulid, Mask::HEX) === 32) {
                    $this->ulid = $ulid;

                    return;
                }

                break;
        }

        throw new InvalidArgument(sprintf('Invalid ULID: "%s"', ReadableValue::ofString($ulid)));
    }

    /**
     * @return array{ulid: non-empty-string}
     */
    public function __serialize(): array
    {
        return ['ulid' => $this->ulid];
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function __toString(): string
    {
        return $this->string ??= strlen($this->ulid) === 26
            ? strtoupper($this->ulid)
            : CrockfordBase32::encode($this->bytes ?? $this->toBytes());
    }

    /**
     * @param array{ulid?: non-empty-string} $data
     *
     * @throws InvalidArgument if the data has no string for the key "ulid", or
     *     the string is not a valid identifier
     */
    public function __unserialize(array $data): void
    {
        if (!is_string($data['ulid'] ?? null)) {
            throw new InvalidArgument('The serialized data must have a string value for "ulid"');
        }

        $this->__construct($data['ulid']);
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
            return strcmp($this->bytes ?? $this->toBytes(), $other->bytes ?? $other->toBytes()) <=> 0;
        }

        return $this->compareBySortKey($other);
    }

    #[Override]
    public function equals(mixed $other): bool
    {
        if ($other instanceof self) {
            return ($this->bytes ?? $this->toBytes()) === ($other->bytes ?? $other->toBytes());
        }

        return $this->equalsBySortKey($other);
    }

    #[Override]
    public function getDateTime(): DateTimeImmutable
    {
        /** @var array{1: int} $parts */
        $parts = unpack('J', $this->bytes ?? $this->toBytes());

        // The timestamp is the first 48 bits, in milliseconds.
        $milliseconds = $parts[1] >> 16 & 0xffffffffffff;

        return UnixTime::toDateTime(intdiv($milliseconds, 1000), $milliseconds % 1000 * 1000);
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

    /**
     * @return non-empty-string
     */
    #[Override]
    public function jsonSerialize(): string
    {
        return $this->string ?? $this->__toString();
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

        /** @var non-empty-string $bytes */
        $bytes = strlen($this->ulid) === 26
            ? (string) CrockfordBase32::decode($this->ulid)
            : (string) hex2bin($this->ulid);

        return $this->bytes = $bytes;
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toHexadecimal(): string
    {
        return $this->hexadecimal ??= strlen($this->ulid) === 32
            ? strtolower($this->ulid)
            : bin2hex($this->bytes ?? $this->toBytes());
    }

    /**
     * @return int<0, max> | numeric-string
     */
    #[Override]
    public function toInteger(): int | string
    {
        return Integer128::toInteger($this->bytes ?? $this->toBytes());
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function toString(): string
    {
        return $this->string ?? $this->__toString();
    }

    /**
     * Returns this ULID as a binary-equal UUID instance
     *
     * This method returns an {@see UntypedUuid} instance that has the same
     * bytes as the ULID from which it was created. As a result, the UUID might
     * not be a valid RFC 9562 variant UUID. If this is the case, the UUID
     * returned from {@see UntypedUuid::toTypedUuid()} will be of the type
     * {@see \Ramsey\Identifier\Uuid\NonstandardUuid NonstandardUuid}.
     */
    public function toUuid(): UntypedUuid
    {
        return new UntypedUuid($this->bytes ?? $this->toBytes());
    }

    /**
     * Returns this ULID as a version 7 UUID instance
     *
     * This method differs from {@see self::toUuid()} in that the bytes of the
     * resulting UUID might be different from the original ULID. The two values
     * might not be binary-equal!
     *
     * A version 7 UUID has its version and its variant in six bits that a ULID
     * uses for other things, and this method writes them there.
     *
     * A ULID created by {@see \Ramsey\Identifier\Ulid\UlidFactory UlidFactory}
     * with its default bytes generator has zeros in those six bits, so the
     * version 7 UUID has the same timestamp, the same fraction of the
     * millisecond, and the same counter. Any other ULID may have other values
     * in those bits, and the UUID does not keep them.
     */
    public function toUuidV7(): UuidV7
    {
        return UuidV7::fromRawBytes($this->bytes ?? $this->toBytes());
    }

    #[Override]
    private function isSameKind(Identifier $other): bool
    {
        return $other instanceof Ulid;
    }

    /**
     * @return non-empty-string | null
     */
    #[Override]
    private function sortKeyFromString(string $value): ?string
    {
        return CrockfordBase32::decode($value);
    }

    /**
     * Returns the function that creates the ULID from the 26 characters that
     * a factory of this package has built
     *
     * @return Closure(non-empty-string): static
     */
    private static function generatedStringCreator(): Closure
    {
        /** @var (Closure(non-empty-string): static) | null $creator */
        static $creator = null;

        if ($creator === null) {
            /** @var static $prototype */
            $prototype = (new ReflectionClass(static::class))->newInstanceWithoutConstructor();

            $creator = static function (string $string) use ($prototype): static {
                assert($string !== '');

                $ulid = clone $prototype;
                $ulid->ulid = $string; // @phpstan-ignore property.readOnlyAssignNotInConstructor
                $ulid->string = $string;

                return $ulid;
            };
        }

        return $creator;
    }
}
