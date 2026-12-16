<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid\Internal;

use DateTimeImmutable;
use FastUuid\Exception\UnsupportedOperationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Ramsey\Identifier\Uuid\Internal\GregorianState;
use Ramsey\Identifier\Uuid\UuidV1Factory;
use Ramsey\Identifier\Uuid\UuidV6Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function array_key_exists;
use function array_shift;
use function count;
use function hexdec;
use function ini_get;
use function substr;

use const INF;
use const NAN;

/**
 * Tests the trait through the version 1 and version 6 UUID factories
 */
class GeneratesGregorianStringTest extends TestCase
{
    private const string NODE = '3d1239b4f540';

    private int $getmypidCalls = 0;

    /**
     * The arguments of each call to random_int()
     *
     * @var list<array{int, int}>
     */
    private array $randomIntCalls = [];

    private UuidV1Factory $v1;
    private UuidV6Factory $v6;

    protected function setUp(): void
    {
        $this->getmypidCalls = 0;
        $this->randomIntCalls = [];
        $this->processMayFork();
        $this->processIds(100);
        $this->clockSequences(0x1234);
        $this->v1 = new UuidV1Factory(new StaticNic(self::NODE));
        $this->v6 = new UuidV6Factory(new StaticNic(self::NODE));
    }

    public function testVersion1ForTheSystemTime(): void
    {
        $this->times(1700000000.123456);

        $this->assertSame('04c29680-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
        $this->assertSame([[0, 0x3fff]], $this->randomIntCalls);
    }

    public function testVersion6ForTheSystemTime(): void
    {
        $this->times(1700000000.123456);

        $this->assertSame('1ee833b0-4c29-6680-9234-3d1239b4f540', $this->v6->create()->toString());
        $this->assertSame([[0, 0x3fff]], $this->randomIntCalls);
    }

    public function testSystemTimeRoundsToTheNearestMicrosecond(): void
    {
        $this->times(1700000000.1234567);

        $this->assertSame('04c2968a-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
    }

    public function testSystemTimeWithoutMicrotime(): void
    {
        ReplacedFunctions::remove('microtime');

        $factory = new UuidV1Factory();

        $before = new DateTimeImmutable();
        $uuid = $factory->create();
        $after = new DateTimeImmutable();

        $this->assertGreaterThanOrEqual($before->format('U.u'), $uuid->getDateTime()->format('U.u'));
        $this->assertLessThanOrEqual($after->format('U.u'), $uuid->getDateTime()->format('U.u'));
    }

    public function testFactoryAsksOnceWhetherTheFunctionsExist(): void
    {
        ReplacedFunctions::remove('microtime');
        ReplacedFunctions::remove('getmypid');

        $factory = new UuidV1Factory(new StaticNic(self::NODE));

        // The factory was made when the functions did not exist, so it does
        // not call them.
        ReplacedFunctions::replace('microtime', static fn (): never => throw new LogicException('Unexpected call'));
        ReplacedFunctions::replace('getmypid', static fn (): never => throw new LogicException('Unexpected call'));

        $this->assertSame('9234-3d1239b4f540', substr($factory->create()->toString(), 19));
    }

    public function testTimestampsIncreaseWhenTheSystemTimeStandsStill(): void
    {
        $this->times(1700000000.0);

        $this->assertSame('04afc000-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
        $this->assertSame('04afc001-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
        $this->assertSame('04afc002-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
    }

    public function testTimestampsIncreaseWhenTheSystemTimeMovesBackward(): void
    {
        $this->times(1700000000.0, 1699999999.0, 1600000000.0, -5.0, 1700000000.0000001);

        $this->assertSame('1ee833b0-4afc-6000-9234-3d1239b4f540', $this->v6->create()->toString());
        $this->assertSame('1ee833b0-4afc-6001-9234-3d1239b4f540', $this->v6->create()->toString());
        $this->assertSame('1ee833b0-4afc-6002-9234-3d1239b4f540', $this->v6->create()->toString());
        $this->assertSame('1ee833b0-4afc-6003-9234-3d1239b4f540', $this->v6->create()->toString());
        $this->assertSame('1ee833b0-4afc-6004-9234-3d1239b4f540', $this->v6->create()->toString());
    }

    public function testTimestampUsesTheSystemTimeOnceItIsLater(): void
    {
        $this->times(1700000000.0, 1700000000.0, 1700000000.123456);

        $this->v1->create();
        $this->v1->create();

        $this->assertSame('04c29680-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
    }

    public function testATimeOneIntervalAfterTheLastTimestampIsUsedAsItIs(): void
    {
        $this->times(1700000000.0, 1700000000.000001);

        // The first UUID leaves the last timestamp at nine intervals after
        // its time, one before the time of the next call.
        $this->v1->create();
        GregorianState::shared()->lastIntervals += 9;

        $this->assertSame('04afc00a-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
    }

    public function testFactoriesShareOneTimestampAndOneClockSequence(): void
    {
        $this->times(1700000000.0);
        $this->clockSequences(0x1234, 0x0abc);

        $otherV1 = new UuidV1Factory(new StaticNic(self::NODE));

        $this->assertSame('04afc000-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
        $this->assertSame('1ee833b0-4afc-6001-9234-3d1239b4f540', $this->v6->create()->toString());
        $this->assertSame('04afc002-833b-11ee-9234-3d1239b4f540', $otherV1->create()->toString());
        $this->assertCount(1, $this->randomIntCalls);
    }

    public function testAClockSequenceFromTheCallerIsUsedWithoutDrawingOne(): void
    {
        $this->times(1700000000.0);

        $this->assertSame('04afc000-833b-11ee-b321-3d1239b4f540', $this->v1->create(clockSequence: 0x3321)->toString());
        $this->assertSame([], $this->randomIntCalls);

        // The next UUID draws the clock sequence, and the caller's is not
        // kept.
        $this->assertSame('04afc001-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
        $this->assertCount(1, $this->randomIntCalls);
    }

    #[TestWith([0, '8000'])]
    #[TestWith([0x3fff, 'bfff'])]
    #[TestWith([0x4000, '8000'])]
    #[TestWith([0x4001, '8001'])]
    #[TestWith([0xffff, 'bfff'])]
    #[TestWith([0x10001, '8001'])]
    #[TestWith([-1, 'bfff'])]
    #[TestWith([-16385, 'bfff'])]
    public function testTheLast14BitsOfAClockSequenceFromTheCallerAreUsed(int $clockSequence, string $expected): void
    {
        $this->times(1700000000.0);

        $v1 = $this->v1->create(clockSequence: $clockSequence);
        $v6 = $this->v6->create(clockSequence: $clockSequence, dateTime: new DateTimeImmutable('@1700000000'));

        $this->assertSame($expected, substr($v1->toString(), 19, 4));
        $this->assertSame($expected, substr($v6->toString(), 19, 4));
    }

    public function testADateTimeIsUsedAsItIsWithAClockSequenceDrawnForTheCall(): void
    {
        $this->times(1700000000.0);
        $this->clockSequences(0x1234, 0x0001, 0x0002);

        $dateTime = new DateTimeImmutable('@1700000000.123456');

        $this->assertSame('04afc000-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
        $this->assertSame('04c29680-833b-11ee-8001-3d1239b4f540', $this->v1->create(dateTime: $dateTime)->toString());
        $this->assertSame('1ee833b0-4c29-6680-8002-3d1239b4f540', $this->v6->create(dateTime: $dateTime)->toString());
        $this->assertSame([[0, 0x3fff], [0, 0x3fff], [0, 0x3fff]], $this->randomIntCalls);

        // The date-time changed neither the shared timestamp nor the shared
        // clock sequence.
        $this->assertSame('04afc001-833b-11ee-9234-3d1239b4f540', $this->v1->create()->toString());
        $this->assertCount(3, $this->randomIntCalls);
    }

    public function testADateTimeBeforeAnySystemTimeLeavesTheSharedStateAlone(): void
    {
        $this->v1->create(dateTime: new DateTimeImmutable('@1700000000'));

        $this->assertEquals(new GregorianState(), GregorianState::shared());
        $this->assertSame(0, $this->getmypidCalls);
    }

    public function testADateTimeWithAClockSequenceDrawsNoNumber(): void
    {
        $uuid = $this->v1->create(clockSequence: 0x3321, dateTime: new DateTimeImmutable('@1700000000'));

        $this->assertSame('04afc000-833b-11ee-b321-3d1239b4f540', $uuid->toString());
        $this->assertSame([], $this->randomIntCalls);
    }

    public function testProcessIdentifierIsReadOnceWhileTheTimeStaysWithin10Microseconds(): void
    {
        $this->times(1700000000.000100, 1700000000.000110, 1700000000.000100, 1700000000.000090, 1700000000.000100);

        for ($i = 0; $i < 5; $i++) {
            $this->v1->create();
        }

        $this->assertSame(1, $this->getmypidCalls);
    }

    public function testProcessIdentifierIsMeasuredFromTheTimeLastReadAndNotFromTheLastTimestamp(): void
    {
        // The second time is far before the first, so the last timestamp
        // stays near the first time while the third time is measured from the
        // second.
        $this->times(1700000000.000100, 1600000000.000100, 1600000000.000105);

        $this->v1->create();
        $this->v1->create();
        $this->v1->create();

        $this->assertSame(2, $this->getmypidCalls);
    }

    #[TestWith([1700000000.000111])]
    #[TestWith([1700000000.000089])]
    public function testProcessIdentifierIsReadWhenTheTimeMovesMoreThan10Microseconds(float $second): void
    {
        $this->times(1700000000.000100, $second);

        $this->v1->create();
        $this->v6->create();

        $this->assertSame(2, $this->getmypidCalls);
    }

    public function testAnotherProcessDrawsItsOwnClockSequence(): void
    {
        $this->times(1700000000.0, 1700000000.000005, 1700000000.000020, 1700000000.000020);
        $this->processIds(100, 200);
        $this->clockSequences(0x1234, 0x0abc);

        $this->assertSame('9234', substr($this->v1->create()->toString(), 19, 4));

        // The fork is not noticed within 10 microseconds.
        $this->assertSame('9234', substr($this->v1->create()->toString(), 19, 4));
        $this->assertSame(1, $this->getmypidCalls);

        $this->assertSame('8abc', substr($this->v1->create()->toString(), 19, 4));
        $this->assertSame('8abc', substr($this->v6->create()->toString(), 19, 4));
        $this->assertSame(2, $this->getmypidCalls);
        $this->assertCount(2, $this->randomIntCalls);
        $this->assertSame(200, GregorianState::shared()->processId);
    }

    public function testTheSameProcessKeepsItsClockSequence(): void
    {
        $this->times(1700000000.0, 1700000001.0);
        $this->clockSequences(0x1234, 0x0abc);

        $this->assertSame('9234', substr($this->v1->create()->toString(), 19, 4));
        $this->assertSame('9234', substr($this->v1->create()->toString(), 19, 4));
        $this->assertSame(2, $this->getmypidCalls);
    }

    public function testAProcessIdentifierThatCannotBeReadKeepsTheClockSequence(): void
    {
        $this->times(1700000000.0, 1700000001.0);
        $this->clockSequences(0x1234, 0x0abc);
        ReplacedFunctions::replace('getmypid', static fn (): bool => false);

        $this->assertSame('9234', substr($this->v1->create()->toString(), 19, 4));
        $this->assertSame('9234', substr($this->v1->create()->toString(), 19, 4));
        $this->assertFalse(GregorianState::shared()->processId);
    }

    public function testProcessIdentifierIsNotReadWhenGetmypidIsMissing(): void
    {
        $this->times(1700000000.0, 1700000001.0);
        ReplacedFunctions::remove('getmypid');

        $factory = new UuidV1Factory(new StaticNic(self::NODE));

        ReplacedFunctions::replace('getmypid', static fn (): never => throw new LogicException('Unexpected call'));

        $this->assertSame('04afc000-833b-11ee-9234-3d1239b4f540', $factory->create()->toString());
        $this->assertSame('05485680-833b-11ee-9234-3d1239b4f540', $factory->create()->toString());
        $this->assertNull(GregorianState::shared()->processId);
    }

    public function testProcessIdentifierIsNotReadWhenTheProcessCannotFork(): void
    {
        $this->times(1700000000.0, 1700000001.0);
        $this->processCannotFork();

        $factory = new UuidV1Factory(new StaticNic(self::NODE));

        // The factory was made when the process could not fork, so it does not
        // read the identifier of the process.
        $this->processMayFork();

        $this->assertSame('04afc000-833b-11ee-9234-3d1239b4f540', $factory->create()->toString());
        $this->assertSame('05485680-833b-11ee-9234-3d1239b4f540', $factory->create()->toString());
        $this->assertSame(0, $this->getmypidCalls);
        $this->assertNull(GregorianState::shared()->processId);
    }

    #[TestWith(['pcntl_fork'])]
    #[TestWith(['pcntl_rfork'])]
    #[TestWith(['pcntl_forkx'])]
    public function testProcessIdentifierIsReadWhenAFunctionMayFork(string $function): void
    {
        $this->times(1700000000.0);
        $this->processCannotFork();
        ReplacedFunctions::replace($function, static fn (): never => throw new LogicException('Unexpected call'));

        (new UuidV1Factory(new StaticNic(self::NODE)))->create();

        $this->assertSame(1, $this->getmypidCalls);
    }

    #[TestWith(['swoole'])]
    #[TestWith(['openswoole'])]
    public function testProcessIdentifierIsReadWhenAnExtensionMayFork(string $extension): void
    {
        $this->times(1700000000.0);
        $this->processCannotFork();
        ReplacedFunctions::replace('extension_loaded', static fn (string $name): bool => $name === $extension);

        (new UuidV1Factory(new StaticNic(self::NODE)))->create();

        $this->assertSame(1, $this->getmypidCalls);
    }

    /**
     * The tests run on the command line, where the "preload" setting lets any
     * script use FFI
     *
     * @return array<string, array{enable: string, calls: int}>
     */
    public static function ffiProvider(): array
    {
        return [
            'enabled as 1' => ['enable' => '1', 'calls' => 1],
            'enabled as 2' => ['enable' => '2', 'calls' => 1],
            'enabled as On' => ['enable' => 'On', 'calls' => 1],
            'enabled as TRUE' => ['enable' => 'TRUE', 'calls' => 1],
            'enabled as yes' => ['enable' => 'yes', 'calls' => 1],
            'enabled for preloading' => ['enable' => 'preload', 'calls' => 1],
            'enabled for preloading, in capitals' => ['enable' => 'PRELOAD', 'calls' => 1],
            'disabled as an empty string' => ['enable' => '', 'calls' => 0],
            'disabled as 0' => ['enable' => '0', 'calls' => 0],
            'disabled as off' => ['enable' => 'off', 'calls' => 0],
            'disabled as false' => ['enable' => 'false', 'calls' => 0],
        ];
    }

    #[DataProvider('ffiProvider')]
    public function testProcessIdentifierIsReadWhenAScriptMayForkThroughFfi(string $enable, int $calls): void
    {
        $this->times(1700000000.0);
        $this->processCannotFork();
        $this->iniValues(['ffi.enable' => $enable, 'opcache.preload' => '']);

        (new UuidV1Factory(new StaticNic(self::NODE)))->create();

        $this->assertSame($calls, $this->getmypidCalls);
    }

    #[TestWith([-12219292800.0, '00000000-0000-1000'])]
    #[TestWith([103072857659.0, 'fefeef80-ffff-1fff'])]
    public function testSystemTimeAtTheLimitsOfTheRange(float $microtime, string $expected): void
    {
        $this->times($microtime);

        $this->assertSame($expected, substr($this->v1->create()->toString(), 0, 18));
    }

    #[TestWith([-12219292800.000001, '-12219292800.000002'])]
    #[TestWith([103072857660.0, '103072857660.0'])]
    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    public function testThrowsWhenTheSystemTimeIsOutsideTheRange(float $microtime, string $received): void
    {
        $this->times(1700000000.0, $microtime);

        // The check is made on every call.
        $this->v6->create();

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The system must return the current time as a count of seconds from 1582-10-15 00:00:00 UTC '
            . 'to 5236-03-31 21:21:00 UTC; received ' . $received,
        );

        $this->v6->create();
    }

    public function testTimestampMayReachItsLargestValue(): void
    {
        $this->times(1700000000.0);
        GregorianState::shared()->lastIntervals = 0x0ffffffffffffffe;

        $this->assertSame('ffffffff-ffff-1fff-9234-3d1239b4f540', $this->v1->create()->toString());
    }

    public function testThrowsWhenTheTimestampWouldMovePastItsLargestValue(): void
    {
        $this->times(1700000000.0);
        GregorianState::shared()->lastIntervals = 0x0fffffffffffffff;

        try {
            $this->v1->create();
            $this->fail('The factory moved the timestamp past its largest value');
        } catch (TimeSourceFailure $exception) {
            $this->assertSame(
                'The timestamp cannot move past 5236-03-31 21:21:00.684697 UTC',
                $exception->getMessage(),
            );
        }

        $this->assertSame(0x0fffffffffffffff, GregorianState::shared()->lastIntervals);
    }

    public function testThrowsWhenTheRandomSourceFailsForTheSystemTime(): void
    {
        $failure = new RandomException('No random number');

        $this->times(1700000000.0);
        ReplacedFunctions::throws('random_int', $failure);

        try {
            $this->v1->create();
            $this->fail('The factory created a UUID without a random number');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get a random number from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }

        // No clock sequence was stored, so the next UUID draws one.
        $this->assertNull(GregorianState::shared()->clockSequence);
        $this->clockSequences(0x1234);
        $this->assertSame('9234', substr($this->v1->create()->toString(), 19, 4));
    }

    public function testThrowsWhenTheRandomSourceFailsForADateTime(): void
    {
        $failure = new RandomException('No random number');
        ReplacedFunctions::throws('random_int', $failure);

        try {
            $this->v6->create(dateTime: new DateTimeImmutable('@1700000000'));
            $this->fail('The factory created a UUID without a random number');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get a random number from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testNodeFollowsTheNodeOfEachCall(): void
    {
        $this->times(1700000000.0);

        $this->assertSame('3d1239b4f540', $this->v1->create()->getNode());
        $this->assertSame('0102030405ff', $this->v1->create(node: '0102030405ff')->getNode());
        $this->assertSame('0102030405ff', $this->v1->create(node: 0x0102030405ff)->getNode());
        $this->assertSame('0300000000aa', $this->v1->create(node: new StaticNic('0200000000aa'))->getNode());
        $this->assertSame('3d1239b4f540', $this->v1->create()->getNode());
        $this->assertSame('3d1239b4f540', $this->v1->create()->getNode());
    }

    public function testTheFactoryNicIsAskedForItsAddressForEachUuid(): void
    {
        $this->times(1700000000.0);

        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->times(3)->andReturn('0102030405ff', '0102030405ff', 'aabbccddeeff');

        $factory = new UuidV6Factory($nic);

        $this->assertSame('0102030405ff', $factory->create()->getNode());
        $this->assertSame('0102030405ff', $factory->create()->getNode());
        $this->assertSame('aabbccddeeff', $factory->create()->getNode());
    }

    #[TestWith([''])]
    #[TestWith(['0102030405ff0'])]
    #[TestWith(['not hexadecim'])]
    public function testARefusedNodeIsRefusedOnTheFirstCallAndUsesNoTimestamp(string $address): void
    {
        $this->times(1700000000.0);

        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->twice()->andReturn($address, '0102030405ff');

        $factory = new UuidV1Factory($nic);

        try {
            $factory->create();
            $this->fail('The factory accepted the address');
        } catch (InvalidArgument) {
            $this->assertEquals(new GregorianState(), GregorianState::shared());
        }

        $this->assertSame('04afc000-833b-11ee-9234-0102030405ff', $factory->create()->toString());
    }

    public function testARefusedNodeIsRefusedAfterAnAcceptedOne(): void
    {
        $this->times(1700000000.0);

        $nic = $this->mockery(Nic::class);
        $nic->expects('address')->times(3)->andReturn('0102030405ff', '', '0102030405ff');

        $factory = new UuidV1Factory($nic);
        $factory->create();

        try {
            $factory->create();
            $this->fail('The factory accepted the address');
        } catch (InvalidArgument) {
            $this->assertSame('04afc001-833b-11ee-9234-0102030405ff', $factory->create()->toString());
        }
    }

    public function testTheDefaultNicReturnsARandomAddressWithTheMulticastBit(): void
    {
        $uuid = (new UuidV1Factory())->create();

        $this->assertSame(1, hexdec($uuid->getNode()[1]) & 1);
    }

    public function testSharedStateIsOneObject(): void
    {
        $this->assertSame(GregorianState::shared(), GregorianState::shared());
    }

    public function testTimestampsForTheRealSystemTimeIncrease(): void
    {
        ReplacedFunctions::reset();

        $previous = $this->v6->create();

        for ($i = 0; $i < 10000; $i++) {
            $uuid = $this->v6->create();
            $this->assertSame(1, $uuid->compareTo($previous));
            $previous = $uuid;
        }
    }

    /**
     * @return array<string, array{version: int}>
     */
    public static function versionProvider(): array
    {
        return [
            'version 1' => ['version' => 1],
            'version 6' => ['version' => 6],
        ];
    }

    /**
     * @return array<string, array{version: int, function: string}>
     */
    public static function versionAndFunctionProvider(): array
    {
        return [
            'version 1' => ['version' => 1, 'function' => 'uuid_v1'],
            'version 6' => ['version' => 6, 'function' => 'uuid_v6'],
        ];
    }

    /**
     * @return array<string, array{
     *     version: int,
     *     node: Nic | int<0, 281474976710655> | non-empty-string | null,
     *     nic: Nic | null,
     *     expected: string,
     * }>
     */
    public static function nodeProvider(): array
    {
        $cases = [];

        foreach ([1, 6] as $version) {
            $cases["version $version, integer 1"] = [
                'version' => $version,
                'node' => 1,
                'nic' => null,
                'expected' => '010000000001',
            ];
            $cases["version $version, string '1'"] = [
                'version' => $version,
                'node' => '1',
                'nic' => null,
                'expected' => '010000000001',
            ];
            $cases["version $version, string of 12 characters"] = [
                'version' => $version,
                'node' => '0242ac130003',
                'nic' => null,
                'expected' => '0342ac130003',
            ];
            $cases["version $version, StaticNic"] = [
                'version' => $version,
                'node' => new StaticNic(1),
                'nic' => null,
                'expected' => '010000000001',
            ];
            $cases["version $version, NIC of the factory"] = [
                'version' => $version,
                'node' => null,
                'nic' => new StaticNic(1),
                'expected' => '010000000001',
            ];
        }

        return $cases;
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateLeavesARandomNodeToTheExtension(int $version): void
    {
        $this->useFastUuid();

        $factory = $this->factoryFor($version);

        foreach ([$factory->create(), $factory->create(), $factory->create(new RandomNic())] as $uuid) {
            $this->assertSame(1, hexdec($uuid->getNode()[1]) & 1);
        }

        $this->assertNotSame($factory->create()->getNode(), $factory->create()->getNode());
        $this->assertNotSame(
            $factory->create(new RandomNic())->getNode(),
            $factory->create(new RandomNic())->getNode(),
        );
    }

    /**
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node
     */
    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('nodeProvider')]
    public function testCreatePassesTheCallersNode(
        int $version,
        Nic | int | string | null $node,
        ?Nic $nic,
        string $expected,
    ): void {
        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $uuid = $this->factoryFor($version, $nic)->create($node, 5);

        $this->assertSame($expected, $uuid->getNode());
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreatePassesTheLast14BitsOfTheClockSequence(int $version): void
    {
        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $factory = $this->factoryFor($version);

        $this->assertSame('8005', substr($factory->create(clockSequence: 5)->toString(), 19, 4));
        $this->assertSame('bfff', substr($factory->create(clockSequence: 0x1ffff)->toString(), 19, 4));
        $this->assertSame('bfff', substr($factory->create(clockSequence: -1)->toString(), 19, 4));
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateGivesEachUuidWithARandomNodeItsOwnClockSequence(int $version): void
    {
        $this->useFastUuid();

        $factory = $this->factoryFor($version);
        $clockSequences = [];

        for ($i = 0; $i < 20; $i++) {
            $clockSequences[substr($factory->create()->toString(), 19, 4)] = true;
        }

        $this->assertGreaterThan(1, count($clockSequences));
        $this->assertSame([], $this->randomIntCalls);
        $this->assertSame(0, $this->getmypidCalls);
    }

    /**
     * @param Nic | int<0, 281474976710655> | non-empty-string | null $node
     */
    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('nodeProvider')]
    public function testCreateKeepsOneClockSequenceForANodeThatIsNotRandom(
        int $version,
        Nic | int | string | null $node,
        ?Nic $nic,
        string $expected,
    ): void {
        $this->useFastUuid();
        $this->noClockAndNoRandomBytes();
        $this->clockSequences(0x1234, 0x0abc);

        $first = $this->factoryFor($version, $nic);
        $second = $this->factoryFor($version === 1 ? 6 : 1, $nic);

        foreach ([$first->create($node), $first->create($node), $second->create($node)] as $uuid) {
            $this->assertSame('9234', substr($uuid->toString(), 19, 4));
            $this->assertSame($expected, $uuid->getNode());
        }

        $this->assertSame([[0, 0x3fff]], $this->randomIntCalls);
        $this->assertSame(0x1234, GregorianState::shared()->clockSequence);
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateDrawsAnotherClockSequenceWhenTheProcessChanges(int $version): void
    {
        $this->useFastUuid();
        $this->noClockAndNoRandomBytes();
        $this->processIds(100, 100, 200);
        $this->clockSequences(0x1234, 0x0abc);

        $factory = $this->factoryFor($version, new StaticNic(1));

        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertSame('8abc', substr($factory->create()->toString(), 19, 4));
        $this->assertSame('8abc', substr($factory->create()->toString(), 19, 4));
        $this->assertSame(4, $this->getmypidCalls);
        $this->assertCount(2, $this->randomIntCalls);
        $this->assertSame(200, GregorianState::shared()->processId);
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateKeepsTheClockSequenceWhenTheProcessIdentifierCannotBeRead(int $version): void
    {
        $this->useFastUuid();
        $this->noClockAndNoRandomBytes();
        $this->clockSequences(0x1234, 0x0abc);
        ReplacedFunctions::replace('getmypid', static fn (): bool => false);

        $factory = $this->factoryFor($version, new StaticNic(1));

        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertCount(1, $this->randomIntCalls);
        $this->assertFalse(GregorianState::shared()->processId);
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateKeepsTheClockSequenceWhenGetmypidIsMissing(int $version): void
    {
        $this->useFastUuid();
        $this->noClockAndNoRandomBytes();
        $this->clockSequences(0x1234, 0x0abc);
        ReplacedFunctions::remove('getmypid');

        $factory = $this->factoryFor($version, new StaticNic(1));

        ReplacedFunctions::replace('getmypid', static fn (): never => throw new LogicException('Unexpected call'));

        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertCount(1, $this->randomIntCalls);
        $this->assertNull(GregorianState::shared()->processId);
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateDoesNotReadTheProcessIdentifierWhenTheProcessCannotFork(int $version): void
    {
        $this->useFastUuid();
        $this->noClockAndNoRandomBytes();
        $this->processCannotFork();
        $this->clockSequences(0x1234, 0x0abc);

        $factory = $this->factoryFor($version, new StaticNic(1));

        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
        $this->assertSame(0, $this->getmypidCalls);
        $this->assertCount(1, $this->randomIntCalls);
        $this->assertNull(GregorianState::shared()->processId);
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateThrowsWhenTheRandomSourceFailsAndKeepsNoClockSequence(int $version): void
    {
        $this->useFastUuid();
        $this->noClockAndNoRandomBytes();

        $calls = 0;

        ReplacedFunctions::replace('random_int', static function () use (&$calls): never {
            $calls++;

            throw new RandomException('No random numbers');
        });

        $factory = $this->factoryFor($version, new StaticNic(1));

        try {
            $factory->create();
            $this->fail('Expected RandomSourceFailure');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get a random number from the system', $exception->getMessage());
        }

        $this->assertSame(1, $calls);
        $this->assertNull(GregorianState::shared()->clockSequence);
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateRefusesANodeBeforeDrawingAClockSequence(int $version): void
    {
        $this->useFastUuid();
        $this->noClockAndNoRandomBytes();
        $this->clockSequences(0x1234);

        try {
            $this->factoryFor($version)->create('xyz');
            $this->fail('Expected InvalidArgument');
        } catch (InvalidArgument) {
            $this->assertSame([], $this->randomIntCalls);
            $this->assertNull(GregorianState::shared()->clockSequence);
        }
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionProvider')]
    public function testCreateWithADateTimeNeitherUsesNorChangesTheKeptClockSequence(int $version): void
    {
        $this->useFastUuid();
        $this->clockSequences(0x1234, 0x0abc);

        $factory = $this->factoryFor($version, new StaticNic(1));
        $dateTime = new DateTimeImmutable('2023-11-14 22:13:20 UTC');

        $factory->create(dateTime: $dateTime);

        $this->assertNull(GregorianState::shared()->clockSequence);
        $this->assertNull(GregorianState::shared()->processId);

        $this->clockSequences(0x1234, 0x0abc);

        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));

        $factory->create(dateTime: $dateTime);

        $this->assertSame(0x1234, GregorianState::shared()->clockSequence);
        $this->assertSame('9234', substr($factory->create()->toString(), 19, 4));
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateIncreasesTheTimestamp(): void
    {
        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        $factories = [1 => $this->factoryFor(1), 6 => $this->factoryFor(6)];
        $previous = 0;

        for ($i = 0; $i < 1000; $i++) {
            $version = $i % 2 === 0 ? 1 : 6;
            $timestamp = $this->timestamp($version, $factories[$version]->create()->toString());

            $this->assertGreaterThan($previous, $timestamp);

            $previous = $timestamp;
        }
    }

    #[DataProvider('versionAndFunctionProvider')]
    public function testCreateMakesTheUuidItselfWhenTheFunctionThrowsARandomException(
        int $version,
        string $function,
    ): void {
        $factory = $this->factoryFor($version);

        $expected = $this->uuidOfTheLibrary($factory);

        $this->pretendFastUuid();

        ReplacedFunctions::throws($function, new RandomException('The extension failed'));

        $this->assertSame($expected, $factory->create()->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('versionAndFunctionProvider')]
    public function testCreateMakesTheUuidItselfWhenTheFunctionThrows(int $version, string $function): void
    {
        $factory = $this->factoryFor($version);

        $expected = $this->uuidOfTheLibrary($factory);

        $this->pretendFastUuid();

        ReplacedFunctions::throws($function, new UnsupportedOperationException('The extension failed'));

        $this->assertSame($expected, $factory->create()->toString());
    }

    #[DataProvider('versionProvider')]
    public function testCreateRefusesANodeThatIsNotAnAddressWhenTheExtensionIsLoaded(int $version): void
    {
        $this->pretendFastUuid();

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The NIC address must be a positive 48-bit integer or hexadecimal string');

        $this->factoryFor($version)->create('xyz');
    }

    /**
     * Returns the string that this library makes for the system's time, and
     * sets the state back to what it was before
     */
    private function uuidOfTheLibrary(UuidV1Factory | UuidV6Factory $factory): string
    {
        $this->times(1700000000.0);

        $state = GregorianState::shared();
        $string = $factory->create()->toString();

        $state->lastIntervals = -1;
        $state->lastReadIntervals = null;
        $state->clockSequence = null;

        return $string;
    }

    private function factoryFor(int $version, ?Nic $nic = null): UuidV1Factory | UuidV6Factory
    {
        $nic ??= new RandomNic();

        return $version === 1 ? new UuidV1Factory($nic) : new UuidV6Factory($nic);
    }

    /**
     * Returns the 60-bit timestamp of the string
     */
    private function timestamp(int $version, string $uuid): int
    {
        $hexadecimal = $version === 1
            ? substr($uuid, 15, 3) . substr($uuid, 9, 4) . substr($uuid, 0, 8)
            : substr($uuid, 0, 8) . substr($uuid, 9, 4) . substr($uuid, 15, 3);

        return (int) hexdec($hexadecimal);
    }

    /**
     * Makes ini_get() return the value for each option given, and PHP's own
     * value for any other option
     *
     * @param array<string, string | false> $values
     */
    private function iniValues(array $values): void
    {
        ReplacedFunctions::replace(
            'ini_get',
            static fn (string $option): string | false => array_key_exists($option, $values)
                ? $values[$option]
                : ini_get($option),
        );
    }

    /**
     * Makes this process look as if it cannot fork: no function of pcntl that
     * forks, and no FFI
     */
    private function processCannotFork(): void
    {
        ReplacedFunctions::remove('pcntl_fork');
        ReplacedFunctions::remove('pcntl_rfork');
        ReplacedFunctions::remove('pcntl_forkx');
        $this->iniValues(['ffi.enable' => false]);
    }

    /**
     * Makes pcntl_fork() look as if it exists, so that the factories read the
     * identifier of the process whatever PHP runs the tests
     */
    private function processMayFork(): void
    {
        ReplacedFunctions::replace('pcntl_fork', static fn (): never => throw new LogicException('Unexpected call'));
    }

    /**
     * Makes random_int() return each clock sequence in turn, and then the last
     * one again, and records the arguments of each call
     */
    private function clockSequences(int $clockSequence, int ...$later): void
    {
        ReplacedFunctions::replace('random_int', function (int $min, int $max) use (&$clockSequence, &$later): int {
            $this->randomIntCalls[] = [$min, $max];
            $current = $clockSequence;

            if ($later !== []) {
                $clockSequence = array_shift($later);
            }

            return $current;
        });
    }

    /**
     * Makes getmypid() return each identifier in turn, and then the last one
     * again, and counts its calls
     */
    private function processIds(int $processId, int ...$later): void
    {
        ReplacedFunctions::replace('getmypid', function () use (&$processId, &$later): int {
            $this->getmypidCalls++;
            $current = $processId;

            if ($later !== []) {
                $processId = array_shift($later);
            }

            return $current;
        });
    }

    /**
     * Makes microtime() return each time in turn, and then the last one again
     */
    private function times(float $time, float ...$later): void
    {
        ReplacedFunctions::returns('microtime', $time, ...$later);
    }
}
