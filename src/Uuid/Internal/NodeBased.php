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

use function bin2hex;
use function strlen;
use function strtolower;
use function substr;

/**
 * Provides common methods for node-based UUIDs
 *
 * @internal Not intended for use outside ramsey/identifier; may change without
 *     notice.
 */
trait NodeBased
{
    /**
     * The node as 12 hexadecimal characters in lowercase, once it is known
     *
     * @var non-empty-string | null
     */
    private ?string $node = null;

    /**
     * @return non-empty-string
     */
    public function getNode(): string
    {
        if ($this->node !== null) {
            return $this->node;
        }

        // The node is the last 6 bytes of the UUID, in every form and in both
        // byte orders.
        $kept = $this->string ?? $this->hexadecimal;

        /** @var non-empty-string $node */
        $node = match (true) {
            $kept !== null => substr($kept, -12),
            strlen($this->uuid) === 16 => bin2hex(substr($this->uuid, 10)),
            default => strtolower(substr($this->uuid, -12)),
        };

        return $this->node = $node;
    }
}
