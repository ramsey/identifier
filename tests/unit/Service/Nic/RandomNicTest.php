<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Service\Nic;

use Exception;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\SimpleCache\CacheException;
use Psr\SimpleCache\CacheInterface;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Service\Nic\MacAddressNotFound;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;
use ReflectionMethod;

use function hexdec;
use function strlen;
use function substr;

class RandomNicTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAddress(): void
    {
        $nic = new RandomNic();
        $address = $nic->address();
        $firstOctet = substr($address, 0, 2);

        $this->assertSame(12, strlen($address));

        // Assert the multicast bit is set.
        $this->assertSame(1, hexdec($firstOctet) & 0x01);

        // Assert the address is the same for subsequent calls.
        $this->assertSame($address, $nic->address());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAddressFoundInCache(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_33d80f4b')->andReturn('aabbccddeeff');

        $nic = new RandomNic($cache);

        $this->assertSame('aabbccddeeff', $nic->address());

        // This second assertion tests that the cache is not accessed again.
        $this->assertSame('aabbccddeeff', $nic->address());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAddressStoredInCache(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_33d80f4b')->andReturnNull();
        $cache
            ->expects('set')
            ->with('__ramsey_id_33d80f4b', Mockery::pattern('/^[0-9a-f]{12}$/i'))
            ->andReturnTrue();

        $nic = new RandomNic($cache);
        $address = $nic->address();

        $this->assertSame(12, strlen($address));

        // This second assertion tests that the cache get() and set() methods
        // are not called again, and that we still get the same address.
        $this->assertSame($address, $nic->address());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAddressStoredInCacheIsSomehowAnEmptyString(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_33d80f4b')->andReturn('');
        $cache
            ->expects('set')
            ->with('__ramsey_id_33d80f4b', Mockery::pattern('/^[0-9a-f]{12}$/i'))
            ->andReturnTrue();

        $nic = new RandomNic($cache);
        $address = $nic->address();

        $this->assertSame(12, strlen($address));

        // This second assertion tests that the cache get() and set() methods
        // are not called again, and that we still get the same address.
        $this->assertSame($address, $nic->address());
    }

    /**
     * This test runs in a separate process because RandomNic::$address is a
     * static property and is set in earlier tests, and for this test to pass,
     * it must not be set
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAddressThrowsExceptionFromCache(): void
    {
        $exception = new class extends Exception implements CacheException {
        };

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_33d80f4b')->andThrow($exception);

        $nic = new RandomNic($cache);

        $this->expectException(MacAddressNotFound::class);
        $this->expectExceptionMessage('Unable to retrieve MAC address from cache');

        $nic->address();
    }

    public function testGeneratedAddressesSetOnlyTheMulticastBit(): void
    {
        $method = new ReflectionMethod(RandomNic::class, 'generateAddress');
        $nic = new RandomNic();
        $lowestBits = [];

        // The chance that 64 random addresses all have the same lowest bit is
        // too small to matter.
        for ($i = 0; $i < 64; $i++) {
            /** @var string $address */
            $address = $method->invoke($nic);
            $lowestBits[hexdec(substr($address, -1)) & 1] = true;
        }

        $this->assertCount(2, $lowestBits);
    }

    #[TestWith([0, '010000000000'])]
    #[TestWith([0x00ffffffffff, '01ffffffffff'])]
    #[TestWith([0xfeffffffffff, 'ffffffffffff'])]
    #[TestWith([0xffffffffffff, 'ffffffffffff'])]
    public function testGeneratedAddressIsARandom48BitNumberWithTheMulticastBitSet(int $number, string $expected): void
    {
        $arguments = [];
        ReplacedFunctions::replace('random_int', static function (int $min, int $max) use (&$arguments, $number): int {
            $arguments[] = [$min, $max];

            return $number;
        });

        $method = new ReflectionMethod(RandomNic::class, 'generateAddress');

        $this->assertSame($expected, $method->invoke(new RandomNic()));
        $this->assertSame([[0, 0xffffffffffff]], $arguments);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAddressThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('no random source');
        ReplacedFunctions::throws('random_int', $failure);

        try {
            (new RandomNic())->address();
            $this->fail('The address was generated without a random source');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get a random number from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }
}
