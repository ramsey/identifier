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

namespace Ramsey\Identifier\Uuid;

use DateTimeImmutable;
use Override;
use Ramsey\Identifier\Exception\BadMethodCall;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\NotConvertible;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\NodeBasedUuid;
use Ramsey\Identifier\TimeBasedUuid;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\Internal\Standard;

use function sprintf;
use function strlen;

/**
 * An untyped UUID is one in which the version and variant bits have not yet
 * been evaluated
 *
 * This does not mean the UUID is invalid; rather, this is a performance
 * feature.
 *
 * When creating a UUID instance from string, bytes, hexadecimal, or integer, it
 * is more performant to defer checking the version and variant bits until
 * later, i.e., when calling {@see self::getVersion()},
 * {@see self::getVariant()}, {@see self::getDateTime()}, and
 * {@see self::getNode()}.
 *
 * To access a typed version (e.g., {@see UuidV4}, {@see UuidV7}, etc.), call
 * {@see self::toTypedUuid()} on any UntypedUuid instance.
 */
final class UntypedUuid implements NodeBasedUuid, TimeBasedUuid
{
    use Standard;

    private ?Variant $variant = null;
    private Version | false | null $version = false;

    /**
     * The typed UUID, once it is known
     *
     * @var UuidV7 | UuidV4 | UuidV1 | UuidV5 | UuidV6 | UuidV3 | NilUuid | MicrosoftGuid | UuidV8 | MaxUuid
     *     | NonstandardUuid | UuidV2 | null
     */
    private ?Uuid $typedUuid = null;

    /**
     * @param non-empty-string $uuid A representation of the UUID as a string
     *     with dashes, hexadecimal, or byte string
     *
     * @throws InvalidArgument
     */
    public function __construct(private readonly string $uuid)
    {
        if (!$this->hasValidFormat($this->uuid)) {
            throw new InvalidArgument(sprintf('Invalid UUID: "%s"', ReadableValue::ofString($this->uuid)));
        }
    }

    /**
     * @throws NotConvertible
     */
    #[Override]
    public function getDateTime(): DateTimeImmutable
    {
        $uuid = $this->typedUuid ?? $this->toTypedUuid();

        if ($uuid instanceof TimeBasedUuid) {
            return $uuid->getDateTime();
        }

        throw new NotConvertible(sprintf(
            'Cannot call getDateTime() on untyped UUID "%s"; it is not a time-based UUID',
            $this->toString(),
        ));
    }

    /**
     * @throws BadMethodCall
     */
    #[Override]
    public function getNode(): string
    {
        $uuid = $this->typedUuid ?? $this->toTypedUuid();

        if ($uuid instanceof NodeBasedUuid) {
            return $uuid->getNode();
        }

        throw new BadMethodCall(sprintf(
            'Cannot call getNode() on untyped UUID "%s"; it is not a node-based UUID',
            $this->toString(),
        ));
    }

    #[Override]
    public function getVariant(): Variant
    {
        return $this->variant ??= $this->getVariantFromUuid($this->uuid);
    }

    /**
     * @throws CannotDetermineVersion
     */
    #[Override]
    public function getVersion(): Version
    {
        if ($this->version === false) {
            $variant = $this->variant ??= $this->getVariantFromUuid($this->uuid);

            $this->version = $variant === Variant::Rfc || $variant === Variant::Microsoft
                ? Version::tryFrom($this->getVersionFromUuid($this->uuid))
                : null;
        }

        return $this->version
            ?? throw new CannotDetermineVersion(sprintf(
                'Unable to determine version of untyped UUID "%s"',
                $this->toString(),
            ));
    }

    /**
     * Returns a typed version of this UUID
     *
     * The typed UUID has the same string form as this UUID. For a UUID of the
     * Microsoft variant, it is a MicrosoftGuid, whose toBytes() returns the
     * bytes in GUID byte order, so those bytes differ from the bytes this UUID
     * returns.
     *
     * The classes of the return type are listed by how often each kind of UUID
     * is found in existing data, the most common first. PHP checks a returned
     * object against them in that order, so the most common kinds take the
     * fewest checks.
     */
    public function toTypedUuid(): UuidV7 | UuidV4 | UuidV1 | UuidV5 | UuidV6 | UuidV3 | NilUuid | MicrosoftGuid | UuidV8 | MaxUuid | NonstandardUuid | UuidV2 // phpcs:ignore Generic.Files.LineLength
    {
        if ($this->typedUuid !== null) {
            return $this->typedUuid;
        }

        try {
            $version = $this->getVersion();
        } catch (CannotDetermineVersion) {
            $version = null;
        }

        $uuid = $this->uuid;

        if ($version === null) {
            return $this->typedUuid = match (true) {
                $this->isMax($uuid) => new MaxUuid(),
                $this->isNil($uuid) => new NilUuid(),
                default => new NonstandardUuid($uuid),
            };
        }

        if ($this->variant === Variant::Rfc) {
            return $this->typedUuid = match ($version) {
                Version::V1 => new UuidV1($uuid),
                Version::V2 => $this->toVersion2($uuid),
                Version::V3 => new UuidV3($uuid),
                Version::V4 => new UuidV4($uuid),
                Version::V5 => new UuidV5($uuid),
                Version::V6 => new UuidV6($uuid),
                Version::V7 => new UuidV7($uuid),
                Version::V8 => new UuidV8($uuid),
            };
        }

        // A GUID reads a byte string in GUID byte order, so one made from this
        // UUID's bytes would have another value. The hexadecimal form is the
        // same for both.
        return $this->typedUuid = new MicrosoftGuid(
            strlen($uuid) === 16 ? $this->hexadecimal ?? $this->toHexadecimal() : $uuid,
        );
    }

    /**
     * Returns the version 2 UUID, or a nonstandard UUID when the value has no
     * valid local domain
     *
     * @param non-empty-string $uuid
     */
    private function toVersion2(string $uuid): UuidV2 | NonstandardUuid
    {
        try {
            return new UuidV2($uuid);
        } catch (InvalidArgument) {
            return new NonstandardUuid($uuid);
        }
    }
}
