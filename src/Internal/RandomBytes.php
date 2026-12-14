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

namespace Ramsey\Identifier\Internal;

use FastUuid\Exception\UuidExceptionInterface;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Random\RandomException;

/**
 * Gets random bytes from the fast_uuid extension when this library can use it,
 * and from PHP otherwise
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class RandomBytes
{
    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * @param int<1, max> $length
     *
     * @return non-empty-string
     *
     * @throws RandomSourceFailure if neither the extension nor PHP can get
     *     random bytes from the system
     */
    public static function generate(int $length): string
    {
        if (FastUuidExtension::$usable ?? FastUuidExtension::isUsable()) {
            try {
                return fast_uuid_random_bytes($length);
            } catch (UuidExceptionInterface | RandomException) {
                // PHP gets the bytes instead.
            }
        }

        try {
            return random_bytes($length);
        } catch (RandomException $exception) {
            throw new RandomSourceFailure('Unable to get random bytes from the system', previous: $exception);
        }
    }
}
