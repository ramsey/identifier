<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use Random\RandomException;

/**
 * Takes the place of FastUuid\Uuid in a test, so that the test can see what
 * this library does when the extension cannot get a random number
 */
final class FastUuidRandomFailureDouble
{
    public static int $calls = 0;

    public static function uuid2(int $domain, int $localIdentifier, ?string $node, ?int $clockSequence): never
    {
        self::$calls++;

        throw new RandomException('The extension cannot get a random number');
    }
}
