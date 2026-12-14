<?php

/**
 * Declares the functions, the class, and the exceptions of the fast_uuid
 * extension that this library calls
 *
 * Static analysis reads this file so that it knows their names, parameters,
 * and types. The tests load it on a PHP without the extension, where every
 * function and method here throws, to show what this library does when a call
 * to the extension fails.
 */

declare(strict_types=1);

namespace FastUuid\Exception {
    use LogicException;
    use Throwable;

    interface UuidExceptionInterface extends Throwable
    {
    }

    class UnsupportedOperationException extends LogicException implements UuidExceptionInterface
    {
    }
}

namespace FastUuid {
    use DateTimeImmutable;
    use DateTimeInterface;
    use FastUuid\Exception\UnsupportedOperationException;

    final class Uuid
    {
        public static function uuid1(int | string | null $node = null, ?int $clockSeq = null): self
        {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        public static function uuid2(
            int $localDomain,
            int | string | null $localIdentifier = null,
            int | string | null $node = null,
            ?int $clockSeq = null,
        ): self {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        public static function uuid6(int | string | null $node = null, ?int $clockSeq = null): self
        {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        public static function fromBytes(string $bytes): self
        {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        public static function fromInteger(string $integer): self
        {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        public static function fromDateTime(
            DateTimeInterface $dateTime,
            int | string | null $node = null,
            ?int $clockSeq = null,
        ): self {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        public function getDateTime(): DateTimeImmutable
        {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        /**
         * @return non-empty-string
         */
        public function toBytes(): string
        {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }

        /**
         * @return non-empty-string
         */
        public function toString(): string
        {
            throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
        }
    }
}

namespace {
    use FastUuid\Exception\UnsupportedOperationException;

    /**
     * @return non-empty-string
     */
    function fast_uuid_random_bytes(int $length): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_from_bin(string $bytes): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_to_bin(string $uuid): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_v1(): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_v3(string $ns, string $name): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_v4(): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_v5(string $ns, string $name): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_v6(): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_v7(): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }

    /**
     * @return non-empty-string
     */
    function uuid_v8(string $bytes): string
    {
        throw new UnsupportedOperationException(__FUNCTION__ . '() is a stand-in that always fails');
    }
}
