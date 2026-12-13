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

use DateTimeInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\Integer128;
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Service\Dce\Dce;
use Ramsey\Identifier\Service\Dce\DceIdentifierNotFound;
use Ramsey\Identifier\Service\Dce\SystemDce;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Internal\Validation;
use Ramsey\Identifier\UuidFactory as UuidFactoryInterface;

use function is_int;
use function is_string;
use function pack;
use function sprintf;
use function strlen;

/**
 * A factory that generates UUIDs
 */
final class UuidFactory implements UuidFactoryInterface
{
    use Validation;

    private ?UuidV1Factory $v1Factory = null;
    private ?UuidV2Factory $v2Factory = null;
    private ?UuidV3Factory $v3Factory = null;
    private ?UuidV4Factory $v4Factory = null;
    private ?UuidV5Factory $v5Factory = null;
    private ?UuidV6Factory $v6Factory = null;
    private ?UuidV7Factory $v7Factory = null;
    private ?UuidV8Factory $v8Factory = null;

    /**
     * @param Nic | null $nic A NIC that provides the node of version 1, 2, and
     *     6 UUIDs; defaults to {@see RandomNic}
     * @param Dce | null $dce A service that provides the local identifiers of
     *     version 2 UUIDs; defaults to {@see SystemDce}
     */
    public function __construct(
        private readonly ?Nic $nic = null,
        private readonly ?Dce $dce = null,
    ) {
    }

    #[Override]
    public function create(): UuidV4
    {
        return ($this->v4Factory ??= new UuidV4Factory())->create();
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): UntypedUuid
    {
        if (strlen($identifier) === 16) {
            return new UntypedUuid($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): UntypedUuid
    {
        if (strlen($identifier) === 32) {
            return new UntypedUuid($identifier);
        }

        throw new InvalidArgument('The identifier must be a 32-character hexadecimal string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): UntypedUuid
    {
        if (is_int($identifier)) {
            if ($identifier < 0) {
                throw new InvalidArgument('Unable to create a UUID from a negative integer');
            }

            return new UntypedUuid("\x00\x00\x00\x00\x00\x00\x00\x00" . pack('J', $identifier));
        }

        if (IntegerString::isNegative($identifier)) {
            throw new InvalidArgument('Unable to create a UUID from a negative integer');
        }

        if (!IntegerString::isValid($identifier)) {
            throw new InvalidArgument(sprintf('Invalid integer: "%s"', ReadableValue::ofString($identifier)));
        }

        try {
            $bytes = Integer128::fromDecimal($identifier);
        } catch (InvalidArgument $exception) {
            throw new InvalidArgument(sprintf('Invalid UUID: %s', $identifier), previous: $exception);
        }

        return new UntypedUuid($bytes);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): UntypedUuid
    {
        if (strlen($identifier) === 36) {
            return new UntypedUuid($identifier);
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation (with dashes)');
    }

    /**
     * Creates a Max UUID with all bits set to one (1)
     */
    public function max(): MaxUuid
    {
        return new MaxUuid();
    }

    /**
     * Creates a Nil UUID with all bits set to zero (0)
     */
    public function nil(): NilUuid
    {
        return new NilUuid();
    }

    /**
     * Creates a version 1, Gregorian time UUID
     *
     * @param int<0, 281474976710655> | non-empty-string | null $node A 48-bit
     *     integer or hexadecimal string representing the hardware address of
     *     the machine where this identifier was generated
     * @param int | null $clockSequence A number used to help avoid duplicates
     *     that could arise when the clock is set backwards in time or the node
     *     ID changes; we take the modulo of this integer divided by 16,384,
     *     giving it an effective range of 0-16383 (i.e., 14 bits)
     * @param DateTimeInterface | null $dateTime A date-time to use when
     *     creating the identifier
     *
     * @throws InvalidArgument if parameters are not legal values
     */
    public function v1(
        int | string | null $node = null,
        ?int $clockSequence = null,
        ?DateTimeInterface $dateTime = null,
    ): UuidV1 {
        $this->v1Factory ??= new UuidV1Factory($this->nic ?? new RandomNic());

        return $this->v1Factory->create($node, $clockSequence, $dateTime);
    }

    /**
     * Creates a version 2, DCE Security UUID
     *
     * @param DceDomain $localDomain The local domain to which the local
     *     identifier belongs; this MUST default to a suitable domain for the
     *     implementation
     * @param int<0, 4294967295> | null $localIdentifier A 32-bit local
     *     identifier belonging to the local domain specified in `$localDomain`;
     *     if no identifier is provided, the factory SHOULD attempt to get a
     *     suitable local ID for the domain (e.g., the UID or GID of the user
     *     running the script)
     * @param int<0, 281474976710655> | non-empty-string | null $node A 48-bit
     *     integer or hexadecimal string representing the hardware address of
     *     the machine where this identifier was generated
     * @param int | null $clockSequence A number used to help avoid duplicates
     *     that could arise when the clock is set backwards in time or the node
     *     ID changes; we take the modulo of this integer divided by 64, giving
     *     it an effective range of 0-63 (i.e., 6 bits)
     * @param DateTimeInterface | null $dateTime A date-time to use when
     *     creating the identifier
     *
     * @throws InvalidArgument if parameters are not legal values
     * @throws DceIdentifierNotFound if unable to obtain a DCE identifier
     */
    public function v2(
        DceDomain $localDomain = DceDomain::Person,
        ?int $localIdentifier = null,
        int | string | null $node = null,
        ?int $clockSequence = null,
        ?DateTimeInterface $dateTime = null,
    ): UuidV2 {
        $this->v2Factory ??= new UuidV2Factory($this->dce ?? new SystemDce(), $this->nic ?? new RandomNic());

        return $this->v2Factory->create($localDomain, $localIdentifier, $node, $clockSequence, $dateTime);
    }

    /**
     * Creates a version 3, name-based (MD5) UUID
     *
     * @param NamespaceId | Uuid | string $namespace The UUID namespace to use
     *     when creating this version 3 identifier
     * @param string $name The name used to create the version 3 identifier in
     *     the given namespace
     *
     * @throws InvalidArgument if parameters are not legal values
     */
    public function v3(NamespaceId | Uuid | string $namespace, string $name): UuidV3
    {
        if (is_string($namespace)) {
            $namespace = match (strlen($namespace)) {
                36 => $this->createFromString($namespace),
                32 => $this->createFromHexadecimal($namespace),
                16 => $this->createFromBytes($namespace),
                default => throw new InvalidArgument(sprintf(
                    'Invalid UUID namespace: "%s"',
                    ReadableValue::ofString($namespace),
                )),
            };
        }

        return ($this->v3Factory ??= new UuidV3Factory())->create($namespace, $name);
    }

    /**
     * Creates a version 4, random UUID
     */
    public function v4(): UuidV4
    {
        return ($this->v4Factory ??= new UuidV4Factory())->create();
    }

    /**
     * Creates a version 5, name-based (SHA-1) UUID
     *
     * @param NamespaceId | Uuid | string $namespace The UUID namespace to use
     *     when creating this version 5 identifier
     * @param string $name The name used to create the version 5 identifier in
     *     the given namespace
     *
     * @throws InvalidArgument if parameters are not legal values
     */
    public function v5(NamespaceId | Uuid | string $namespace, string $name): UuidV5
    {
        if (is_string($namespace)) {
            $namespace = match (strlen($namespace)) {
                36 => $this->createFromString($namespace),
                32 => $this->createFromHexadecimal($namespace),
                16 => $this->createFromBytes($namespace),
                default => throw new InvalidArgument(sprintf(
                    'Invalid UUID namespace: "%s"',
                    ReadableValue::ofString($namespace),
                )),
            };
        }

        return ($this->v5Factory ??= new UuidV5Factory())->create($namespace, $name);
    }

    /**
     * Creates a version 6, reordered Gregorian time UUID
     *
     * @param int<0, 281474976710655> | non-empty-string | null $node A 48-bit
     *     integer or hexadecimal string representing the hardware address of
     *     the machine where this identifier was generated
     * @param int | null $clockSequence A number used to help avoid duplicates
     *     that could arise when the clock is set backwards in time or the node
     *     ID changes; we take the modulo of this integer divided by 16,384,
     *     giving it an effective range of 0-16383 (i.e., 14 bits)
     * @param DateTimeInterface | null $dateTime A date-time to use when
     *     creating the identifier
     *
     * @throws InvalidArgument if parameters are not legal values
     */
    public function v6(
        int | string | null $node = null,
        ?int $clockSequence = null,
        ?DateTimeInterface $dateTime = null,
    ): UuidV6 {
        $this->v6Factory ??= new UuidV6Factory($this->nic ?? new RandomNic());

        return $this->v6Factory->create($node, $clockSequence, $dateTime);
    }

    /**
     * Creates a version 7, Unix Epoch time UUID
     *
     * @param DateTimeInterface | null $dateTime A date-time to use when
     *     creating the identifier
     *
     * @throws InvalidArgument if `$dateTime` is not a legal value
     */
    public function v7(?DateTimeInterface $dateTime = null): UuidV7
    {
        return ($this->v7Factory ??= new UuidV7Factory())->create($dateTime);
    }

    /**
     * Creates a version 8, custom format UUID
     *
     * The bytes provided may contain any value according to your application's
     * needs. Be aware, however, that other applications may not understand the
     * format and meaning of the value.
     *
     * @param string $bytes A 16-byte octet string. This is an open blob of data
     *     that you may fill with 128 bits of information. Be aware, however,
     *     bits 48 through 51 will be replaced with the UUID version field, and
     *     bits 64 and 65 will be replaced with the UUID variant. Your
     *     application SHOULD NOT set these bits, since they will be
     *     overwritten.
     *
     * @throws InvalidArgument if `$bytes` is not a legal value
     */
    public function v8(string $bytes): UuidV8
    {
        return ($this->v8Factory ??= new UuidV8Factory())->create($bytes);
    }
}
