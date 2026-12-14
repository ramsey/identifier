<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Ramsey\Identifier\Service\Dce\StaticDce;
use Ramsey\Identifier\Service\Nic\Nic;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Uuid\DceDomain;
use Ramsey\Identifier\Uuid\MicrosoftGuid;
use Ramsey\Identifier\Uuid\UuidV1;
use Ramsey\Identifier\Uuid\UuidV1Factory;
use Ramsey\Identifier\Uuid\UuidV2;
use Ramsey\Identifier\Uuid\UuidV2Factory;
use Ramsey\Identifier\Uuid\UuidV6;
use Ramsey\Identifier\Uuid\UuidV6Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;

use function extension_loaded;

/**
 * Tests what this library does when a call to the fast_uuid extension fails
 * with an exception of the extension
 *
 * Each test runs in a process of its own, since it loads the declarations of
 * stubs/fast_uuid.php, in which every function and method throws. The tests
 * need a PHP without the extension.
 */
#[RunTestsInSeparateProcesses]
class FastUuidStandInTest extends TestCase
{
    protected function setUp(): void
    {
        if (extension_loaded('fast_uuid')) {
            $this->markTestSkipped('The stand-in cannot be loaded where the extension is loaded');
        }

        require_once __DIR__ . '/../../../stubs/fast_uuid.php';

        $this->pretendFastUuid();
    }

    public function testVersion1WithANodeIsMadeByThisLibraryWhenTheExtensionThrows(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.0);

        $uuid = (new UuidV1Factory())->create(1, 5);

        $this->assertSame('04afc000-833b-11ee-8005-010000000001', $uuid->toString());
    }

    public function testVersion6WithANodeIsMadeByThisLibraryWhenTheExtensionThrows(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.0);

        $uuid = (new UuidV6Factory())->create(1, 5);

        $this->assertSame('1ee833b0-4afc-6000-8005-010000000001', $uuid->toString());
    }

    public function testVersion1WithADateTimeIsMadeByThisLibraryWhenTheExtensionThrows(): void
    {
        $dateTime = new DateTimeImmutable('2026-12-13 12:00:00.123456 UTC');

        $uuid = (new UuidV1Factory())->create(1, 5, $dateTime);

        $this->assertSame('b8f8f680-f6ec-11f1-8005-010000000001', $uuid->toString());
    }

    public function testVersion2IsMadeByThisLibraryWhenTheExtensionThrows(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.0);
        ReplacedFunctions::returns('random_int', 5);

        $uuid = (new UuidV2Factory(new StaticDce(501)))->create(DceDomain::Group, 1000, 1);

        $this->assertSame('000003e8-833b-21ee-8501-010000000001', $uuid->toString());
    }

    public function testANicIsAskedForItsAddressOnceWhenTheExtensionThrows(): void
    {
        $factories = [
            static fn (Nic $nic): UuidV1 => (new UuidV1Factory($nic))->create(),
            static fn (Nic $nic): UuidV1 => (new UuidV1Factory())->create($nic),
            static fn (Nic $nic): UuidV2 => (new UuidV2Factory(new StaticDce(501), $nic))->create(),
            static fn (Nic $nic): UuidV2 => (new UuidV2Factory(new StaticDce(501)))->create(node: $nic),
            static fn (Nic $nic): UuidV6 => (new UuidV6Factory($nic))->create(),
            static fn (Nic $nic): UuidV6 => (new UuidV6Factory())->create($nic),
        ];

        foreach ($factories as $create) {
            $nic = $this->mockery(Nic::class);
            $nic->expects('address')->once()->andReturn('010000000001');

            $this->assertSame('010000000001', $create($nic)->getNode());
        }
    }

    public function testARandomNodeIsTheNodeOfTheProcessWhenTheExtensionThrows(): void
    {
        $node = (new RandomNic())->address();

        $this->assertSame($node, (new UuidV1Factory())->create()->getNode());
        $this->assertSame($node, (new UuidV2Factory(new StaticDce(501)))->create()->getNode());
        $this->assertSame($node, (new UuidV6Factory())->create()->getNode());
    }

    public function testConversionsAreMadeByThisLibraryWhenTheExtensionThrows(): void
    {
        $bytes = "\x04\xaf\xc0\x00\x83\x3b\x11\xee\x80\x05\x01\x00\x00\x00\x00\x01";
        $string = '04afc000-833b-11ee-8005-010000000001';

        $this->assertSame($bytes, (new UuidV1($string))->toBytes());
        $this->assertSame($string, (new UuidV1($bytes))->toString());
        $this->assertTrue((new UuidV1($bytes))->equals($string));
        $this->assertSame(0, (new UuidV1($bytes))->compareTo($string));
    }

    public function testDateTimesAreReadByThisLibraryWhenTheExtensionThrows(): void
    {
        $version1 = new UuidV1("\x04\xaf\xc0\x00\x83\x3b\x11\xee\x80\x05\x01\x00\x00\x00\x00\x01");
        $version2 = new UuidV2("\x00\x00\x03\xe8\x83\x3b\x21\xee\x85\x01\x01\x00\x00\x00\x00\x01");
        $guid = new MicrosoftGuid('04afc000-833b-11ee-8005-010000000001');

        $this->assertSame('2023-11-14 22:13:20.000000 +00:00', $version1->getDateTime()->format('Y-m-d H:i:s.u P'));
        $this->assertSame('2023-11-14 22:13:12.137318 +00:00', $version2->getDateTime()->format('Y-m-d H:i:s.u P'));
        $this->assertSame('2023-11-14 22:13:20.000000 +00:00', $guid->getDateTime()->format('Y-m-d H:i:s.u P'));
    }
}
