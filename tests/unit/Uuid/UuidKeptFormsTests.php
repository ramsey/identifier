<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use ArrayObject;
use FastUuid\Exception\UnsupportedOperationException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\NotComparable;
use Ramsey\Identifier\Uuid;
use Ramsey\Test\Identifier\ReplacedFunctions;
use ReflectionClass;

use function json_encode;
use function serialize;
use function str_repeat;
use function strtoupper;
use function unserialize;

/**
 * Adds the cases for the forms that every UUID keeps once it has converted
 * them
 *
 * A class that uses this trait also uses {@see UuidComparisonTests}, which
 * requires the comparisonSubjects() method these cases read: the same value
 * made from a string, from a hexadecimal string, and from bytes.
 */
trait UuidKeptFormsTests
{
    #[TestWith(['toBytes'])]
    #[TestWith(['toHexadecimal'])]
    #[TestWith(['toString'])]
    public function testKeepsAFormOnceItIsConverted(string $method): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $other = clone $uuid;

            $this->assertEquals($other, $uuid, $name);

            $converted = $uuid->{$method}();

            // An object that keeps a form is no longer loosely equal to one
            // that has not converted it yet. The two still have the same value.
            $this->assertNotEquals($other, $uuid, $name);
            $this->assertTrue($uuid->equals($other), $name);
            $this->assertSame(0, $uuid->compareTo($other), $name);
            $this->assertSame($converted, $uuid->{$method}(), $name);
            $this->assertSame($converted, $other->{$method}(), $name);
        }
    }

    public function testConvertingToAStringKeepsNoOtherForm(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $other = clone $uuid;

            $string = $uuid->toString();
            $other->toHexadecimal();

            // The second object has kept its hexadecimal form and no string,
            // and the first its string and no hexadecimal form.
            $this->assertNotEquals($other, $uuid, $name);
            $this->assertSame($string, $other->toString(), $name);
            $this->assertNotEquals($other, $uuid, $name);

            $uuid->toHexadecimal();

            $this->assertEquals($other, $uuid, $name);
        }
    }

    public function testEveryFormIsTheSameWhateverFormTheValueWasMadeFrom(): void
    {
        $subjects = static::comparisonSubjects();
        $first = $subjects['from a string'];

        foreach ($subjects as $name => $uuid) {
            // Convert in an order that differs from the order of the first
            // object, so no form depends on which one was converted before it.
            $this->assertSame($first->toInteger(), $uuid->toInteger(), $name);
            $this->assertSame($first->getSortKey(), $uuid->getSortKey(), $name);
            $this->assertSame($first->toBytes(), $uuid->toBytes(), $name);
            $this->assertSame($first->toString(), $uuid->toString(), $name);
            $this->assertSame($first->toHexadecimal(), $uuid->toHexadecimal(), $name);
            $this->assertSame($first->toUrn(), $uuid->toUrn(), $name);
            $this->assertSame((string) $first, (string) $uuid, $name);
            $this->assertSame(json_encode($first), json_encode($uuid), $name);
        }
    }

    public function testSerializeIsTheSameAfterEveryFormIsConverted(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $fresh = clone $uuid;
            $serialized = serialize($uuid);

            $string = $uuid->toString();
            $hexadecimal = $uuid->toHexadecimal();
            $bytes = $uuid->toBytes();
            $uuid->getSortKey();
            $uuid->toInteger();
            $uuid->toUrn();
            json_encode($uuid);

            $this->assertSame($string, (string) $uuid, $name);
            $this->assertSame($serialized, serialize($uuid), $name);

            $unserialized = unserialize($serialized);

            $this->assertInstanceOf(Uuid::class, $unserialized, $name);
            $this->assertEquals($fresh, $unserialized, $name);
            $this->assertSame($string, $unserialized->toString(), $name);
            $this->assertSame($hexadecimal, $unserialized->toHexadecimal(), $name);
            $this->assertSame($bytes, $unserialized->toBytes(), $name);
        }
    }

    public function testClassIsNotReadonly(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $this->assertFalse((new ReflectionClass($uuid))->isReadOnly(), $name);
        }
    }

    public function testToBytesAsksTheExtensionForAString(): void
    {
        $string = static::comparisonSubjects()['from a string']->toString();

        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();

        $this->pretendFastUuid();

        ReplacedFunctions::replace('uuid_to_bin', static function (string $uuid) use ($calls): string {
            $calls[] = $uuid;

            return 'bytes of the extension';
        });

        $subjects = static::comparisonSubjects();

        $subjects['from a hexadecimal string']->toBytes();
        $subjects['from bytes']->toBytes();

        $this->assertSame([], $calls->getArrayCopy());

        if (static::hasOwnConversions()) {
            $this->assertNotSame('bytes of the extension', $subjects['from a string']->toBytes());
            $this->assertSame([], $calls->getArrayCopy());

            return;
        }

        $this->assertSame('bytes of the extension', $subjects['from a string']->toBytes());
        $this->assertSame('bytes of the extension', $subjects['from a string']->toBytes());
        $this->assertSame([$string], $calls->getArrayCopy());
    }

    public function testToStringAsksTheExtensionForBytes(): void
    {
        $bytes = static::comparisonSubjects()['from bytes']->toBytes();

        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();

        $this->pretendFastUuid();

        ReplacedFunctions::replace('uuid_from_bin', static function (string $bytes) use ($calls): string {
            $calls[] = $bytes;

            return 'string of the extension';
        });

        $subjects = static::comparisonSubjects();

        $subjects['from a string']->toString();
        $subjects['from a hexadecimal string']->toString();

        $this->assertSame([], $calls->getArrayCopy());

        if (static::hasOwnConversions()) {
            $this->assertNotSame('string of the extension', $subjects['from bytes']->toString());
            $this->assertSame([], $calls->getArrayCopy());

            return;
        }

        $this->assertSame('string of the extension', $subjects['from bytes']->toString());
        $this->assertSame('string of the extension', $subjects['from bytes']->toString());
        $this->assertSame([$bytes], $calls->getArrayCopy());
    }

    public function testTheSortKeyOfAStringAsksTheExtension(): void
    {
        $string = static::comparisonSubjects()['from a string']->toString();
        $sortKey = static::comparisonSubjects()['from bytes']->getSortKey();
        $bytes = static::comparisonSubjects()['from bytes']->toBytes();

        // A key below the sort key of the UUID, and one above it, where the
        // UUID has room for them.
        $keys = [$sortKey => [true, 0]];

        if ($sortKey !== str_repeat("\x00", 16)) {
            $keys[str_repeat("\x00", 16)] = [false, 1];
        }

        if ($sortKey !== str_repeat("\xff", 16)) {
            $keys[str_repeat("\xff", 16)] = [false, -1];
        }

        foreach ($keys as $key => [$equal, $order]) {
            /** @var ArrayObject<int, string> $calls */
            $calls = new ArrayObject();

            $this->pretendFastUuid();

            ReplacedFunctions::replace('uuid_to_bin', static function (string $uuid) use ($calls, $key): string {
                $calls[] = $uuid;

                return (string) $key;
            });

            $uuid = static::comparisonSubjects()['from bytes'];

            $this->assertSame($equal, $uuid->equals($string));
            $this->assertSame($order, $uuid->compareTo($string));
            $this->assertSame([$string, $string], $calls->getArrayCopy());
            $this->assertSame($bytes, $uuid->toBytes());
            $this->assertSame($sortKey, $uuid->getSortKey());
        }
    }

    #[TestWith(['not a UUID'])]
    #[TestWith([''])]
    #[TestWith(["00000000-0000-0000-0000-000000000000\n"])]
    #[TestWith(['{00000000-0000-0000-0000-000000000000}'])]
    #[TestWith(['00000000000000000000000000000000'])]
    #[TestWith(['00000000-0000-0000-0000-00000000000g'])]
    public function testTheSortKeyOfAStringThatIsNotAUuidDoesNotAskTheExtension(string $value): void
    {
        $uuid = static::comparisonSubjects()['from bytes'];
        $calls = 0;

        $this->pretendFastUuid();

        ReplacedFunctions::replace('uuid_to_bin', static function () use (&$calls): never {
            $calls++;

            throw new UnsupportedOperationException('The extension was reached');
        });

        $this->assertFalse($uuid->equals($value));

        try {
            $uuid->compareTo($value);
            $this->fail('A string that is not a UUID was compared');
        } catch (NotComparable) {
            $this->assertSame(0, $calls);
        }
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testConversionsAreMadeByThisLibraryWhenTheExtensionThrows(): void
    {
        $expected = self::conversionsOfOneUuid();

        $this->pretendFastUuid();

        $calls = 0;
        $failure = static function () use (&$calls): never {
            $calls++;

            throw new UnsupportedOperationException('The extension failed');
        };

        ReplacedFunctions::replace('uuid_to_bin', $failure);
        ReplacedFunctions::replace('uuid_from_bin', $failure);

        $this->assertSame($expected, self::conversionsOfOneUuid());
        $this->assertSame(static::hasOwnConversions() ? 2 : 4, $calls);
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testConversionsWithTheLoadedExtension(): void
    {
        $expected = self::conversionsOfEveryForm();

        $this->useFastUuid();

        $results = self::conversionsOfEveryForm();

        $this->assertSame($expected, $results);

        foreach ($results as $name => $result) {
            $this->assertMatchesRegularExpression(
                '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/',
                $result['string'],
                $name,
            );
        }
    }

    /**
     * Says whether the class has its own toBytes() and toString() methods,
     * which do not use the extension
     */
    protected static function hasOwnConversions(): bool
    {
        return false;
    }

    /**
     * @return array{bytes: string, string: string, equals: bool, compareTo: int}
     */
    private static function conversionsOfOneUuid(): array
    {
        $subjects = static::comparisonSubjects();
        $uuid = $subjects['from bytes'];
        $string = static::comparisonSubjects()['from a string']->toString();

        return [
            'bytes' => $subjects['from a string']->toBytes(),
            'string' => $uuid->toString(),
            'equals' => $uuid->equals($string),
            'compareTo' => $uuid->compareTo($string),
        ];
    }

    /**
     * @return array<string, array{
     *     bytes: string,
     *     string: string,
     *     hexadecimal: string,
     *     integer: int | string,
     *     equalsOther: bool,
     *     compareToOther: int,
     *     equals: bool,
     *     equalsCapitals: bool,
     *     compareTo: int,
     *     compareToCapitals: int,
     * }>
     */
    private static function conversionsOfEveryForm(): array
    {
        $string = static::comparisonSubjects()['from a string']->toString();
        $capitals = strtoupper($string);
        $other = '7a1b6c2d-3e4f-4a5b-8c6d-7e8f9a0b1c2d';
        $capitalsInHexadecimal = strtoupper(static::comparisonSubjects()['from a string']->toHexadecimal());
        $class = static::comparisonSubjects()['from a string']::class;
        $uuids = static::comparisonSubjects()
            + ['capitals in a string' => new $class($capitals)]
            + ['capitals in hexadecimal' => new $class($capitalsInHexadecimal)];
        $results = [];

        foreach ($uuids as $name => $uuid) {
            // Compare with another UUID before any form is read, so that a
            // form kept from the other value shows in the results.
            $results[$name] = [
                'equalsOther' => $uuid->equals($other),
                'compareToOther' => $uuid->compareTo($other),
                'bytes' => $uuid->toBytes(),
                'string' => $uuid->toString(),
                'hexadecimal' => $uuid->toHexadecimal(),
                'integer' => $uuid->toInteger(),
                'equals' => $uuid->equals($string),
                'equalsCapitals' => $uuid->equals($capitals),
                'compareTo' => $uuid->compareTo($string),
                'compareToCapitals' => $uuid->compareTo($capitals),
            ];
        }

        return $results;
    }
}
