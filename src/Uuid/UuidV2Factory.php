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
use DateTimeInterface;
use FastUuid\Exception\UuidExceptionInterface;
use FastUuid\Uuid as FastUuid;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Internal\UnixTime;
use Ramsey\Identifier\Service\Dce\Dce;
use Ramsey\Identifier\Service\Dce\DceIdentifierNotFound;
use Ramsey\Identifier\Service\Dce\SystemDce;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Ramsey\Identifier\TimeBasedUuidFactory;
use Ramsey\Identifier\Uuid\Internal\Binary;
use Ramsey\Identifier\Uuid\Internal\StandardFactory;
use Ramsey\Identifier\Uuid\Internal\Time;
use Random\RandomException;

use function bin2hex;
use function pack;
use function strlen;

/**
 * A factory for creating version 2, DCE Security UUIDs
 *
 * When the fast_uuid extension creates a UUID whose node is a RandomNic, which
 * is the default, this factory does not ask the RandomNic for its address, and
 * the extension draws a random node for that UUID.
 */
final class UuidV2Factory implements TimeBasedUuidFactory
{
    use StandardFactory;

    private readonly bool $hasMicrotime;

    /**
     * @param Dce $dce A service that provides local identifiers when creating
     *     version 2 UUIDs; defaults to {@see SystemDce}
     * @param Nic $nic A NIC that provides the system MAC address value;
     *     defaults to {@see RandomNic}
     */
    public function __construct(
        private readonly Dce $dce = new SystemDce(),
        private readonly Nic $nic = new RandomNic(),
    ) {
        $this->hasMicrotime = function_exists('microtime');
    }

    /**
     * @param DceDomain $localDomain The local domain to which the local
     *     identifier belongs; this defaults to "Person," and if
     *     $localIdentifier is not provided, the factory will attempt to get a
     *     suitable local ID for the domain (e.g., the UID or GID of the user
     *     running the script)
     * @param int<0, 4294967295> | null $localIdentifier A 32-bit local
     *     identifier belonging to the local domain specified in `$localDomain`;
     *     if no identifier is provided, the factory will attempt to get a
     *     suitable local ID for the domain (e.g., the UID or GID of the user
     *     running the script)
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node The
     *     hardware address of the machine where this identifier was generated,
     *     as a 48-bit integer, a hexadecimal string, or a NIC that provides it
     * @param int | null $clockSequence A number used to help avoid duplicates
     *     that could arise when the clock is set backwards in time or the node
     *     ID changes; we take the modulo of this integer divided by 64, giving
     *     it an effective range of 0-63 (i.e., 6 bits)
     * @param DateTimeInterface | null $dateTime A date-time to use when
     *     creating the identifier
     *
     * @throws DceIdentifierNotFound
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     * @throws TimeSourceFailure
     */
    #[Override]
    public function create(
        DceDomain $localDomain = DceDomain::Person,
        ?int $localIdentifier = null,
        Nic | int | string | null $node = null,
        ?int $clockSequence = null,
        ?DateTimeInterface $dateTime = null,
    ): UuidV2 {
        $localIdentifier = $localIdentifier ?? match ($localDomain) {
            DceDomain::Person => $this->dce->userId(),
            DceDomain::Group => $this->dce->groupId(),
            default => $this->dce->orgId(),
        };

        if ($localIdentifier < 0 || $localIdentifier > 0xffffffff) {
            throw new InvalidArgument('The local identifier must be a positive 32-bit integer');
        }

        if ($dateTime === null && FastUuidExtension::isUsable()) {
            $uuid = $this->createWithExtension($localDomain, $localIdentifier, $node, $clockSequence);

            if ($uuid !== null) {
                return $uuid;
            }
        }

        if ($node === null) {
            $node = $this->nic->address();
        } elseif ($node instanceof Nic) {
            $node = $node->address();
        } else {
            $node = (new StaticNic($node))->address();
        }

        $nodeBytes = Binary::getNodeBytes($node);

        if ($dateTime === null) {
            $intervals = Time::getIntervalsForSeconds(
                $this->hasMicrotime ? microtime(true) : UnixTime::toSeconds(new DateTimeImmutable()),
            );
        } else {
            $intervals = Time::getIntervalsSinceGregorianEpoch($dateTime);
        }

        if ($clockSequence === null) {
            try {
                $clockSequence = random_int(0, 0x3f);
            } catch (RandomException $exception) {
                throw new RandomSourceFailure('Unable to get a random number from the system', previous: $exception);
            }
        }

        // The layout is that of version 1, with the local identifier in place
        // of the last 32 bits of the timestamp and the local domain in place of
        // the last eight bits of the clock sequence.
        return new UuidV2(pack(
            'NnnCC',
            $localIdentifier,
            $intervals >> 32 & 0xffff,
            $intervals >> 48 | 0x2000,
            $clockSequence & 0x3f | 0x80,
            $localDomain->value,
        ) . $nodeBytes);
    }

    /**
     * Returns the UUID that the fast_uuid extension makes, or null when this
     * library makes it instead
     *
     * The extension moves the timestamp of each UUID past the one before it
     * when it has both a node and a clock sequence, so this library creates
     * that UUID itself. A node that is a RandomNic is left to the extension,
     * which draws its own random node.
     *
     * @param int<0, 4294967295> $localIdentifier
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node
     *
     * @throws InvalidArgument if the node is not 1 to 12 hexadecimal
     *     characters
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     */
    private function createWithExtension(
        DceDomain $localDomain,
        int $localIdentifier,
        Nic | int | string | null $node,
        ?int $clockSequence,
    ): ?UuidV2 {
        $node ??= $this->nic;

        if ($node instanceof RandomNic) {
            $address = null;
        } elseif ($clockSequence !== null) {
            return null;
        } else {
            $address = bin2hex(Binary::getNodeBytes(
                $node instanceof Nic ? $node->address() : (new StaticNic($node))->address(),
            ));
        }

        try {
            // The extension keeps the first six bits of a 14-bit clock
            // sequence, and this library keeps the last six bits of the
            // caller's number.
            return new UuidV2(FastUuid::uuid2(
                $localDomain->value,
                $localIdentifier,
                $address,
                $clockSequence === null ? null : ($clockSequence & 0x3f) << 8,
            )->toBytes());
        } catch (UuidExceptionInterface | RandomException) {
            return null;
        }
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): UuidV2
    {
        if (strlen($identifier) === 16) {
            return new UuidV2($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws DceIdentifierNotFound
     * @throws InvalidArgument
     * @throws RandomSourceFailure
     */
    #[Override]
    public function createFromDateTime(DateTimeInterface $dateTime): UuidV2
    {
        return $this->create(dateTime: $dateTime);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): UuidV2
    {
        if (strlen($identifier) === 32) {
            try {
                return new UuidV2($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a 32-character hexadecimal string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromInteger(int | string $identifier): UuidV2
    {
        /** @var UuidV2 */
        return $this->createFromIntegerInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): UuidV2
    {
        if (strlen($identifier) === 36) {
            try {
                return new UuidV2($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation');
    }

    #[Override]
    private function getVersion(): Version
    {
        return Version::DceSecurity;
    }
}
