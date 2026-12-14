<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid\Internal;

use DateTimeImmutable;

/**
 * Takes the place of FastUuid\Uuid in a test, so that the test can see which
 * bytes this library gives it and can tell its date-time from the one that
 * this library reads
 */
final class FastUuidDouble
{
    public const string DATE_TIME = '2001-02-03 04:05:06.789012 +00:00';

    /**
     * @var list<string>
     */
    public static array $received = [];

    public static function fromBytes(string $bytes): self
    {
        self::$received[] = $bytes;

        return new self();
    }

    public function getDateTime(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::DATE_TIME);
    }
}
