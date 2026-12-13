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

namespace Ramsey\Identifier\Service\Dce;

use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\MissingFunction;
use Ramsey\Identifier\Internal\OperatingSystem;

use function min;
use function preg_match;
use function preg_split;
use function sprintf;
use function str_getcsv;
use function strrpos;
use function substr;
use function trim;

use const PREG_SPLIT_NO_EMPTY;

/**
 * Retrieves user, group, and organization IDs from the system for generating
 * DCE Security (version 2) UUIDs
 *
 * On Windows, the user and group IDs are read from the output of whoami. On
 * every other system, they are the effective user and group IDs of the
 * process, read with PHP's posix_geteuid() and posix_getegid() functions, or
 * from the output of id when the posix extension is not loaded.
 *
 * Organization IDs cannot be retrieved from the system. If using these, you
 * must provide a custom organization ID upon instantiation.
 */
final class SystemDce implements Dce
{
    /**
     * Pattern to match an identifier a command prints: decimal digits, with no
     * sign and no leading zero
     */
    private const string ID_PATTERN = '/^(?:0|[1-9]\d{0,9})$/D';

    /**
     * Pattern to match the SID of a built-in local group, S-1-5-32-RID, or of
     * a group of the machine or of a domain, S-1-5-21-X-Y-Z-RID
     *
     * Each number is written as Windows writes it, with no leading zero.
     */
    private const string WINDOWS_GROUP_SID_PATTERN = '/^S-1-5-(32|21(?:-(?:0|[1-9]\d*)){3})-(0|[1-9]\d{0,9})$/D';

    /**
     * @var int<0, 4294967295> | null
     */
    private static ?int $groupId = null;

    /**
     * @var int<0, 4294967295> | null
     */
    private static ?int $userId = null;

    private readonly bool $hasPosixGetegid;
    private readonly bool $hasPosixGeteuid;
    private readonly bool $hasShellExec;

    /**
     * @param int<0, 4294967295> | null $orgId An organization ID must be
     *     provided if using the {@see self::orgId()} method
     */
    public function __construct(private readonly ?int $orgId = null)
    {
        if ($this->orgId !== null && ($this->orgId < 0 || $this->orgId > 0xffffffff)) {
            throw new InvalidArgument('The DCE org ID must be a positive 32-bit integer or null');
        }

        $this->hasPosixGetegid = function_exists('posix_getegid');
        $this->hasPosixGeteuid = function_exists('posix_geteuid');
        $this->hasShellExec = function_exists('shell_exec');
    }

    /**
     * @throws DceIdentifierNotFound if unable to get a system group ID
     */
    #[Override]
    public function groupId(): int
    {
        if (self::$groupId === null) {
            try {
                $groupId = $this->getSystemGid();
            } catch (MissingFunction $exception) {
                $groupId = null;
            }

            if ($groupId === null) {
                throw new DceIdentifierNotFound(
                    message: 'Unable to get a group identifier using the system DCE service; please provide a custom '
                        . 'identifier or use a different DCE service class',
                    previous: $exception ?? null,
                );
            }

            self::$groupId = $groupId;
        }

        return self::$groupId;
    }

    /**
     * @throws DceIdentifierNotFound if an org identifier was not provided upon
     *     instantiation
     */
    #[Override]
    public function orgId(): int
    {
        if ($this->orgId === null) {
            throw new DceIdentifierNotFound(sprintf(
                'To use the org identifier, you must set $orgId when instantiating %s',
                self::class,
            ));
        }

        return $this->orgId;
    }

    /**
     * @throws DceIdentifierNotFound if unable to get a system user ID
     */
    #[Override]
    public function userId(): int
    {
        if (self::$userId === null) {
            try {
                $userId = $this->getSystemUid();
            } catch (MissingFunction $exception) {
                $userId = null;
            }

            if ($userId === null) {
                throw new DceIdentifierNotFound(
                    message: 'Unable to get a user identifier using the system DCE service; please provide a custom '
                        . 'identifier or use a different DCE service class',
                    previous: $exception ?? null,
                );
            }

            self::$userId = $userId;
        }

        return self::$userId;
    }

    /**
     * @return int<0, 4294967295> | null
     *
     * @throws MissingFunction
     */
    private function getPosixGid(): ?int
    {
        if ($this->hasPosixGetegid) {
            /** @var int<0, 4294967295> */
            return posix_getegid();
        }

        return $this->parseId($this->run('id -g'));
    }

    /**
     * @return int<0, 4294967295> | null
     *
     * @throws MissingFunction
     */
    private function getPosixUid(): ?int
    {
        if ($this->hasPosixGeteuid) {
            /** @var int<0, 4294967295> */
            return posix_geteuid();
        }

        return $this->parseId($this->run('id -u'));
    }

    /**
     * @return int<0, 4294967295> | null
     *
     * @throws MissingFunction
     */
    private function getSystemGid(): ?int
    {
        return match (OperatingSystem::family()) {
            'Windows' => $this->getWindowsGid(),
            default => $this->getPosixGid(),
        };
    }

    /**
     * @return int<0, 4294967295> | null
     *
     * @throws MissingFunction
     */
    private function getSystemUid(): ?int
    {
        return match (OperatingSystem::family()) {
            'Windows' => $this->getWindowsUid(),
            default => $this->getPosixUid(),
        };
    }

    /**
     * Returns a group identifier for a user on a Windows system
     *
     * Windows does not have the same concept as an effective POSIX GID for the
     * running script. Instead, we list the groups of the user running the
     * script, each with its SID (security identifier), and use the RID
     * (relative identifier) of one group as the GID.
     *
     * A built-in local group, such as Users, has an SID of the form
     * S-1-5-32-RID, and its RID is the same on every Windows system. A group
     * of the machine or of a domain has an SID of the form
     * S-1-5-21-X-Y-Z-RID. We return the lowest RID among the built-in groups,
     * or, for a user in no built-in group, the lowest RID among the groups of
     * the machine or domain. The order in which Windows lists the groups has
     * no effect on the result.
     *
     * @link https://learn.microsoft.com/en-us/windows-server/administration/windows-commands/whoami whoami
     * @link https://learn.microsoft.com/en-us/windows-server/identity/ad-ds/manage/understand-security-identifiers#well-known-sids Well-known SIDs
     *
     * @return int<0, 4294967295> | null
     *
     * @throws MissingFunction
     */
    private function getWindowsGid(): ?int
    {
        $response = $this->run('whoami /groups /fo csv /nh');

        $builtInRids = [];
        $otherRids = [];

        /** @var list<string> $lines */
        $lines = preg_split('/\r\n|\r|\n/', $response, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($lines as $line) {
            $sid = str_getcsv(string: $line, escape: '')[2] ?? '';

            if (preg_match(self::WINDOWS_GROUP_SID_PATTERN, $sid, $matches) !== 1) {
                continue;
            }

            $rid = (int) $matches[2];

            if ($rid > 0xffffffff) {
                continue;
            }

            if ($matches[1] === '32') {
                $builtInRids[] = $rid;
            } else {
                $otherRids[] = $rid;
            }
        }

        $rids = $builtInRids !== [] ? $builtInRids : $otherRids;

        if ($rids === []) {
            return null;
        }

        /** @var int<0, 4294967295> */
        return min($rids);
    }

    /**
     * Returns the user identifier for a user on a Windows system
     *
     * Windows does not have the same concept as an effective POSIX UID for the
     * running script. Instead, each user is uniquely identified by an SID
     * (security identifier). The SID includes three 32-bit unsigned integers
     * that make up a unique domain identifier, followed by an RID (relative
     * identifier) that we will use as the UID. The primary issue is that this
     * UID may not be unique to the system, since it is, instead, unique to the
     * domain.
     *
     * @link https://www.lifewire.com/what-is-an-sid-number-2626005 What Is an SID Number?
     * @link https://learn.microsoft.com/en-us/openspecs/windows_protocols/ms-dtyp/81d92bba-d22b-4a8c-908a-554ab29148ab Well-known SID Structures
     * @link https://learn.microsoft.com/en-us/windows-server/identity/ad-ds/manage/understand-security-identifiers#well-known-sids Well-known SIDs
     * @link https://www.windows-commandline.com/get-sid-of-user/ Get SID of user
     *
     * @return int<0, 4294967295> | null
     *
     * @throws MissingFunction
     */
    private function getWindowsUid(): ?int
    {
        $response = $this->run('whoami /user /fo csv /nh');

        if ($response === '') {
            return null;
        }

        $sid = str_getcsv(string: trim($response), escape: '')[1] ?? '';

        if (($lastHyphen = strrpos($sid, '-')) === false) {
            return null;
        }

        return $this->parseId(substr($sid, $lastHyphen + 1));
    }

    /**
     * Returns the identifier in the text a command printed, or null when the
     * text is not a number from 0 to 4294967295
     *
     * @return int<0, 4294967295> | null
     */
    private function parseId(string $text): ?int
    {
        $text = trim($text);

        if (preg_match(self::ID_PATTERN, $text) !== 1) {
            return null;
        }

        $id = (int) $text;

        /** @var int<0, 4294967295> | null */
        return $id <= 0xffffffff ? $id : null;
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
