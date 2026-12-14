<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Service\Nic;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Service\Dce\StaticDce;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Uuid\UuidV1Factory;
use Ramsey\Identifier\Uuid\UuidV2Factory;
use Ramsey\Identifier\Uuid\UuidV6Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;
use ReflectionClass;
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

    #[RequiresPhpExtension('fast_uuid')]
    public function testNoAddressIsGeneratedWhenTheExtensionMakesTheUuid(): void
    {
        $class = new ReflectionClass(RandomNic::class);
        $class->setStaticPropertyValue('address', null);

        $this->useFastUuid();
        $this->onlyTheExtensionCreates();

        (new UuidV1Factory())->create();
        $this->assertNull($class->getStaticPropertyValue('address'), 'version 1');

        (new UuidV2Factory(new StaticDce(501)))->create();
        $this->assertNull($class->getStaticPropertyValue('address'), 'version 2');

        (new UuidV6Factory())->create();
        $this->assertNull($class->getStaticPropertyValue('address'), 'version 6');
    }
}
