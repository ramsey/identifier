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
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Uuid\Internal\StandardFactory;
use Ramsey\Identifier\UuidFactory as UuidFactoryInterface;
use Random\RandomException;

use function bin2hex;
use function strlen;

/**
 * A factory for creating version 4, random UUIDs
 *
 * When the fast_uuid extension is loaded, the random bits of each UUID come
 * from the extension's generator.
 */
final class UuidV4Factory implements UuidFactoryInterface
{
    use StandardFactory;

    /**
     * For each hexadecimal digit, the digit that has the variant in its first
     * two bits and the same last two bits
     */
    private const array VARIANT = [
        '8', '9', 'a', 'b', '8', '9', 'a', 'b', '8', '9',
        'a' => 'a', 'b' => 'b', 'c' => '8', 'd' => '9', 'e' => 'a', 'f' => 'b',
    ];

    /**
     * @var (Closure(non-empty-string): UuidV4) | null
     */
    private static ?Closure $fromGeneratedString = null;

    /**
     * @throws RandomSourceFailure if PHP cannot get random bytes from the
     *     system
     */
    #[Override]
    public function create(): UuidV4
    {
        $fromGeneratedString = self::$fromGeneratedString ??= Closure::bind(
            static fn (): Closure => UuidV4::generatedStringCreator(),
            null,
            UuidV4::class,
        )();

        if (FastUuidExtension::$usable ?? FastUuidExtension::isUsable()) {
            try {
                return $fromGeneratedString(uuid_v4());
            } catch (UuidExceptionInterface | RandomException) {
                // This library's own code, below, creates the UUID.
            }
        }

        try {
            $string = bin2hex(random_bytes(18));
        } catch (RandomException $exception) {
            throw new RandomSourceFailure('Unable to get random bytes from the system', previous: $exception);
        }

        // Eighteen bytes make 36 characters. Four of them become the dashes,
        // one the version, and one has its first two bits set to the variant.
        $string[8] = $string[13] = $string[18] = $string[23] = '-';
        $string[14] = '4';
        $string[19] = self::VARIANT[$string[19]];

        return $fromGeneratedString($string);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromBytes(string $identifier): UuidV4
    {
        if (strlen($identifier) === 16) {
            return new UuidV4($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromHexadecimal(string $identifier): UuidV4
    {
        if (strlen($identifier) === 32) {
            try {
                return new UuidV4($identifier);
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
    public function createFromInteger(int | string $identifier): UuidV4
    {
        /** @var UuidV4 */
        return $this->createFromIntegerInternal($identifier);
    }

    /**
     * @throws InvalidArgument
     */
    #[Override]
    public function createFromString(string $identifier): UuidV4
    {
        if (strlen($identifier) === 36) {
            try {
                return new UuidV4($identifier);
            } catch (InvalidArgument $exception) {
                throw $this->chooseRefusal($identifier, $exception);
            }
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation');
    }

    #[Override]
    private function getVersion(): Version
    {
        return Version::Random;
    }
}
