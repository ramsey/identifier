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

use Closure;
use FastUuid\Exception\UuidExceptionInterface;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Internal\Binary;
use Ramsey\Identifier\Uuid\Internal\StandardFactory;
use Ramsey\Identifier\UuidFactory as UuidFactoryInterface;
use Random\RandomException;

use function bin2hex;
use function sha1;
use function strlen;
use function substr;

/**
 * A factory for creating version 5, name-based (SHA-1) UUIDs
 */
final class UuidV5Factory implements UuidFactoryInterface
{
    use StandardFactory;

    /**
     * @var (Closure(non-empty-string): UuidV5) | null
     */
    private static ?Closure $fromGeneratedString = null;

    /**
     * @param NamespaceId | Uuid | null $namespace The UUID namespace to use
     *     when creating this version 5 identifier; it cannot be null
     * @param string | null $name The name used to create the version 5
     *     identifier in the given namespace; it cannot be null
     *
     * @throws InvalidArgument
     */
    #[Override]
    public function create(NamespaceId | Uuid | null $namespace = null, ?string $name = null): UuidV5
    {
        if ($namespace === null) {
            throw new InvalidArgument('When creating version 5 UUIDs, the namespace cannot be null');
        }

        if ($name === null) {
            throw new InvalidArgument('When creating version 5 UUIDs, the name cannot be null');
        }

        $namespaceBytes = $namespace instanceof NamespaceId
            ? $namespace->value
            : Binary::getNetworkBytes($namespace);

        if (FastUuidExtension::$usable ?? FastUuidExtension::isUsable()) {
            $fromGeneratedString = self::$fromGeneratedString ??= Closure::bind(
                static fn (): Closure => UuidV5::generatedStringCreator(),
                null,
                UuidV5::class,
            )();

            try {
                return $fromGeneratedString(uuid_v5(bin2hex($namespaceBytes), $name));
            } catch (UuidExceptionInterface | RandomException) {
                // This library's own code, below, creates the UUID.
            }
        }

        return UuidV5::fromRawBytes(substr(sha1($namespaceBytes . $name, true), 0, 16));
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): UuidV5
    {
        if (strlen($identifier) === 16) {
            return new UuidV5($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): UuidV5
    {
        if (strlen($identifier) === 32) {
            try {
                return new UuidV5($identifier);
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
    public function createFromInteger(int | string $identifier): UuidV5
    {
        /** @var UuidV5 */
        return $this->createFromIntegerInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): UuidV5
    {
        if (strlen($identifier) === 36) {
            try {
                return new UuidV5($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation');
    }

    #[Override]
    private function getVersion(): Version
    {
        return Version::NameSha1;
    }
}
