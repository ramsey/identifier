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

use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\Integer128;
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Version;

use function is_string;
use function sprintf;
use function strlen;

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
     * @throws InvalidArgument
     */
    abstract public function createFromBytes(string $identifier): Uuid;

    /**
     * Returns the exception to throw after the UUID class refused a value that
     * has the length of a hexadecimal string or of a string with dashes
     *
     * When the value has the form its length suggests, the UUID class refused
     * it for its version or variant, and its own exception says so. Otherwise
     * the exception names the form the value must have.
     */
    private function chooseRefusal(string $identifier, InvalidArgument $refusal): InvalidArgument
    {
        if ($this->hasValidFormat($identifier)) {
            return $refusal;
        }

        return new InvalidArgument(match (strlen($identifier)) {
            32 => 'The identifier must be a 32-character hexadecimal string',
            default => 'The identifier must be a UUID in standard string representation',
        });
    }

    /**
     * @throws InvalidArgument
     */
    private function createFromIntegerInternal(int | string $identifier): Uuid
    {
        if (is_string($identifier)) {
            // A negative integer string is an integer, so it is refused below
            // as a negative int is.
            if (!IntegerString::isValid($identifier) && !IntegerString::isNegative($identifier)) {
                throw new InvalidArgument(sprintf('Invalid integer: "%s"', ReadableValue::ofString($identifier)));
            }

            try {
                return $this->createFromBytes(Integer128::fromDecimal($identifier));
            } catch (InvalidArgument $exception) {
                throw new InvalidArgument(
                    sprintf('Invalid version %d UUID: %s', $this->getVersion()->value, $identifier),
                    previous: $exception,
                );
            }
        }

        // An int has no more than 63 bits, so its version field is zero and it
        // is not a UUID of any version.
        throw new InvalidArgument(sprintf('Invalid version %d UUID: %d', $this->getVersion()->value, $identifier));
    }
}
