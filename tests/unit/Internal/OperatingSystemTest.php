<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Internal\OperatingSystem;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;

use const PHP_OS_FAMILY;

class OperatingSystemTest extends TestCase
{
    #[TestWith(['Windows NT', 'Windows'])]
    #[TestWith(['Windows', 'Windows'])]
    #[TestWith(['Windows NT EXAMPLE 10.0 build 26100 (Windows Server 2025) AMD64', 'Windows'])]
    #[TestWith(['Darwin', 'Darwin'])]
    #[TestWith(['Darwin host.example 25.0.0 Darwin Kernel Version 25.0.0 arm64', 'Darwin'])]
    #[TestWith(['Linux', 'Linux'])]
    #[TestWith(['Linux host 6.12 #1 SMP x86_64', 'Linux'])]
    #[TestWith(['AIX', 'AIX'])]
    #[TestWith(['AIX host 3 7 000000000000', 'AIX'])]
    #[TestWith(['FreeBSD', 'BSD'])]
    #[TestWith(['FreeBSD host.example 15.1-RELEASE FreeBSD 15.1-RELEASE amd64', 'BSD'])]
    #[TestWith(['OpenBSD', 'BSD'])]
    #[TestWith(['OpenBSD host.example 7.8 GENERIC.MP#1 amd64', 'BSD'])]
    #[TestWith(['NetBSD', 'BSD'])]
    #[TestWith(['NetBSD host.example 10.1 NetBSD 10.1 (GENERIC) amd64', 'BSD'])]
    #[TestWith(['DragonFly', 'BSD'])]
    #[TestWith(['DragonFly host.example 6.4-RELEASE DragonFly v6.4.2-RELEASE x86_64', 'BSD'])]
    #[TestWith(['SunOS', 'Solaris'])]
    #[TestWith(['SunOS host.example 5.11 illumos-0123456789 i86pc', 'Solaris'])]
    public function testFamilyIsFoundFromHowTheNameBegins(string $name, string $expected): void
    {
        ReplacedFunctions::returns('php_uname', $name);

        $this->assertSame($expected, OperatingSystem::family());
    }

    #[TestWith([''])]
    #[TestWith(['GNU/Linux'])]
    #[TestWith(['GNU/kFreeBSD'])]
    #[TestWith(['Microsoft Windows'])]
    #[TestWith(['XDarwin'])]
    #[TestWith([' Linux'])]
    #[TestWith(['kOpenBSD'])]
    #[TestWith(['xNetBSD'])]
    #[TestWith(['A DragonFly'])]
    #[TestWith(['xSunOS'])]
    #[TestWith(['xAIX'])]
    #[TestWith(['linux'])]
    #[TestWith(['LINUX'])]
    #[TestWith(['windows NT'])]
    #[TestWith(['WINDOWS NT'])]
    #[TestWith(['darwin'])]
    #[TestWith(['freebsd'])]
    #[TestWith(['openbsd'])]
    #[TestWith(['netbsd'])]
    #[TestWith(['Dragonfly'])]
    #[TestWith(['sunos'])]
    #[TestWith(['aix'])]
    #[TestWith(['BSD'])]
    #[TestWith(['Solaris'])]
    #[TestWith(['Linu'])]
    #[TestWith(['Haiku'])]
    public function testFamilyIsUnknownForAnyOtherName(string $name): void
    {
        ReplacedFunctions::returns('php_uname', $name);

        $this->assertSame('Unknown', OperatingSystem::family());
    }

    public function testFamilyReadsTheNameOfTheSystemOnly(): void
    {
        $modes = [];
        ReplacedFunctions::replace('php_uname', static function (string $mode) use (&$modes): string {
            $modes[] = $mode;

            return 'Linux';
        });

        $this->assertSame('Linux', OperatingSystem::family());
        $this->assertSame(['s'], $modes);
    }

    public function testFamilyIsTheConstantWhenPhpUnameIsNotAvailable(): void
    {
        ReplacedFunctions::remove('php_uname');

        $this->assertSame(PHP_OS_FAMILY, OperatingSystem::family());
    }

    public function testFamilyIsFoundForTheSystemTheTestsRunOn(): void
    {
        $this->assertSame(PHP_OS_FAMILY, OperatingSystem::family());
    }
}
