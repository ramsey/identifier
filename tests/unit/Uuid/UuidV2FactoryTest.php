<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use DateTimeImmutable;
use FastUuid\Uuid as FastUuid;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Service\Dce\Dce;
use Ramsey\Identifier\Service\Dce\DceIdentifierNotFound;
use Ramsey\Identifier\Service\Dce\StaticDce;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Ramsey\Identifier\Uuid\DceDomain;
use Ramsey\Identifier\Uuid\Internal\Binary;
use Ramsey\Identifier\Uuid\UuidV2;
use Ramsey\Identifier\Uuid\UuidV2Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function array_shift;
use function bin2hex;
use function class_alias;
use function extension_loaded;
use function hexdec;
use function sprintf;
use function substr;
use function time;

use const NAN;

class UuidV2FactoryTest extends TestCase
{
    private UuidV2Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new UuidV2Factory();
    }

    public function testCreateWithFactoryDeterministicValues(): void
    {
        ReplacedFunctions::returns('microtime', -12219292800.0);
        ReplacedFunctions::returns('random_int', 0);

        $factory = new UuidV2Factory(new StaticDce(501), new StaticNic(0));

        $uuid = $factory->create();

        $this->assertSame('000001f5-0000-2000-8000-010000000000', $uuid->toString());
    }

    public function testCreateForTheSystemTimeDrawsAClockSequenceForEachUuid(): void
    {
        $calls = [];
        $clockSequences = [0x2a, 0x15];

        ReplacedFunctions::returns('microtime', 1700000000.123456);
        ReplacedFunctions::replace(
            'random_int',
            static function (int $min, int $max) use (&$calls, &$clockSequences): int {
                $calls[] = [$min, $max];

                return (int) array_shift($clockSequences);
            },
        );

        $factory = new UuidV2Factory(new StaticDce(501, 20, 7), new StaticNic('3c1239b4f540'));

        // The factory keeps no timestamp, so the same time gives the same
        // time fields.
        $this->assertSame('000001f5-833b-21ee-aa00-3d1239b4f540', $factory->create()->toString());
        $this->assertSame('00000014-833b-21ee-9501-3d1239b4f540', $factory->create(DceDomain::Group)->toString());
        $this->assertSame([[0, 0x3f], [0, 0x3f]], $calls);
    }

    public function testCreateWithAClockSequenceDrawsNoNumber(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.0);
        ReplacedFunctions::replace('random_int', static fn (): never => throw new LogicException('Unexpected call'));

        $factory = new UuidV2Factory(new StaticDce(501), new StaticNic('3c1239b4f540'));

        $this->assertSame('000001f5-833b-21ee-bf00-3d1239b4f540', $factory->create(clockSequence: 0x3f)->toString());
    }

    #[TestWith([0, '80'])]
    #[TestWith([0x3f, 'bf'])]
    #[TestWith([0x40, '80'])]
    #[TestWith([0x41, '81'])]
    #[TestWith([0xff, 'bf'])]
    #[TestWith([0x101, '81'])]
    #[TestWith([-1, 'bf'])]
    #[TestWith([-65, 'bf'])]
    public function testCreateUsesTheLastSixBitsOfAClockSequence(int $clockSequence, string $expected): void
    {
        $uuid = $this->factory->create(localIdentifier: 1, clockSequence: $clockSequence);

        $this->assertSame($expected, substr($uuid->toString(), 19, 2));
    }

    public function testCreateRoundsTheSystemTimeToTheNearestMicrosecond(): void
    {
        // The time is half a microsecond before the microsecond at which
        // the middle bits of the timestamp change.
        ReplacedFunctions::returns('microtime', 396.7729665);

        $uuid = $this->factory->create(localIdentifier: 1);

        $this->assertSame('00000001-1dd3-21b2', substr($uuid->toString(), 0, 18));
    }

    public function testCreateWithoutMicrotime(): void
    {
        ReplacedFunctions::remove('microtime');

        $factory = new UuidV2Factory(new StaticDce(501));

        $before = new DateTimeImmutable();
        $uuid = $factory->create();
        $after = new DateTimeImmutable();

        // A version 2 UUID has the first 28 bits of the timestamp, which
        // change every 7 minutes and 9.4967296 seconds.
        $this->assertGreaterThanOrEqual((int) $before->format('U') - 430, $uuid->getDateTime()->getTimestamp());
        $this->assertLessThanOrEqual((int) $after->format('U'), $uuid->getDateTime()->getTimestamp());
    }

    public function testFactoryAsksOnceWhetherMicrotimeExists(): void
    {
        ReplacedFunctions::remove('microtime');

        $factory = new UuidV2Factory(new StaticDce(501));

        // The factory was made when the function did not exist, so it does
        // not call it.
        ReplacedFunctions::replace('microtime', static fn (): never => throw new LogicException('Unexpected call'));

        $this->assertSame('000001f5', substr($factory->create()->toString(), 0, 8));
    }

    #[TestWith([-12219292800.000001, '-12219292800.000002'])]
    #[TestWith([103072857660.0, '103072857660.0'])]
    #[TestWith([NAN, 'NAN'])]
    public function testCreateThrowsWhenTheSystemTimeIsOutsideTheRange(float $microtime, string $received): void
    {
        ReplacedFunctions::returns('microtime', $microtime);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The system must return the current time as a count of seconds from 1582-10-15 00:00:00 UTC '
            . 'to 5236-03-31 21:21:00 UTC; received ' . $received,
        );

        $this->factory->create(localIdentifier: 1);
    }

    public function testCreateForTheFirstSecondOfTheRange(): void
    {
        ReplacedFunctions::returns('microtime', -12219292800.0);

        $uuid = $this->factory->create(localIdentifier: 1);

        $this->assertSame('00000001-0000-2000', substr($uuid->toString(), 0, 18));
    }

    public function testCreateForTheLastSecondOfTheRange(): void
    {
        ReplacedFunctions::returns('microtime', 103072857659.0);

        $uuid = $this->factory->create(localIdentifier: 1);

        $this->assertSame('00000001-ffff-2fff', substr($uuid->toString(), 0, 18));
    }

    public function testCreateThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('No random number');
        ReplacedFunctions::throws('random_int', $failure);

        try {
            $this->factory->create(localIdentifier: 1, node: 1);
            $this->fail('The factory created a UUID without a random number');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get a random number from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testCreateWithLocalDomain(): void
    {
        $uuid = $this->factory->create(localDomain: DceDomain::Group);

        $this->assertSame(1, hexdec(substr($uuid->toString(), 21, 2)));
        $this->assertSame(DceDomain::Group, $uuid->getLocalDomain());
    }

    public function testCreateWithLocalIdentifier(): void
    {
        $uuid = $this->factory->create(localIdentifier: 1001);

        $this->assertSame('000003e9', substr($uuid->toString(), 0, 8));
        $this->assertSame(1001, $uuid->getLocalIdentifier());
    }

    public function testCreateWithNegativeLocalIdentifier(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The local identifier must be a positive 32-bit integer');

        /** @phpstan-ignore argument.type */
        $this->factory->create(localIdentifier: -1);
    }

    public function testCreateWithOutOfBoundsLocalIdentifier(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The local identifier must be a positive 32-bit integer');

        /** @phpstan-ignore argument.type */
        $this->factory->create(localIdentifier: 0x100000000);
    }

    public function testCreateWithClockSequence(): void
    {
        $uuid = $this->factory->create(clockSequence: 42);

        $this->assertSame(42, hexdec(substr($uuid->toString(), 19, 2)) & 0x3f);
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

        // We lose up to 7+ minutes of time with UUID version 2.
        $this->assertSame('2022-09-25T17:25:07+00:00', $uuid->getDateTime()->format('c'));
        $this->assertSame('3cf7-21ed', substr($uuid->toString(), 9, 9));
    }

    public function testCreateWithMethodDeterministicValues(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12');
        $uuid = $this->factory->create(
            DceDomain::Org,
            2147483647,
            '3c1239b4f540',
            0x3f,
            $dateTime,
        );

        $this->assertSame('7fffffff-3cf7-21ed-bf02-3d1239b4f540', $uuid->toString());
    }

    /**
     * @return array<string, array{DceDomain, int<0, 4294967295>}>
     */
    public static function domainAndIdentifierProvider(): array
    {
        $cases = [];

        foreach (DceDomain::cases() as $domain) {
            foreach ([0, 1000, 4294967295] as $identifier) {
                $cases["{$domain->name}, $identifier"] = [$domain, $identifier];
            }
        }

        return $cases;
    }

    /**
     * @param int<0, 4294967295> $localIdentifier
     */
    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('domainAndIdentifierProvider')]
    public function testCreateWithTheLoadedExtension(DceDomain $domain, int $localIdentifier): void
    {
        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $before = time();
        $uuid = $this->factory->create($domain, $localIdentifier);
        $after = time();

        $this->assertSame($domain, $uuid->getLocalDomain());
        $this->assertSame($localIdentifier, $uuid->getLocalIdentifier());
        $this->assertSame(1, hexdec($uuid->getNode()[1]) & 1);

        // A version 2 UUID has the first 28 bits of the timestamp, which
        // change every 7 minutes and 9.4967296 seconds.
        $this->assertGreaterThanOrEqual($before - 430, $uuid->getDateTime()->getTimestamp());
        $this->assertLessThanOrEqual($after, $uuid->getDateTime()->getTimestamp());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateFindsTheLocalIdentifierItself(): void
    {
        $dce = $this->mockery(Dce::class);
        $dce->expects('userId')->andReturn(501);
        $dce->expects('groupId')->andReturn(20);
        $dce->expects('orgId')->andReturn(7);

        $factory = new UuidV2Factory($dce);

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $this->assertSame(501, $factory->create()->getLocalIdentifier());
        $this->assertSame(20, $factory->create(DceDomain::Group)->getLocalIdentifier());
        $this->assertSame(7, $factory->create(DceDomain::Org)->getLocalIdentifier());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateThrowsWhenTheLocalIdentifierIsNotFound(): void
    {
        $failure = new DceIdentifierNotFound('No identifier');

        $dce = $this->mockery(Dce::class);
        $dce->expects('userId')->andThrow($failure);

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        try {
            (new UuidV2Factory($dce))->create();
            $this->fail('The factory created a UUID without a local identifier');
        } catch (DceIdentifierNotFound $exception) {
            $this->assertSame($failure, $exception);
        }
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreatePassesTheLastSixBitsOfTheClockSequence(): void
    {
        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $factory = new UuidV2Factory(new StaticDce(501), new StaticNic(1));
        $node = new RandomNic();

        $this->assertSame('92', substr($factory->create(clockSequence: 0x12, node: $node)->toString(), 19, 2));
        $this->assertSame('bf', substr($factory->create(clockSequence: 0x7f, node: $node)->toString(), 19, 2));
        $this->assertSame('bf', substr($factory->create(clockSequence: -1, node: $node)->toString(), 19, 2));
    }

    /**
     * @return array<string, array{Nic | int<0, 281474976710655> | non-empty-string | null, Nic | null, string}>
     */
    public static function nodeProvider(): array
    {
        return [
            'integer 1' => [1, null, '010000000001'],
            "string '1'" => ['1', null, '010000000001'],
            'string of 12 characters' => ['0242ac130003', null, '0342ac130003'],
            'StaticNic' => [new StaticNic(1), null, '010000000001'],
            'NIC of the factory' => [null, new StaticNic(1), '010000000001'],
        ];
    }

    /**
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node
     */
    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('nodeProvider')]
    public function testCreatePassesTheCallersNode(Nic | int | string | null $node, ?Nic $nic, string $expected): void
    {
        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $factory = $nic === null ? $this->factory : new UuidV2Factory(new StaticDce(501), $nic);

        $this->assertSame($expected, $factory->create(localIdentifier: 1, node: $node)->getNode());

        // Without a clock sequence, the extension keeps the timestamp at the
        // current time instead of moving it ahead for each UUID.
        for ($i = 0; $i < 5; $i++) {
            $uuid = $factory->create(localIdentifier: 1, node: $node);
        }

        $this->assertLessThanOrEqual(time(), $uuid->getDateTime()->getTimestamp());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreatePassesTheNodeOfACallersOwnNic(): void
    {
        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->andReturn('0242ac130003');

        $shortNic = $this->mockery(Nic::class);
        $shortNic->expects('address')->andReturn('abc');

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $this->assertSame('0242ac130003', $this->factory->create(localIdentifier: 1, node: $nic)->getNode());
        $this->assertSame('000000000abc', $this->factory->create(localIdentifier: 1, node: $shortNic)->getNode());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateLeavesARandomNodeToTheExtension(): void
    {
        $address = (new RandomNic())->address();

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $uuid = $this->factory->create(localIdentifier: 1, node: new RandomNic(), clockSequence: 5);

        $this->assertSame('85', substr($uuid->toString(), 19, 2));
        $this->assertSame(1, hexdec($uuid->getNode()[1]) & 1);
        $this->assertNotSame($address, $uuid->getNode());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateWithANodeAndAClockSequenceIsMadeByThisLibrary(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.0);

        $this->useFastUuid();

        $factory = new UuidV2Factory(new StaticDce(501));

        $first = $factory->create(DceDomain::Group, 1000, 1, 5);
        $second = $factory->create(DceDomain::Group, 1000, 1, 5);

        $this->assertSame('000003e8-833b-21ee-8501-010000000001', $first->toString());
        $this->assertSame($first->toString(), $second->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateWithACallersOwnNicAndAClockSequenceIsMadeByThisLibrary(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.0);

        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->twice()->andReturn('0242ac130003');

        $this->useFastUuid();

        $factory = new UuidV2Factory(new StaticDce(501));

        $first = $factory->create(DceDomain::Org, 1000, $nic, 5);
        $second = $factory->create(DceDomain::Org, 1000, $nic, 5);

        $this->assertSame('000003e8-833b-21ee-8502-0242ac130003', $first->toString());
        $this->assertSame($first->toString(), $second->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateWithTheNicOfTheFactoryAndAClockSequenceIsMadeByThisLibrary(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.0);

        $this->useFastUuid();

        $factory = new UuidV2Factory(new StaticDce(501), new StaticNic(1));

        $first = $factory->create(DceDomain::Group, 1000, clockSequence: 5);
        $second = $factory->create(DceDomain::Group, 1000, clockSequence: 5);

        $this->assertSame('000003e8-833b-21ee-8501-010000000001', $first->toString());
        $this->assertSame($first->toString(), $second->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateForADateTimeKeepsTheNodeOfTheProcess(): void
    {
        $dateTime = new DateTimeImmutable('2026-12-13 12:00:00.123456 UTC');
        $node = bin2hex(Binary::getNodeBytes((new RandomNic())->address()));

        $this->useFastUuid();

        $factory = new UuidV2Factory(new StaticDce(501));

        $first = $factory->create(DceDomain::Person, 1000, dateTime: $dateTime);
        $second = $factory->create(DceDomain::Person, 1000, dateTime: $dateTime);

        $this->assertSame($node, $first->getNode());
        $this->assertSame($node, $second->getNode());
        $this->assertSame('2026-12-13 11:54:49.791078', $first->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame(substr($first->toString(), 0, 18), substr($second->toString(), 0, 18));
    }

    /**
     * @param int<0, 4294967295> $localIdentifier
     */
    #[RequiresPhpExtension('fast_uuid')]
    #[TestWith([-1])]
    #[TestWith([4294967296])]
    public function testCreateRefusesALocalIdentifierOutOfRange(int $localIdentifier): void
    {
        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The local identifier must be a positive 32-bit integer');

        $this->factory->create(localIdentifier: $localIdentifier);
    }

    #[RunInSeparateProcess]
    public function testCreateMakesTheUuidWhenTheExtensionCannotGetARandomNumber(): void
    {
        if (extension_loaded('fast_uuid')) {
            $this->markTestSkipped('FastUuid\Uuid cannot be replaced where the extension is loaded');
        }

        class_alias(FastUuidRandomFailureDouble::class, FastUuid::class);

        $this->pretendFastUuid();

        ReplacedFunctions::returns('microtime', 1700000000.0);
        ReplacedFunctions::returns('random_int', 5);

        $uuid = $this->factory->create(DceDomain::Group, 1000, 1);

        $this->assertSame('000003e8833b21ee8501010000000001', bin2hex($uuid->toBytes()));
        $this->assertSame(1, FastUuidRandomFailureDouble::$calls);
    }

    public function testCreateFromBytes(): void
    {
        $uuid = $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\x00\xff\xff\xff\xff\xff\xff");

        $this->assertSame('ffffffff-ffff-2fff-8f00-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromBytesThrowsException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-byte octet string');

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\x00\xff\xff\xff\xff\xff");
    }

    public function testCreateFromBytesThrowsExceptionForNonVersion2Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Invalid version 2 UUID: "\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"',
        );

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\xff\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.294208');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());

        // We lose up to 7+ minutes of time with UUID version 2.
        $this->assertSame('2022-09-25 17:25:07.294208', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('3cf7-21ed', substr($uuid->toString(), 9, 9));
    }

    #[TestWith(['1969-12-31 23:59:59.500000', '1969-12-31 23:59:27.276237'])]
    #[TestWith(['1960-06-01 12:00:00.000000', '1960-06-01 11:55:30.729779'])]
    public function testCreateFromDateTimeBeforeUnixEpoch(string $dateTime, string $expected): void
    {
        $uuid = $this->factory->createFromDateTime(new DateTimeImmutable($dateTime));

        // A version 2 UUID keeps the upper bits of the timestamp only, so its
        // date-time is the start of the block of about 7 minutes that holds
        // the date-time it was created from.
        $this->assertSame($expected, $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
    }

    public function testCreateFromMaximumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('5236-03-31 21:21:00.684697');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());

        // We lose up to 7+ minutes of time with UUID version 2.
        $this->assertSame('5236-03-31 21:13:51.187968', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('ffff-2fff', substr($uuid->toString(), 9, 9));
    }

    public function testCreateFromMinimumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('1582-10-15 00:00:00.000000');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());

        // We lose up to 7+ minutes of time with UUID version 2.
        $this->assertSame('1582-10-15 00:00:00.000000', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('0000-2000', substr($uuid->toString(), 9, 9));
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
        $uuid = $this->factory->createFromInteger('340282366920937481206463271358028578815');

        $this->assertSame('ffffffff-ffff-2fff-bf02-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromIntegerWithMinInteger(): void
    {
        $uuid = $this->factory->createFromInteger('151124950823865501614080');

        $this->assertSame('00000000-0000-2000-8000-000000000000', $uuid->toString());
    }

    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid integer: "foobar"');

        /** @phpstan-ignore-next-line */
        $this->factory->createFromInteger('foobar');
    }

    public function testCreateFromIntegerThrowsExceptionForNonVersion2Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid version 2 UUID: 0');

        $this->factory->createFromInteger(0);
    }

    public function testCreateFromString(): void
    {
        $uuid = $this->factory->createFromString('ffffffff-ffff-2fff-8f00-ffffffffffff');

        $this->assertSame('ffffffff-ffff-2fff-8f00-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromStringThrowsExceptionForWrongLength(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffffffff-ffff-2fff-8f00-fffffffffffff');
    }

    public function testCreateFromStringThrowsExceptionForWrongFormat(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffff-ffffffff-2fff-8f00-ffffffffffff');
    }

    public function testCreateFromHexadecimal(): void
    {
        $uuid = $this->factory->createFromHexadecimal('27433d43011d2a6a91001550863792c9');

        $this->assertSame('27433d43-011d-2a6a-9100-1550863792c9', $uuid->toString());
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
            'too short' => ['hexadecimal' => '27433d43011d2a6a91001550863792c'],
            'too long' => ['hexadecimal' => '27433d43011d2a6a91001550863792c9a'],
            'not hexadecimal' => ['hexadecimal' => '27433d43011d2a6a91001550863792cg'],
        ];
    }

    public function testCreateRollsOverClockSequenceAtSixBits(): void
    {
        $uuid = $this->factory->create(localIdentifier: 1, clockSequence: 0x41);

        $this->assertSame('81', substr($uuid->toString(), 19, 2));
    }

    /**
     * @param int<0, 4294967295> $localIdentifier
     */
    #[TestWith([0])]
    #[TestWith([0xffffffff])]
    public function testCreateAcceptsLocalIdentifierAtTheLimits(int $localIdentifier): void
    {
        $uuid = $this->factory->create(localIdentifier: $localIdentifier);

        $this->assertSame($localIdentifier, $uuid->getLocalIdentifier());
    }

    public function testCreateUsesOrgIdForTheOrgDomain(): void
    {
        $factory = new UuidV2Factory(dce: new StaticDce(orgId: 4001));

        $this->assertSame(4001, $factory->create(DceDomain::Org)->getLocalIdentifier());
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

        $factory = new UuidV2Factory(nic: $nic);
        $message = sprintf(
            'The node address must be 1 to 12 hexadecimal characters; received "%s"',
            ReadableValue::ofString($address),
        );

        try {
            $this->callWithoutPhpErrors(static fn (): UuidV2 => $factory->create());
            $this->fail('Expected the address from the factory\'s NIC to be refused');
        } catch (InvalidArgument $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage($message);

        $this->callWithoutPhpErrors(static fn (): UuidV2 => $factory->create(node: $nic));
    }

    #[TestWith(['abc', '000000000abc'])]
    #[TestWith(['1', '000000000001'])]
    #[TestWith(['0123456789AB', '0123456789ab'])]
    public function testCreatePadsAShortNodeAddressWithZeros(string $address, string $expected): void
    {
        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->andReturn($address);

        $this->assertSame($expected, (new UuidV2Factory(nic: $nic))->create()->getNode());
    }
}
