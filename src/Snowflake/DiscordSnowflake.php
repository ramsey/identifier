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

namespace Ramsey\Identifier\Snowflake;

use DateTimeImmutable;
use Override;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Snowflake;
use Ramsey\Identifier\Snowflake\Internal\Standard;
use Ramsey\Identifier\Snowflake\Internal\Time;

/**
 * A Snowflake identifier for use with the Discord voice, text, and streaming
 * video platform
 *
 * @link https://discord.com Discord
 * @link https://web.archive.org/web/20261116214819/https://docs.discord.com/developers/reference#snowflakes Discord Snowflakes
 */
final readonly class DiscordSnowflake implements Snowflake
{
    use Standard;

    private const int TIMESTAMP_BIT_SHIFTS = 22;

    /**
     * @param int<0, max> | numeric-string $snowflake A representation of the
     *     Snowflake in integer or numeric string form
     *
     * @throws InvalidArgument
     */
    public function __construct(int | string $snowflake)
    {
        $this->bits = self::readBits($snowflake);
        $this->snowflake = $snowflake;
    }

    #[Override]
    public function getDateTime(): DateTimeImmutable
    {
        return Time::getDateTimeForBits($this->bits, Epoch::Discord->value, self::TIMESTAMP_BIT_SHIFTS);
    }
}
