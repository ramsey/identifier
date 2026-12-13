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

use Closure;
use Ramsey\Identifier\Exception\InvalidArgument;
use ReflectionClass;

use function assert;
use function chr;
use function strlen;

/**
 * Creates a UUID of the class's version from any 16 bytes, or from the string
 * that a factory of this package has built
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait FromRawBytes
{
    /**
     * Sixteen bytes with every bit set apart from the four of the version and
     * the two of the variant
     */
    private const string WITHOUT_VERSION_AND_VARIANT = "\xff\xff\xff\xff\xff\xff\x0f\xff"
        . "\x3f\xff\xff\xff\xff\xff\xff\xff";

    /**
     * Creates the UUID from any 16 bytes, setting the version and variant
     *
     * @internal Not intended for use outside ramsey/identifier; may change
     *     without notice.
     *
     * @throws InvalidArgument if the string is not 16 bytes long
     */
    public static function fromRawBytes(string $bytes): static
    {
        if (strlen($bytes) !== 16) {
            throw new InvalidArgument(
                'When applying the version and variant bits, the bytes must be a 16-byte octet string',
            );
        }

        // The class is built once without its constructor, and each UUID is a
        // copy of that object with its bytes set.
        /** @var static | null $prototype */
        static $prototype = null;

        // Sixteen bytes that are zero apart from the version, in the high
        // four bits of the seventh byte, and the variant, in the high two bits
        // of the ninth.
        /** @var string $bits */
        static $bits = '';

        if ($prototype === null) {
            $prototype = (new ReflectionClass(static::class))->newInstanceWithoutConstructor();
            $bits = "\x00\x00\x00\x00\x00\x00" . chr($prototype->getVersion()->value << 4)
                . "\x00\x80\x00\x00\x00\x00\x00\x00\x00";
        }

        // The mask clears the bits of the version and the variant in a copy
        // of the bytes, and the second operation sets them.
        /** @var non-empty-string $versioned */
        $versioned = $bytes & self::WITHOUT_VERSION_AND_VARIANT | $bits;

        $uuid = clone $prototype;
        $uuid->uuid = $versioned; // @phpstan-ignore property.readOnlyAssignNotInConstructor

        return $uuid;
    }

    /**
     * Returns the function that creates the UUID from the standard string
     * representation that a factory of this package has built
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

                $uuid = clone $prototype;
                $uuid->uuid = $string; // @phpstan-ignore property.readOnlyAssignNotInConstructor
                $uuid->string = $string;

                return $uuid;
            };
        }

        return $creator;
    }
}
