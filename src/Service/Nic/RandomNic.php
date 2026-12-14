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
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Random\RandomException;

use function sprintf;

/**
 * A NIC that generates a random MAC address and sets the multicast bit,
 * according to RFC 9562, section 6.10
 *
 * The address is stored and reused for each call to address() within the same
 * process.
 *
 * A child process created by a fork keeps the address of its parent, so the
 * parent and the child get the same address from address().
 *
 * When the fast_uuid extension is loaded, the version 1, 2, and 6 UUID
 * factories do not ask a RandomNic for its address when the extension creates
 * the UUID. The extension draws a random node for each UUID instead.
 *
 * @link https://www.rfc-editor.org/rfc/rfc9562#section-6.10 RFC 9562, section 6.10. UUIDs That Do Not Identify the Host
 */
final class RandomNic implements Nic
{
    /**
     * The address, stored statically for better performance
     *
     * @var non-empty-string | null
     */
    private static ?string $address = null;

    /**
     * @throws RandomSourceFailure if PHP cannot get a random number from the
     *     system
     */
    #[Override]
    public function address(): string
    {
        if (self::$address === null) {
            self::$address = $this->generateAddress();
        }

        return self::$address;
    }

    /**
     * @return non-empty-string
     *
     * @throws RandomSourceFailure
     */
    private function generateAddress(): string
    {
        try {
            $address = random_int(0, 0xffffffffffff);
        } catch (RandomException $exception) {
            throw new RandomSourceFailure('Unable to get a random number from the system', previous: $exception);
        }

        /** @var non-empty-string */
        return sprintf('%012x', $address | 0x010000000000);
    }
}
