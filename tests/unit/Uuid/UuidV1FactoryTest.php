<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Ramsey\Identifier\Uuid\UuidV1;
use Ramsey\Identifier\Uuid\UuidV1Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;

use function sprintf;
use function substr;

class UuidV1FactoryTest extends TestCase
{
    private UuidV1Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new UuidV1Factory();
    }

    public function testCreateWithFactoryDeterministicValues(): void
    {
        ReplacedFunctions::returns('microtime', -12219292800.0);
        ReplacedFunctions::returns('random_int', 0x1234);

        $factory = new UuidV1Factory(new StaticNic(0));

        $uuid = $factory->create();

        $this->assertSame('00000000-0000-1000-9234-010000000000', $uuid->toString());
    }

    public function testCreateReturnsAUuidTheConstructorAccepts(): void
    {
        $uuids = [
            $this->factory->create(),
            $this->factory->create('0102030405ff', 0x1ffff, new DateTimeImmutable('2022-09-25 17:32:12.294208')),
        ];

        foreach ($uuids as $uuid) {
            $copy = new UuidV1($uuid->toString());

            $this->assertTrue($copy->equals($uuid));
            $this->assertSame($uuid->toBytes(), $copy->toBytes());
        }
    }

    public function testCreateWithClockSequence(): void
    {
        $uuid = $this->factory->create(clockSequence: 0x3321);

        $this->assertSame('321', substr($uuid->toString(), 20, 3));
    }

    public function testCreateWithStringNode(): void
    {
        $uuid = $this->factory->create(node: '3c1239b4f540');

        $this->assertSame('3d1239b4f540', substr($uuid->toString(), -12));
    }

    public function testCreateWithIntNode(): void
    {
        $uuid = $this->factory->create(node: 66048975238464);

        $this->assertSame('3d1239b4f540', substr($uuid->toString(), -12));
    }

    public function testCreateWithNicNode(): void
    {
        $uuid = $this->factory->create(node: new StaticNic('3c1239b4f540'));

        $this->assertSame('3d1239b4f540', substr($uuid->toString(), -12));
    }

    public function testCreateWithDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12');
        $uuid = $this->factory->create(dateTime: $dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());
        $this->assertSame('2022-09-25T17:32:12+00:00', $uuid->getDateTime()->format('c'));
        $this->assertSame('fd24f600-3cf7-11ed', substr($uuid->toString(), 0, 18));
    }

    public function testCreateWithMethodDeterministicValues(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12');
        $uuid = $this->factory->create('3c1239b4f540', 0x3321, $dateTime);

        $this->assertSame('fd24f600-3cf7-11ed-b321-3d1239b4f540', $uuid->toString());
    }

    public function testCreateFromBytes(): void
    {
        $uuid = $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x1f\xff\x8f\xff\xff\xff\xff\xff\xff\xff");

        $this->assertSame('ffffffff-ffff-1fff-8fff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromBytesThrowsException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-byte octet string');

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x1f\xff\x8f\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromBytesThrowsExceptionForNonVersion1Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Invalid version 1 UUID: "\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"',
        );

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\xff\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.294208');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());
        $this->assertSame('2022-09-25 17:32:12.294208', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('fd51da80-3cf7-11ed', substr($uuid->toString(), 0, 18));
    }

    public function testCreateFromMaximumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('5236-03-31 21:21:00.684697');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());

        $this->assertSame('5236-03-31 21:21:00.684697', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('fffffffa-ffff-1fff', substr($uuid->toString(), 0, 18));
    }

    public function testCreateFromMinimumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('1582-10-15 00:00:00.000000');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());

        $this->assertSame('1582-10-15 00:00:00.000000', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('00000000-0000-1000', substr($uuid->toString(), 0, 18));
    }

    public function testCreateFromDateTimeThrowsExceptionForTooEarlyDate(): void
    {
        $dateTime = new DateTimeImmutable('1582-10-14 23:59:59.999999');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date is earlier than the minimum value allowed for Gregorian time UUIDs: 1582-10-14 23:59:59.999999',
        );

        $this->factory->createFromDateTime($dateTime);
    }

    public function testCreateFromDateTimeThrowsExceptionForTooLateDate(): void
    {
        $dateTime = new DateTimeImmutable('5236-03-31 21:21:00.684698');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date exceeds the maximum value allowed for Gregorian time UUIDs: 5236-03-31 21:21:00.684698',
        );

        $this->factory->createFromDateTime($dateTime);
    }

    public function testCreateFromIntegerWithMaxInteger(): void
    {
        $uuid = $this->factory->createFromInteger('340282366920937405648670758612812955647');

        $this->assertSame('ffffffff-ffff-1fff-bfff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromIntegerWithMinInteger(): void
    {
        $uuid = $this->factory->createFromInteger('75567087097951178194944');

        $this->assertSame('00000000-0000-1000-8000-000000000000', $uuid->toString());
    }

    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid integer: "foobar"');

        /** @phpstan-ignore-next-line */
        $this->factory->createFromInteger('foobar');
    }

    public function testCreateFromIntegerThrowsExceptionForNonVersion1Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid version 1 UUID: 0');

        $this->factory->createFromInteger(0);
    }

    public function testCreateFromString(): void
    {
        $uuid = $this->factory->createFromString('ffffffff-ffff-1fff-8fff-ffffffffffff');

        $this->assertSame('ffffffff-ffff-1fff-8fff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromStringThrowsExceptionForWrongLength(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffffffff-ffff-1fff-8fff-fffffffffffff');
    }

    public function testCreateFromStringThrowsExceptionForWrongFormat(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffff-ffffffff-1fff-8fff-ffffffffffff');
    }

    public function testCreateFromHexadecimal(): void
    {
        $uuid = $this->factory->createFromHexadecimal('27433d43011d1a6a91611550863792c9');

        $this->assertSame('27433d43-011d-1a6a-9161-1550863792c9', $uuid->toString());
    }

    #[DataProvider('createFromHexadecimalThrowsExceptionProvider')]
    public function testCreateFromHexadecimalThrowsExceptionForInvalidHexadecimal(string $hexadecimal): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 32-character hexadecimal string');

        $this->factory->createFromHexadecimal($hexadecimal);
    }

    /**
     * @return array<string, array{hexadecimal: string}>
     */
    public static function createFromHexadecimalThrowsExceptionProvider(): array
    {
        return [
            'too short' => ['hexadecimal' => '27433d43011d1a6a91611550863792c'],
            'too long' => ['hexadecimal' => '27433d43011d1a6a91611550863792c9a'],
            'not hexadecimal' => ['hexadecimal' => '27433d43011d1a6a91611550863792cg'],
        ];
    }

    #[TestWith(['1582-10-15 00:00:00.000001'])]
    #[TestWith(['1960-06-01 12:00:00.250000'])]
    #[TestWith(['1969-12-31 23:59:58.000001'])]
    #[TestWith(['1969-12-31 23:59:59.000000'])]
    #[TestWith(['1969-12-31 23:59:59.500000'])]
    #[TestWith(['1969-12-31 23:59:59.999999'])]
    public function testCreateFromDateTimeBeforeUnixEpoch(string $dateTime): void
    {
        $uuid = $this->factory->createFromDateTime(new DateTimeImmutable($dateTime));

        $this->assertSame($dateTime, $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
    }

    public function testCreateRollsOverClockSequenceAtFourteenBits(): void
    {
        $uuid = $this->factory->create(clockSequence: 0x4001);

        $this->assertSame('8001', substr($uuid->toString(), 19, 4));
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[TestWith(['1582-10-15 00:00:00.000000'])]
    #[TestWith(['2026-12-13 12:00:00.123456'])]
    #[TestWith(['5236-03-31 21:21:00.684697'])]
    public function testCreateForADateTime(string $dateTime): void
    {
        $dateTime = new DateTimeImmutable($dateTime . ' UTC');

        $expected = $this->factory->create(1, 5, $dateTime)->toString();
        $expectedWithNic = $this->factory->create(new StaticNic('0242ac130003'), 0x1ffff, $dateTime)->toString();

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $this->assertSame($expected, $this->factory->create(1, 5, $dateTime)->toString());
        $this->assertSame(
            $expectedWithNic,
            $this->factory->create(new StaticNic('0242ac130003'), 0x1ffff, $dateTime)->toString(),
        );
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[TestWith(['1582-10-15 00:00:00.000000'])]
    #[TestWith(['2026-12-13 12:00:00.123456'])]
    #[TestWith(['5236-03-31 21:21:00.684697'])]
    public function testCreateForADateTimeWithANodeAndNoClockSequence(string $dateTime): void
    {
        $dateTime = new DateTimeImmutable($dateTime . ' UTC');

        $expected = $this->factory->create('0242ac130003', null, $dateTime);

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $uuid = $this->factory->create('0242ac130003', null, $dateTime);

        $this->assertSame(substr($expected->toString(), 0, 18), substr($uuid->toString(), 0, 18));
        $this->assertSame('0342ac130003', $uuid->getNode());
        $this->assertSame($expected->getNode(), $uuid->getNode());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateForADateTimeOutOfRange(): void
    {
        $this->useFastUuid();

        try {
            $this->factory->create(1, 5, new DateTimeImmutable('1582-10-14 23:59:59.999999'));
            $this->fail('A UUID was created for a date-time before the first one allowed');
        } catch (InvalidArgument $exception) {
            $this->assertSame(
                'The date is earlier than the minimum value allowed for Gregorian time UUIDs: '
                . '1582-10-14 23:59:59.999999 +00:00',
                $exception->getMessage(),
            );
        }

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date exceeds the maximum value allowed for Gregorian time UUIDs: 5236-03-31 21:21:00.684698',
        );

        $this->factory->create(1, 5, new DateTimeImmutable('5236-03-31 21:21:00.684698'));
    }

    public function testCreateFromIntegerThrowsWithCodeZeroForWrongVersion(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionCode(0);

        $this->factory->createFromInteger(1);
    }

    #[TestWith(['0123456789abc'])]
    #[TestWith(['0123456789abcd'])]
    #[TestWith(['0123456789ag'])]
    #[TestWith(['zz'])]
    #[TestWith([''])]
    public function testCreateRefusesANodeAddressThatIsNotOneToTwelveHexadecimalCharacters(string $address): void
    {
        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->twice()->andReturn($address);

        $factory = new UuidV1Factory(nic: $nic);
        $message = sprintf(
            'The node address must be 1 to 12 hexadecimal characters; received "%s"',
            ReadableValue::ofString($address),
        );

        try {
            $this->callWithoutPhpErrors(static fn (): UuidV1 => $factory->create());
            $this->fail('Expected the address from the factory\'s NIC to be refused');
        } catch (InvalidArgument $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage($message);

        $this->callWithoutPhpErrors(static fn (): UuidV1 => $factory->create(node: $nic));
    }

    #[TestWith(['abc', '000000000abc'])]
    #[TestWith(['1', '000000000001'])]
    #[TestWith(['0123456789AB', '0123456789ab'])]
    public function testCreatePadsAShortNodeAddressWithZeros(string $address, string $expected): void
    {
        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->andReturn($address);

        $this->assertSame($expected, (new UuidV1Factory(nic: $nic))->create()->getNode());
    }

    /**
     * @param non-empty-string | null $node
     */
    #[RequiresPhpExtension('fast_uuid')]
    #[TestWith(['0242ac130003', null])]
    #[TestWith([null, 5])]
    #[TestWith([null, null])]
    #[TestWith(['0242ac130003', 5])]
    public function testCreateWithTheLoadedExtensionHasVersion1(?string $node, ?int $clockSequence): void
    {
        $factory = new UuidV1Factory();

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $string = $factory->create($node, $clockSequence)->toString();

        $this->assertSame('1', $string[14]);
    }
}
