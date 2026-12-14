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
use Ramsey\Identifier\Uuid\Internal\StandardFactory;
use Ramsey\Identifier\UuidFactory as UuidFactoryInterface;
use Random\RandomException;

use function strlen;

/**
 * A factory for creating version 8, custom format UUIDs
 */
final class UuidV8Factory implements UuidFactoryInterface
{
    use StandardFactory;

    /**
     * @var (Closure(non-empty-string): UuidV8) | null
     */
    private static ?Closure $fromGeneratedString = null;

    /**
     * Creates a new instance of an identifier
     *
     * The bytes provided may contain any value according to your application's
     * needs. Be aware, however, that other applications may not understand the
     * format and meaning of the value.
     *
     * @param string | null $bytes A 16-byte octet string. This is an open blob
     *     of data that you may fill with 128 bits of information. Be aware,
     *     however, bits 48 through 51 will be replaced with the UUID version
     *     field, and bits 64 and 65 will be replaced with the UUID variant. You
     *     MUST NOT rely on these bits for your application needs.
     *
     * @throws InvalidArgument if `$bytes` is null or is not a 16-byte octet
     *     string
     */
    #[Override]
    public function create(?string $bytes = null): UuidV8
    {
        if ($bytes === null || strlen($bytes) !== 16) {
            throw new InvalidArgument('To create a version 8 UUID, the bytes must be a 16-byte octet string');
        }

        if (FastUuidExtension::$usable ?? FastUuidExtension::isUsable()) {
            $fromGeneratedString = self::$fromGeneratedString ??= Closure::bind(
                static fn (): Closure => UuidV8::generatedStringCreator(),
                null,
                UuidV8::class,
            )();

            try {
                return $fromGeneratedString(uuid_v8($bytes));
            } catch (UuidExceptionInterface | RandomException) {
                // This library's own code, below, creates the UUID.
            }
        }

        return UuidV8::fromRawBytes($bytes);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): UuidV8
    {
        if (strlen($identifier) === 16) {
            return new UuidV8($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): UuidV8
    {
        if (strlen($identifier) === 32) {
            try {
                return new UuidV8($identifier);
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
    public function createFromInteger(int | string $identifier): UuidV8
    {
        /** @var UuidV8 */
        return $this->createFromIntegerInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): UuidV8
    {
        if (strlen($identifier) === 36) {
            try {
                return new UuidV8($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation');
    }

    #[Override]
    private function getVersion(): Version
    {
        return Version::Custom;
    }
}
