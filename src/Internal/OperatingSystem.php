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

use function str_starts_with;

use const PHP_OS_FAMILY;

/**
 * Finds the family of the operating system that PHP is running on
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
final class OperatingSystem
{
    /**
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }

    /**
     * Returns the family of the operating system, from how the name that
     * php_uname() returns for the system begins
     *
     * A name that begins with "Windows", "Darwin", "Linux", or "AIX" is of the
     * family with that name. A name that begins with "FreeBSD", "OpenBSD",
     * "NetBSD", or "DragonFly" is of the family "BSD". A name that begins with
     * "SunOS" is of the family "Solaris". Any other name is of the family
     * "Unknown". The letters must be in the case shown here.
     *
     * When php_uname() is not available, as when it is listed in the
     * disable_functions setting, the family is PHP_OS_FAMILY.
     *
     * @return "Windows" | "BSD" | "Darwin" | "Solaris" | "AIX" | "Linux" | "Unknown"
     */
    public static function family(): string
    {
        if (!function_exists('php_uname')) {
            /** @var "Windows" | "BSD" | "Darwin" | "Solaris" | "AIX" | "Linux" | "Unknown" */
            return PHP_OS_FAMILY;
        }

        $name = php_uname('s');

        return match (true) {
            str_starts_with($name, 'Windows') => 'Windows',
            str_starts_with($name, 'Darwin') => 'Darwin',
            str_starts_with($name, 'Linux') => 'Linux',
            str_starts_with($name, 'AIX') => 'AIX',
            str_starts_with($name, 'FreeBSD'),
            str_starts_with($name, 'OpenBSD'),
            str_starts_with($name, 'NetBSD'),
            str_starts_with($name, 'DragonFly') => 'BSD',
            str_starts_with($name, 'SunOS') => 'Solaris',
            default => 'Unknown',
        };
    }
}
