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
use Ramsey\Identifier\Internal\IntegerString;
use Ramsey\Identifier\Snowflake;
use Ramsey\Identifier\Snowflake\Internal\Integer64;
use Ramsey\Identifier\Snowflake\Internal\Standard;
use Ramsey\Identifier\Snowflake\Internal\Time;

use function is_string;
use function sprintf;

/**
 * A Snowflake identifier for use with the X (formerly Twitter) social media
 * platform
 *
 * @link https://x.com X/Twitter
 * @link https://web.archive.org/web/20231210065147/https://blog.twitter.com/engineering/en_us/a/2010/announcing-snowflake Announcing Snowflake
 * @link https://github.com/twitter-archive/snowflake/tree/snowflake-2010 Snowflake
 */
final readonly class TwitterSnowflake implements Snowflake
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
        if (is_string($snowflake)) {
            $bits = Integer64::fromDecimal($snowflake);

            // An integer string that is not 64 bits is greater than every
            // Snowflake, and 64 bits that are a negative integer are greater
            // than PHP_INT_MAX.
            if ($bits === null ? IntegerString::isValid($snowflake) : $bits < 0) {
                throw new InvalidArgument(sprintf(
                    'Twitter Snowflakes are limited to a 41-bit timestamp; '
                    . 'the timestamp in "%s" is greater than 41-bits',
                    $snowflake,
                ));
            }
        }

        $this->bits = self::readBits($snowflake);
        $this->snowflake = $snowflake;
    }

    #[Override]
    public function getDateTime(): DateTimeImmutable
    {
        return Time::getDateTimeForBits($this->bits, Epoch::Twitter->value, self::TIMESTAMP_BIT_SHIFTS);
    }
}
