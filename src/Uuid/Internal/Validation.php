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

use Ramsey\Identifier\Uuid\DceDomain;
use Ramsey\Identifier\Uuid\Variant;

use function hexdec;
use function ord;
use function preg_match;
use function strcasecmp;
use function strlen;
use function strspn;
use function substr;

/**
 * A utility providing common validation functionality for UUIDs
 *
 * Each method takes a UUID as 16 bytes, as 32 hexadecimal characters, or as
 * the 36 characters of its string form, and tells the three apart by the
 * length of the value.
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait Validation
{
    /**
     * The variant for each value of the first four bits of the ninth byte
     *
     * @link https://www.rfc-editor.org/rfc/rfc9562#section-4.1 RFC 9562, section 4.1. Variant Field
     */
    private const array VARIANTS = [
        Variant::Ncs, Variant::Ncs, Variant::Ncs, Variant::Ncs,
        Variant::Ncs, Variant::Ncs, Variant::Ncs, Variant::Ncs,
        Variant::Rfc, Variant::Rfc, Variant::Rfc, Variant::Rfc,
        Variant::Microsoft, Variant::Microsoft,
        Variant::Future, Variant::Future,
    ];

    /**
     * Returns a Domain for a UUID that has a valid format, if available
     *
     * The domain field is only relevant to version 2 UUIDs.
     */
    private function getLocalDomainFromUuid(string $uuid): ?DceDomain
    {
        return DceDomain::tryFrom(match (strlen($uuid)) {
            16 => ord($uuid[9]),
            32 => (int) hexdec(substr($uuid, 18, 2)),
            default => (int) hexdec(substr($uuid, 21, 2)),
        });
    }

    /**
     * Returns the variant of a UUID that has a valid format
     */
    private function getVariantFromUuid(string $uuid): Variant
    {
        return self::VARIANTS[match (strlen($uuid)) {
            16 => ord($uuid[8]) >> 4,
            32 => (int) hexdec($uuid[16]),
            default => (int) hexdec($uuid[19]),
        }];
    }

    /**
     * Returns the value of the version field of a UUID that has a valid format
     *
     * @param bool $guid Whether 16 bytes are in the byte order of a Microsoft
     *     GUID, which has the version in the eighth byte
     */
    private function getVersionFromUuid(string $uuid, bool $guid = false): int
    {
        return match (strlen($uuid)) {
            16 => ord($uuid[$guid ? 7 : 6]) >> 4,
            32 => (int) hexdec($uuid[12]),
            default => (int) hexdec($uuid[14]),
        };
    }

    /**
     * Returns true if the value is 16 bytes, 32 hexadecimal characters, or a
     * UUID in its string form
     */
    private function hasValidFormat(string $uuid): bool
    {
        return match (strlen($uuid)) {
            16 => true,
            32 => strspn($uuid, Mask::HEX) === 32,
            36 => preg_match(Pattern::STRING, $uuid) === 1,
            default => false,
        };
    }

    /**
     * Returns true if the given standard string, hexadecimal, or byte
     * representation of a UUID is a Max UUID
     */
    private function isMax(string $uuid): bool
    {
        return match (strlen($uuid)) {
            16 => $uuid === "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff",
            32 => strcasecmp($uuid, 'ffffffffffffffffffffffffffffffff') === 0,
            36 => strcasecmp($uuid, 'ffffffff-ffff-ffff-ffff-ffffffffffff') === 0,
            default => false,
        };
    }

    /**
     * Returns true if the given standard string, hexadecimal, or byte
     * representation of a UUID is a Nil UUID
     */
    private function isNil(string $uuid): bool
    {
        return match (strlen($uuid)) {
            16 => $uuid === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00",
            32 => $uuid === '00000000000000000000000000000000',
            36 => $uuid === '00000000-0000-0000-0000-000000000000',
            default => false,
        };
    }
}
