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

namespace Ramsey\Identifier\Ulid;

use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Ulid as UlidInterface;
use Ramsey\Identifier\Ulid\Internal\Standard;

use function sprintf;

/**
 * The Nil ULID is a special form of ULID that has all 128 bits set to zero
 * (`0`)
 *
 * @link https://github.com/ulid/spec ULID specification
 */
final class NilUlid implements UlidInterface
{
    use Standard;

    private const string NIL = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00";

    /**
     * @param non-empty-string $ulid A representation of the Nil ULID in
     *     Crockford base-32, hexadecimal, or byte form
     *
     * @throws InvalidArgument
     */
    public function __construct(string $ulid = self::NIL)
    {
        if (
            $ulid !== self::NIL
            && $ulid !== '00000000000000000000000000'
            && $ulid !== '00000000000000000000000000000000'
        ) {
            throw new InvalidArgument(sprintf('Invalid Nil ULID: "%s"', ReadableValue::ofIdentifier($ulid)));
        }

        $this->ulid = $ulid;
        $this->bytes = self::NIL;
    }
}
