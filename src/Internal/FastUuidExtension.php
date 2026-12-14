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

use function version_compare;

/**
 * Says whether this library can use the fast_uuid extension
 *
 * The extension is usable when it is loaded and its version is the lowest
 * version that this library works with or a later one. The check is made once
 * and its result is kept for the rest of the process.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class FastUuidExtension
{
    private const string MINIMUM_VERSION = '0.10.0';

    /**
     * Whether this library can use the extension, or null until isUsable() is
     * first called
     *
     * Code that creates or converts an identifier reads this property and calls
     * isUsable() only when it is null, since reading a property takes less time
     * than calling a method. Only isUsable() sets it.
     */
    public static ?bool $usable = null;

    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns true when the fast_uuid extension is loaded and its version is
     * 0.10.0 or later
     */
    public static function isUsable(): bool
    {
        return self::$usable ??= extension_loaded('fast_uuid')
            && version_compare((string) phpversion('fast_uuid'), self::MINIMUM_VERSION, '>=');
    }
}
