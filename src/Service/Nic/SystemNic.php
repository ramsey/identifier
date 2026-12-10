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

namespace Ramsey\Identifier\Service\Nic;

use Override;
use Psr\SimpleCache\CacheException;
use Psr\SimpleCache\CacheInterface;
use Ramsey\Identifier\Exception\MissingFunction;
use Ramsey\Identifier\Internal\OperatingSystem;

use function explode;
use function is_string;
use function preg_match;
use function preg_match_all;
use function str_replace;
use function trim;
use function vsprintf;

use const GLOB_NOSORT;
use const PREG_PATTERN_ORDER;

/**
 * A NIC that attempts to retrieve a MAC address from the system
 *
 * On Linux, the address is read from the sysfs interface, and from the output
 * of netstat when sysfs has none. On Windows, it is read with PHP's
 * net_get_interfaces() function, and from the output of ipconfig when that
 * function finds none. On Solaris and illumos, it is read from the output of
 * dladm. On macOS, it is read from the output of ifconfig, and on FreeBSD,
 * OpenBSD, NetBSD, DragonFly, and AIX from the output of netstat. On any other
 * system, and when no address is found, a {@see RandomNic} generates one.
 */
final class SystemNic implements Nic
{
    /**
     * Pattern to match addresses in ifconfig, ipconfig, and netstat output,
     * and in what net_get_interfaces() returns
     *
     * An address is six pairs of hexadecimal digits joined by colons or by
     * hyphens. Six pairs that are part of a longer run of digits and
     * separators, such as a DHCPv6 identifier in ipconfig output, are not an
     * address.
     */
    private const string IFCONFIG_PATTERN =
        '/(?<![0-9a-f:-])[0-9a-f]{2}([:-])[0-9a-f]{2}(?:\1[0-9a-f]{2}){4}(?![0-9a-f:-])/i';

    /**
     * Pattern to match the address of a link in netstat output on AIX
     *
     * AIX joins the pairs with periods and leaves out the first digit of a
     * pair when that digit is zero, as in 8.0.27.b8.42.c6. The address
     * follows the number of the link, such as link#2, on the same line.
     */
    private const string AIX_NETSTAT_PATTERN =
        '/(?<!\S)link#\d+[ \t]+([0-9a-f]{1,2}(?:\.[0-9a-f]{1,2}){5})(?!\S)/i';

    /**
     * Pattern to match a line of dladm output that is an address
     *
     * dladm leaves out the first digit of a pair when that digit is zero, as
     * in 8:0:27:b8:42:c6.
     */
    private const string DLADM_PATTERN = '/^[0-9a-f]{1,2}(?::[0-9a-f]{1,2}){5}$/im';

    /**
     * Pattern to match addresses in sysfs stream output
     */
    private const string SYSFS_PATTERN = '/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/i';

    /**
     * The cache key is generated from the Adler-32 checksum of this class name
     *
     * ```
     * hash('adler32', SystemNic::class);
     * ```
     */
    private const string CACHE_KEY = '__ramsey_id_34f20f6f';

    /**
     * The system address, stored statically for better performance
     *
     * @var non-empty-string | null
     */
    private static ?string $address = null;

    private readonly bool $hasFileGetContents;
    private readonly bool $hasGlob;
    private readonly bool $hasIsReadable;
    private readonly bool $hasNetGetInterfaces;
    private readonly bool $hasShellExec;

    /**
     * @param CacheInterface | null $cache An optional PSR-16 cache instance to
     *     cache the system address for faster lookups. Be aware that use of a
     *     centralized cache might have unintended consequences if you wish to
     *     use machine-specific addresses. If you wish for machine-specific
     *     addresses, use of a machine-local cache, such as APCu, is preferable.
     */
    public function __construct(private readonly ?CacheInterface $cache = null)
    {
        $this->hasFileGetContents = function_exists('file_get_contents');
        $this->hasGlob = function_exists('glob');
        $this->hasIsReadable = function_exists('is_readable');
        $this->hasNetGetInterfaces = function_exists('net_get_interfaces');
        $this->hasShellExec = function_exists('shell_exec');
    }

    #[Override]
    public function address(): string
    {
        if (self::$address === null) {
            try {
                self::$address = $this->getAddressFromCache();
            } catch (CacheException $cacheException) {
                throw new MacAddressNotFound(
                    message: 'Unable to retrieve MAC address from cache',
                    previous: $cacheException,
                );
            }
        }

        return self::$address;
    }

    /**
     * @return non-empty-string
     *
     * @throws CacheException
     */
    private function getAddressFromCache(): string
    {
        /** @var string | null $address */
        $address = $this->cache?->get(self::CACHE_KEY);

        if ($address === null || $address === '') {
            $address = $this->getAddressFromSystem();
            $this->cache?->set(self::CACHE_KEY, $address);
        }

        return $address;
    }

    /**
     * Returns the system address if it can find it
     *
     * @return non-empty-string
     */
    private function getAddressFromSystem(): string
    {
        try {
            $address = $this->getSysfs();
        } catch (MissingFunction) {
            $address = '';
        }

        if ($address === '') {
            $address = $this->getNetworkInterfaces();
        }

        if ($address === '') {
            try {
                $address = match (OperatingSystem::family()) {
                    'AIX' => $this->getNetstatOnAix(),
                    'Solaris' => $this->getDladm(),
                    default => $this->getIfconfig(),
                };
            } catch (MissingFunction) {
                $address = '';
            }
        }

        if ($address === '') {
            // If all else fails, generate a random MAC address.
            $address = (new RandomNic())->address();
        }

        /** @var non-empty-string */
        return str_replace([':', '-'], '', $address);
    }

    /**
     * Returns the MAC address from the first physical link on Solaris and
     * illumos via dladm, with two digits in each pair
     *
     * @throws MissingFunction
     */
    private function getDladm(): string
    {
        $dladm = $this->run('/usr/sbin/dladm show-phys -m -p -o address');
        preg_match_all(self::DLADM_PATTERN, $dladm, $matches, PREG_PATTERN_ORDER);

        return $this->firstWithTwoDigitsInEachPair($matches[0], ':');
    }

    /**
     * Returns the MAC address from the first link on AIX via netstat, with
     * two digits in each pair
     *
     * @throws MissingFunction
     */
    private function getNetstatOnAix(): string
    {
        $netstat = $this->run('netstat -in');
        preg_match_all(self::AIX_NETSTAT_PATTERN, $netstat, $matches, PREG_PATTERN_ORDER);

        return $this->firstWithTwoDigitsInEachPair($matches[1], '.');
    }

    /**
     * Returns the first address that is not all zeros, with two digits in
     * each pair and colons between the pairs
     *
     * @param list<string> $addresses Addresses of six pairs, any of which may
     *     leave out its first digit when that digit is zero
     * @param non-empty-string $separator The character between the pairs
     */
    private function firstWithTwoDigitsInEachPair(array $addresses, string $separator): string
    {
        foreach ($addresses as $address) {
            $address = vsprintf('%02s:%02s:%02s:%02s:%02s:%02s', explode($separator, $address));

            if ($address !== '00:00:00:00:00:00') {
                return $address;
            }
        }

        return '';
    }

    /**
     * Returns the MAC address from the first system interface via ifconfig,
     * ipconfig, or netstat, or an empty string on a system for which this
     * class has no command
     *
     * @throws MissingFunction
     */
    private function getIfconfig(): string
    {
        $command = match (OperatingSystem::family()) {
            'Windows' => 'ipconfig /all',
            'Darwin' => 'ifconfig',
            'BSD' => 'netstat -in',
            'Linux' => 'netstat -ie',
            default => null,
        };

        if ($command === null) {
            return '';
        }

        $ifconfig = $this->run($command);
        preg_match_all(self::IFCONFIG_PATTERN, $ifconfig, $matches, PREG_PATTERN_ORDER);

        foreach ($matches[0] as $address) {
            if ($address !== '00:00:00:00:00:00' && $address !== '00-00-00-00-00-00') {
                return $address;
            }
        }

        return '';
    }

    /**
     * Returns the MAC address from the first network interface on Windows that
     * has one, via net_get_interfaces()
     *
     * The interfaces are read in the order the function returns them. A value
     * is an address when the whole of it is six pairs of hexadecimal digits,
     * so the eight pairs of a tunnel adapter are not an address.
     */
    private function getNetworkInterfaces(): string
    {
        if (!$this->hasNetGetInterfaces || OperatingSystem::family() !== 'Windows') {
            return '';
        }

        $interfaces = @net_get_interfaces();

        if ($interfaces === false) {
            return '';
        }

        foreach ($interfaces as $interface) {
            $address = $interface['mac'] ?? null;

            if (
                is_string($address)
                && $address !== '00:00:00:00:00:00'
                && $address !== '00-00-00-00-00-00'
                && preg_match(self::IFCONFIG_PATTERN, $address, $matches) === 1
                && $matches[0] === $address
            ) {
                return $address;
            }
        }

        return '';
    }

    /**
     * Returns the MAC address from the first system interface via the sysfs
     * interface
     *
     * @throws MissingFunction
     */
    private function getSysfs(): string
    {
        if (OperatingSystem::family() !== 'Linux') {
            return '';
        }

        foreach ($this->findPaths('/sys/class/net/*/address') as $path) {
            if ($this->isReadable($path)) {
                $address = trim($this->readFile($path));
                if ($address !== '00:00:00:00:00:00' && preg_match(self::SYSFS_PATTERN, $address)) {
                    return $address;
                }
            }
        }

        return '';
    }

    /**
     * Returns the paths that match the pattern, in the order the system
     * returns them
     *
     * @return list<string>
     *
     * @throws MissingFunction if glob() is not available on this system
     */
    private function findPaths(string $pattern): array
    {
        if (!$this->hasGlob) {
            throw new MissingFunction('glob() is not available on this system');
        }

        $paths = @glob($pattern, GLOB_NOSORT);

        return $paths ?: [];
    }

    /**
     * Returns true if the file exists and is readable
     *
     * @throws MissingFunction if is_readable() is not available on this system
     */
    private function isReadable(string $filename): bool
    {
        if (!$this->hasIsReadable) {
            throw new MissingFunction('is_readable() is not available on this system');
        }

        return is_readable($filename);
    }

    /**
     * Returns the entire contents of the file
     *
     * @throws MissingFunction if file_get_contents() is not available on this
     *     system
     */
    private function readFile(string $filename): string
    {
        if (!$this->hasFileGetContents) {
            throw new MissingFunction('file_get_contents() is not available on this system');
        }

        return (string) file_get_contents($filename);
    }

    /**
     * Executes the command and returns its full output
     *
     * @throws MissingFunction if shell_exec() is not available on this system
     */
    private function run(string $command): string
    {
        if (!$this->hasShellExec) {
            throw new MissingFunction('shell_exec() is not available on this system');
        }

        // Redirect stderr to stdout.
        return (string) @shell_exec($command . ' 2>&1');
    }
}
