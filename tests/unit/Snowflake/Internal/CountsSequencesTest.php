<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake\Internal;

use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Snowflake\Internal\CountsSequences;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function array_map;
use function array_shift;
use function range;

use const PHP_INT_MIN;

class CountsSequencesTest extends TestCase
{
    use CountsSequences;

    private const int MAX_SEQUENCE = 0x0fff;
    private const int MAX_TIMESTAMP = 0x3ffffffffff;
    private const int SHIFTS = 22;

    /**
     * @var list<array{int, int}>
     */
    private array $requests = [];

    public function testTheSequenceOfAMillisecondBeginsAtARandomNumberAndGoesUpByOne(): void
    {
        $this->randomNumbers(7);
        $this->assertSame([1000, 7], $this->next(1000));
        $this->assertSame([1000, 8], $this->next(1000));
        $this->assertSame([1000, 9], $this->next(1000));
        $this->assertSame([[0, self::MAX_SEQUENCE]], $this->requests);
    }

    public function testEachMillisecondHasItsOwnSequence(): void
    {
        $this->randomNumbers(7, 100, 200);
        $this->assertSame([1000, 7], $this->next(1000));
        $this->assertSame([1001, 100], $this->next(1001));
        $this->assertSame([1005, 200], $this->next(1005));
        $this->assertSame([1005, 201], $this->next(1005));
    }

    /**
     * @param int<0, max> $maxSequence
     * @param int<1, 63> $shifts
     */
    #[TestWith([0x0fff, 22])]
    #[TestWith([0x03ff, 23])]
    #[TestWith([0, 1])]
    #[TestWith([1, 63])]
    public function testAsksForARandomNumberUpToTheLargestSequenceValue(int $maxSequence, int $shifts): void
    {
        $this->randomNumbers(0);
        $this->nextTimestampAndSequence(1, self::MAX_TIMESTAMP, $shifts, $maxSequence);

        $this->assertSame([[0, $maxSequence]], $this->requests);
    }

    public function testTheTimestampIsMovedLeftAboveTheSequence(): void
    {
        $this->randomNumbers(5);
        $this->assertSame(3 << 10 | 5, $this->nextTimestampAndSequence(3, 100, 10, 0x03ff));
        $this->assertSame(3 << 10 | 6, $this->nextTimestampAndSequence(3, 100, 10, 0x03ff));
    }

    public function testTheLargestTimestampMaySetTheHighestBit(): void
    {
        $this->randomNumbers(1);
        $bits = $this->nextTimestampAndSequence(
            self::MAX_TIMESTAMP,
            self::MAX_TIMESTAMP,
            self::SHIFTS,
            self::MAX_SEQUENCE,
        );

        $this->assertSame(PHP_INT_MIN >> 41 | 1, $bits);
    }

    public function testTheTimestampMovesAheadAfterTheLargestSequenceValue(): void
    {
        $this->randomNumbers(0x0ffe, 3, 9);
        $this->assertSame([1000, 0x0ffe], $this->next(1000));
        $this->assertSame([1000, 0x0fff], $this->next(1000));

        // The timestamp is one millisecond ahead of the time, and the new
        // millisecond has its own sequence.
        $this->assertSame([1001, 3], $this->next(1000));
        $this->assertSame([1001, 4], $this->next(1000));

        // The time has reached the timestamp and has not passed it.
        $this->assertSame([1001, 5], $this->next(1001));

        // The time has passed the timestamp.
        $this->assertSame([1002, 9], $this->next(1002));
    }

    public function testATimeEarlierThanTheOneBeforeItIsUsedAsGiven(): void
    {
        $this->randomNumbers(0x0fff, 3, 9);
        $this->assertSame([1000, 0x0fff], $this->next(1000));
        $this->assertSame([1001, 3], $this->next(1000));
        $this->assertSame([1002, 9], $this->next(1002));

        // The time went backward, so the timestamp does too, and the sequence
        // of its millisecond goes on from its last value.
        $this->assertSame([1001, 4], $this->next(1001));

        // The time stands still, so the timestamp does not move ahead.
        $this->assertSame([1001, 5], $this->next(1001));
    }

    public function testTheSequenceReturnsToZeroAfterTheLargestValue(): void
    {
        $this->randomNumbers(0x0fff, 20);
        $this->assertSame([1000, 0x0fff], $this->next(1000));
        $this->assertSame([1005, 20], $this->next(1005));

        // The time went backward to a millisecond that has had its largest
        // sequence value.
        $this->assertSame([1000, 0], $this->next(1000));
        $this->assertSame([1000, 1], $this->next(1000));
    }

    public function testTheTimestampMovesAheadEachTimeTheSequenceHasItsLargestValue(): void
    {
        $this->randomNumbers(0x0fff, 0x0fff, 0x0fff);
        $this->assertSame([1000, 0x0fff], $this->next(1000));
        $this->assertSame([1001, 0x0fff], $this->next(1000));
        $this->assertSame([1002, 0x0fff], $this->next(1000));
    }

    public function testHoldsTheSequencesOfOneHundredMilliseconds(): void
    {
        $this->randomNumbers(...range(1, 100), ...[500, 600, 700]);
        // The times go down, so that each is used as given.
        foreach (range(100, 1) as $index => $milliseconds) {
            $this->assertSame([$milliseconds, $index + 1], $this->next($milliseconds));
        }

        // Every one of the hundred milliseconds still has its sequence.
        $this->assertSame([100, 2], $this->next(100));
        $this->assertSame([1, 101], $this->next(1));
        $this->assertCount(100, $this->requests);

        // Each new millisecond takes the place of the one that was first used
        // the longest time ago, which begins again at a random number when it
        // is used again.
        $this->assertSame([0, 500], $this->next(0));
        $this->assertSame([99, 3], $this->next(99));
        $this->assertSame([200, 600], $this->next(200));
        $this->assertSame([98, 4], $this->next(98));
        $this->assertSame([99, 700], $this->next(99));
    }

    public function testAMillisecondThatLostItsSequenceBeginsAgainAtARandomNumber(): void
    {
        $this->randomNumbers(...array_map(static fn (int $value): int => $value % 100, range(1, 102)));
        foreach (range(101, 1) as $milliseconds) {
            $this->nextTimestampAndSequence($milliseconds, self::MAX_TIMESTAMP, self::SHIFTS, self::MAX_SEQUENCE);
        }

        $this->assertSame([101, 2], $this->next(101));
        $this->assertCount(102, $this->requests);
    }

    public function testThrowsWhenTheTimeIsPastTheLargestTimestamp(): void
    {
        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The timestamp cannot move past the latest time a Snowflake of this kind can have',
        );

        $this->nextTimestampAndSequence(101, 100, self::SHIFTS, self::MAX_SEQUENCE);
    }

    public function testThrowsWhenTheTimestampMustMovePastTheLargestTimestamp(): void
    {
        $this->randomNumbers(0x0fff);
        $this->assertSame(
            100 << self::SHIFTS | 0x0fff,
            $this->nextTimestampAndSequence(100, 100, self::SHIFTS, self::MAX_SEQUENCE),
        );

        foreach ([100, 101] as $milliseconds) {
            try {
                $this->nextTimestampAndSequence($milliseconds, 100, self::SHIFTS, self::MAX_SEQUENCE);
                $this->fail('Expected the timestamp to be refused');
            } catch (TimeSourceFailure $exception) {
                $this->assertSame(
                    'The timestamp cannot move past the latest time a Snowflake of this kind can have',
                    $exception->getMessage(),
                );
            }
        }

        // A failure changes nothing: 100 is not earlier than the last time
        // used, so the timestamp moves ahead, and 99 is used as given.
        $this->randomNumbers(8, 9);
        $this->assertSame([101, 8], $this->next(100));
        $this->assertSame([99, 9], $this->next(99));
        $this->assertSame([100, 0], $this->next(100));
    }

    public function testThrowsWhenTheRandomSourceFails(): void
    {
        $this->randomNumbers(0x0fff);
        $this->assertSame([1000, 0x0fff], $this->next(1000));

        $failure = new RandomException('No random numbers');
        ReplacedFunctions::throws('random_int', $failure);
        try {
            $this->nextTimestampAndSequence(2000, self::MAX_TIMESTAMP, self::SHIFTS, self::MAX_SEQUENCE);
            $this->fail('Expected the random source to fail');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get a random number from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }

        // A failure changes nothing: 1000 is not earlier than the last time
        // used, so the timestamp moves ahead, and 999 is used as given.
        $this->randomNumbers(4, 5);
        $this->assertSame([1001, 4], $this->next(1000));
        $this->assertSame([999, 5], $this->next(999));
    }

    public function testHoldsEverySequenceWhenTheRandomSourceFails(): void
    {
        $this->randomNumbers(...range(1, 100));
        foreach (range(1, 100) as $milliseconds) {
            $this->assertSame([$milliseconds, $milliseconds], $this->next($milliseconds));
        }

        ReplacedFunctions::throws('random_int', new RandomException('No random numbers'));
        try {
            $this->next(101);
            $this->fail('Expected the random source to fail');
        } catch (RandomSourceFailure) {
            // The millisecond that was first used the longest time ago goes on
            // from its last sequence value, with no random number.
            $this->assertSame([1, 2], $this->next(1));
        }
    }

    /**
     * Returns the timestamp and the sequence value of the next Snowflake
     *
     * @return array{int, int}
     */
    private function next(int $milliseconds): array
    {
        $bits = $this->nextTimestampAndSequence(
            $milliseconds,
            self::MAX_TIMESTAMP,
            self::SHIFTS,
            self::MAX_SEQUENCE,
        );

        return [$bits >> self::SHIFTS, $bits & self::MAX_SEQUENCE];
    }

    /**
     * Makes random_int() return each number in turn, and records what it was
     * asked for
     */
    private function randomNumbers(int ...$numbers): void
    {
        ReplacedFunctions::replace('random_int', function (int $min, int $max) use (&$numbers): int {
            $this->requests[] = [$min, $max];

            return array_shift($numbers) ?? throw new LogicException('No random number is left');
        });
    }
}
