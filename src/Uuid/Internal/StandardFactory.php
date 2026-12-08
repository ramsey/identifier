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

use Brick\Math\BigInteger;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Version;
use Throwable;

use function is_string;
use function sprintf;
use function str_pad;
use function strlen;

use const STR_PAD_LEFT;

/**
 * Provides common methods for UUID factories
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait StandardFactory
{
    use Validation;

    /**
     * Returns the Version enum for the UUID type represented by the class using
     * this trait
     *
     * We use this in the message for an integer that is not a UUID of the
     * version.
     */
    abstract private function getVersion(): Version;

    /**
     * Returns the name of the UUID class to use when instantiating UUID
     * instances from this trait
     *
     * @return class-string<Uuid>
     */
    abstract private function getUuidClass(): string;

    /**
     * @throws InvalidArgument
     */
    private function createFromBytesInternal(string $identifier): Uuid
    {
        if (strlen($identifier) === 16) {
            /** @var Uuid */
            return new ($this->getUuidClass())($identifier);
        }

        throw new InvalidArgument('The identifier must be a 16-byte octet string');
    }

    /**
     * @throws InvalidArgument
     */
    private function createFromHexadecimalInternal(string $identifier): Uuid
    {
        if (strlen($identifier) === 32 && $this->hasValidFormat($identifier)) {
            /** @var Uuid */
            return new ($this->getUuidClass())($identifier);
        }

        throw new InvalidArgument('The identifier must be a 32-character hexadecimal string');
    }

    /**
     * @throws InvalidArgument
     */
    private function createFromIntegerInternal(int | string $identifier): Uuid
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
            return $this->createFromBytesInternal(str_pad($bigInteger->toBytes(false), 16, "\x00", STR_PAD_LEFT));
        } catch (Throwable $exception) {
            throw new InvalidArgument(
                sprintf('Invalid version %d UUID: %s', $this->getVersion()->value, $identifier),
                0,
                $exception,
            );
        }
    }

    /**
     * @throws InvalidArgument
     */
    private function createFromStringInternal(string $identifier): Uuid
    {
        if (strlen($identifier) === 36 && $this->hasValidFormat($identifier)) {
            /** @var Uuid */
            return new ($this->getUuidClass())($identifier);
        }

        throw new InvalidArgument('The identifier must be a UUID in standard string representation');
    }
}
