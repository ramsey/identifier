<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Service\Dce;

use Closure;
use Exception;
use LogicException;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\SimpleCache\CacheException;
use Psr\SimpleCache\CacheInterface;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\MissingFunction;
use Ramsey\Identifier\Service\Dce\DceIdentifierNotFound;
use Ramsey\Identifier\Service\Dce\SystemDce;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use ReflectionClass;

use function implode;
use function sprintf;

class SystemDceTest extends TestCase
{
    private const string GROUP_NOT_FOUND = 'Unable to get a group identifier using the system DCE service; please '
        . 'provide a custom identifier or use a different DCE service class';

    private const string USER_NOT_FOUND = 'Unable to get a user identifier using the system DCE service; please '
        . 'provide a custom identifier or use a different DCE service class';

    /**
     * The commands that shell_exec() received, in order
     *
     * @var list<string>
     */
    private array $commands = [];

    /**
     * Clears the identifiers the class keeps for the process, and makes each
     * function that reads from the system throw, so that a test reads only
     * what it has set
     */
    #[Before]
    protected function isolateFromTheSystem(): void
    {
        $this->clearStoredIdentifiers();

        foreach (['php_uname', 'posix_getegid', 'posix_geteuid', 'shell_exec'] as $function) {
            ReplacedFunctions::throws($function, new LogicException(sprintf('Unexpected call to %s()', $function)));
        }
    }

    #[After]
    protected function clearStoredIdentifiers(): void
    {
        $class = new ReflectionClass(SystemDce::class);
        $class->setStaticPropertyValue('groupId', null);
        $class->setStaticPropertyValue('userId', null);
    }

    public function testOrgId(): void
    {
        $dce = new SystemDce(orgId: 4001);

        $this->assertSame(4001, $dce->orgId());
    }

    public function testOrgIdThrowsExceptionForMissingId(): void
    {
        $dce = new SystemDce();

        $this->expectException(DceIdentifierNotFound::class);
        $this->expectExceptionMessage(
            'To use the org identifier, you must set $orgId when instantiating ' . SystemDce::class,
        );

        $dce->orgId();
    }

    /**
     * @param int<0, 4294967295> $orgId
     */
    #[TestWith([0])]
    #[TestWith([0xffffffff])]
    public function testOrgIdAcceptsIdentifiersAtTheLimits(int $orgId): void
    {
        $this->assertSame($orgId, (new SystemDce(orgId: $orgId))->orgId());
    }

    public function testWhenOrgIdIsNegative(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The DCE org ID must be a positive 32-bit integer or null');

        /** @phpstan-ignore argument.type */
        new SystemDce(orgId: -1);
    }

    public function testWhenOrgIdIsOutOfBounds(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The DCE org ID must be a positive 32-bit integer or null');

        /** @phpstan-ignore argument.type */
        new SystemDce(orgId: 0x100000000);
    }

    public function testGroupIdFromCache(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63ba1027')->andReturn(5001);

        $dce = new SystemDce(cache: $cache);

        $this->assertSame(5001, $dce->groupId());

        // Assert subsequent calls do not attempt to fetch from cache.
        $this->assertSame(5001, $dce->groupId());
    }

    public function testGroupIdFromCacheSetsIdentifierOnCache(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::returns('posix_getegid', 1000);

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63ba1027')->andReturnNull();
        $cache->expects('set')->with('__ramsey_id_63ba1027', 1000)->andReturnTrue();

        $dce = new SystemDce(cache: $cache);

        $this->assertSame(1000, $dce->groupId());

        // Assert subsequent calls do not attempt to fetch from cache.
        $this->assertSame(1000, $dce->groupId());
    }

    public function testGroupIdFromCacheThrowsException(): void
    {
        $exception = new class extends Exception implements CacheException {
        };

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63ba1027')->andThrow($exception);

        $dce = new SystemDce(cache: $cache);

        try {
            $dce->groupId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $caught) {
            $this->assertSame(self::GROUP_NOT_FOUND, $caught->getMessage());
            $this->assertSame($exception, $caught->getPrevious());
        }
    }

    public function testGroupIdThrowsExceptionWhenIdentifierNotFound(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63ba1027')->andReturn(-1);

        $dce = new SystemDce(cache: $cache);

        try {
            $dce->groupId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $caught) {
            $this->assertSame(self::GROUP_NOT_FOUND, $caught->getMessage());
            $this->assertNull($caught->getPrevious());
        }
    }

    public function testGroupIdAcceptsZeroFromCache(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->allows('get')->andReturn(0);

        $this->assertSame(0, (new SystemDce(cache: $cache))->groupId());
    }

    #[TestWith(['Linux', 1000])]
    #[TestWith(['Darwin', 501])]
    #[TestWith(['FreeBSD', 1001])]
    #[TestWith(['SunOS', 100])]
    #[TestWith(['Linux', 0])]
    #[TestWith(['Linux', 4294967295])]
    public function testGroupIdIsReadWithThePosixFunction(string $system, int $id): void
    {
        $this->useSystem($system);
        ReplacedFunctions::returns('posix_getegid', $id);

        $dce = new SystemDce();

        $this->assertSame($id, $dce->groupId());

        // No command is run when the function exists.
        $this->assertSame([], $this->commands);
    }

    public function testGroupIdIsKeptForEveryObjectOfTheProcess(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::returns('posix_getegid', 1000, 2000);

        $this->assertSame(1000, (new SystemDce())->groupId());
        $this->assertSame(1000, (new SystemDce())->groupId());
    }

    #[TestWith(['42', 42])]
    #[TestWith(["42\n", 42])]
    #[TestWith([" 42\r\n", 42])]
    #[TestWith(['0', 0])]
    #[TestWith(['4294967295', 4294967295])]
    public function testGroupIdPosix(string $output, int $expected): void
    {
        $this->useSystem('SunOS');
        ReplacedFunctions::remove('posix_getegid');
        $this->useCommandOutput($output);

        $dce = new SystemDce();

        $this->assertSame($expected, $dce->groupId());
        $this->assertSame(['id -g 2>&1'], $this->commands);
    }

    #[TestWith([''])]
    #[TestWith([" \n"])]
    #[TestWith([null])]
    #[TestWith([false])]
    public function testGroupIdNotFoundPosix(string | false | null $output): void
    {
        $this->useSystem('SunOS');
        ReplacedFunctions::remove('posix_getegid');
        $this->useCommandOutput($output);

        $dce = new SystemDce();

        try {
            $dce->groupId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $caught) {
            $this->assertSame(self::GROUP_NOT_FOUND, $caught->getMessage());
            $this->assertNull($caught->getPrevious());
        }

        $this->assertSame(['id -g 2>&1'], $this->commands);
    }

    #[TestWith(['Linux'])]
    #[TestWith(['SunOS'])]
    public function testGroupIdThrowsExceptionWhenAFunctionIsNotAvailable(string $system): void
    {
        $this->useSystem($system);
        ReplacedFunctions::remove('posix_getegid');
        ReplacedFunctions::remove('shell_exec');

        $this->assertNotFoundForAMissingFunction(
            self::GROUP_NOT_FOUND,
            static fn (): int => (new SystemDce())->groupId(),
        );
    }

    public function testGroupIdOnWindowsThrowsExceptionWhenShellExecIsNotAvailable(): void
    {
        // The posix function exists, to show that it is not used on Windows.
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('posix_getegid', 1000);
        ReplacedFunctions::remove('shell_exec');

        $this->assertNotFoundForAMissingFunction(
            self::GROUP_NOT_FOUND,
            static fn (): int => (new SystemDce())->groupId(),
        );
    }

    #[TestWith(['posix_getegid', 42])]
    #[TestWith(['shell_exec', '42'])]
    public function testGroupIdLooksForEachFunctionOnceForEachObject(string $function, int | string $result): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::remove('posix_getegid');
        ReplacedFunctions::remove('shell_exec');

        $dce = new SystemDce();

        // The function is there again, but the object was made without it.
        ReplacedFunctions::returns($function, $result);

        try {
            $dce->groupId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $exception) {
            $this->assertInstanceOf(MissingFunction::class, $exception->getPrevious());
        }

        $this->assertSame(42, (new SystemDce())->groupId());
    }

    #[DataProvider('provideWindowsGroupValues')]
    public function testGroupIdWindows(string $whoamiResponse, ?int $expectedId = null): void
    {
        // The posix function throws if it is called, as isolateFromTheSystem()
        // set it.
        $this->useSystem('Windows NT');
        $this->useCommandOutput($whoamiResponse);

        $dce = new SystemDce();

        if ($expectedId === null) {
            try {
                $dce->groupId();
                $this->fail('Expected ' . DceIdentifierNotFound::class);
            } catch (DceIdentifierNotFound $caught) {
                $this->assertSame(self::GROUP_NOT_FOUND, $caught->getMessage());
                $this->assertNull($caught->getPrevious());
            }
        } else {
            $this->assertSame($expectedId, $dce->groupId());
        }

        $this->assertSame(['whoami /groups /fo csv /nh 2>&1'], $this->commands);
    }

    #[TestWith([null])]
    #[TestWith([false])]
    public function testGroupIdWindowsNotFoundWhenTheCommandReturnsNoOutput(?false $output): void
    {
        $this->useSystem('Windows NT');
        $this->useCommandOutput($output);

        $this->expectException(DceIdentifierNotFound::class);
        $this->expectExceptionMessage(self::GROUP_NOT_FOUND);

        (new SystemDce())->groupId();
    }

    /**
     * @return array<string, array{whoamiResponse: string, expectedId: int | null}>
     */
    public static function provideWindowsGroupValues(): array
    {
        $attributes = '"Mandatory group, Enabled by default, Enabled group"';
        $domain = 'S-1-5-21-3102628041-531311518-2056980507';

        $everyone = '"Everyone","Well-known group","S-1-1-0",' . $attributes;
        $administrators = '"BUILTIN\Administrators","Alias","S-1-5-32-544",' . $attributes;
        $users = '"BUILTIN\Users","Alias","S-1-5-32-545",' . $attributes;
        $sshUsers = '"BUILTIN\OpenSSH Users","Alias","S-1-5-32-585",' . $attributes;
        $network = '"NT AUTHORITY\NETWORK","Well-known group","S-1-5-2",' . $attributes;
        $authenticated = '"NT AUTHORITY\Authenticated Users","Well-known group","S-1-5-11",' . $attributes;
        $ntlm = '"NT AUTHORITY\NTLM Authentication","Well-known group","S-1-5-64-10",' . $attributes;
        $domainAdmins = '"EXAMPLE\Domain Admins","Group","' . $domain . '-512",' . $attributes;
        $domainUsers = '"EXAMPLE\Domain Users","Group","' . $domain . '-513",' . $attributes;
        $schemaAdmins = '"EXAMPLE\Schema Admins","Group","' . $domain . '-518",' . $attributes;
        $label = '"Mandatory Label\Medium Mandatory Level","Label","S-1-16-8192",""';

        $response = static fn (string ...$rows): string => implode("\r\n", $rows) . "\r\n";

        return [
            'a local administrator' => [
                'whoamiResponse' => $response($everyone, $administrators, $users, $network, $authenticated, $label),
                'expectedId' => 544,
            ],
            'a local user who is not an administrator' => [
                'whoamiResponse' => $response($everyone, $users, $sshUsers, $network, $authenticated, $ntlm, $label),
                'expectedId' => 545,
            ],
            'the same groups in another order' => [
                'whoamiResponse' => $response($everyone, $sshUsers, $users, $network, $authenticated, $ntlm, $label),
                'expectedId' => 545,
            ],
            'an administrator of a domain' => [
                'whoamiResponse' => $response(
                    $everyone,
                    $administrators,
                    $users,
                    $network,
                    $domainAdmins,
                    $schemaAdmins,
                    $label,
                ),
                'expectedId' => 544,
            ],
            'a lower domain RID before a built-in group' => [
                'whoamiResponse' => $response($everyone, $domainAdmins, $users, $label),
                'expectedId' => 545,
            ],
            'groups of a domain only' => [
                'whoamiResponse' => $response($everyone, $schemaAdmins, $domainUsers, $network, $label),
                'expectedId' => 513,
            ],
            'lines that end with a line feed only' => [
                'whoamiResponse' => $everyone . "\n" . $users . "\n",
                'expectedId' => 545,
            ],
            'one row with no line ending' => [
                'whoamiResponse' => $users,
                'expectedId' => 545,
            ],
            'group names in another language' => [
                'whoamiResponse' => $response(
                    '"Jeder","Bekannte Gruppe","S-1-1-0",' . $attributes,
                    '"VORDEFINIERT\Benutzer","Alias","S-1-5-32-545",' . $attributes,
                ),
                'expectedId' => 545,
            ],
            'a group name with a comma and a quotation mark' => [
                'whoamiResponse' => $response(
                    '"EXAMPLE\Sales, ""East""","Group","' . $domain . '-1105",' . $attributes,
                ),
                'expectedId' => 1105,
            ],
            'a byte that is a line break in some encodings, in a name with a comma' => [
                'whoamiResponse' => $response(
                    '"EXAMPLE\Ventes ' . "\x85" . ' Paris, Est","Group","' . $domain . '-1105",' . $attributes,
                ),
                'expectedId' => 1105,
            ],
            'the highest RID that fits in 32 bits' => [
                'whoamiResponse' => $response('"BUILTIN\Example","Alias","S-1-5-32-4294967295",' . $attributes),
                'expectedId' => 4294967295,
            ],
            'an RID of zero' => [
                'whoamiResponse' => $response('"BUILTIN\Example","Alias","S-1-5-32-0",' . $attributes),
                'expectedId' => 0,
            ],
            'an RID too large for 32 bits beside one that fits' => [
                'whoamiResponse' => $response(
                    '"BUILTIN\Example","Alias","S-1-5-32-4294967296",' . $attributes,
                    $sshUsers,
                ),
                'expectedId' => 585,
            ],

            // These should all fail with an exception:
            'empty output' => ['whoamiResponse' => '', 'expectedId' => null],
            'blank lines' => ['whoamiResponse' => "\r\n\r\n", 'expectedId' => null],
            'the text of an error' => [
                'whoamiResponse' => "'whoami' is not recognized as an internal or external command,\r\n"
                    . "operable program or batch file.\r\n",
                'expectedId' => null,
            ],
            'no built-in, machine, or domain group' => [
                'whoamiResponse' => $response($everyone, $network, $authenticated, $ntlm, $label),
                'expectedId' => null,
            ],
            'a row with too few fields' => [
                'whoamiResponse' => $response('"BUILTIN\Users","Alias"'),
                'expectedId' => null,
            ],
            'an SID in the first field' => [
                'whoamiResponse' => $response('"S-1-5-32-545","Alias","BUILTIN\Users",' . $attributes),
                'expectedId' => null,
            ],
            'an RID too large for 32 bits' => [
                'whoamiResponse' => $response('"BUILTIN\Example","Alias","S-1-5-32-4294967296",' . $attributes),
                'expectedId' => null,
            ],
            'an RID of eleven digits' => [
                'whoamiResponse' => $response('"BUILTIN\Example","Alias","S-1-5-32-10000000000",' . $attributes),
                'expectedId' => null,
            ],
            'a built-in RID with a leading zero' => [
                'whoamiResponse' => $response('"BUILTIN\Users","Alias","S-1-5-32-0545",' . $attributes),
                'expectedId' => null,
            ],
            'a machine RID with a leading zero' => [
                'whoamiResponse' => $response('"EXAMPLE\Group","Group","S-1-5-21-1-2-3-0513",' . $attributes),
                'expectedId' => null,
            ],
            'a machine SID with a leading zero in an earlier part' => [
                'whoamiResponse' => $response('"EXAMPLE\Group","Group","S-1-5-21-1-02-3-513",' . $attributes),
                'expectedId' => null,
            ],
            'a machine SID with parts of zero' => [
                'whoamiResponse' => $response('"EXAMPLE\Group","Group","S-1-5-21-0-0-0-513",' . $attributes),
                'expectedId' => 513,
            ],
            'an RID that is not a number' => [
                'whoamiResponse' => $response('"BUILTIN\Example","Alias","S-1-5-32-54x",' . $attributes),
                'expectedId' => null,
            ],
            'a machine SID with too few parts' => [
                'whoamiResponse' => $response('"EXAMPLE\Group","Group","S-1-5-21-1-2-513",' . $attributes),
                'expectedId' => null,
            ],
            'a machine SID with too many parts' => [
                'whoamiResponse' => $response('"EXAMPLE\Group","Group","S-1-5-21-1-2-3-4-513",' . $attributes),
                'expectedId' => null,
            ],
            'a built-in SID with an extra part' => [
                'whoamiResponse' => $response('"BUILTIN\Example","Alias","S-1-5-32-545-1",' . $attributes),
                'expectedId' => null,
            ],
            'a service SID' => [
                'whoamiResponse' => $response(
                    '"NT SERVICE\Example","Well-known group","S-1-5-80-19088743-1985229328-4294967295-1324",'
                    . $attributes,
                ),
                'expectedId' => null,
            ],
            'an SID with text after it' => [
                'whoamiResponse' => $response('"BUILTIN\Users","Alias","S-1-5-32-545 ",' . $attributes),
                'expectedId' => null,
            ],
            'an SID with text before it' => [
                'whoamiResponse' => $response('"BUILTIN\Users","Alias","XS-1-5-32-545",' . $attributes),
                'expectedId' => null,
            ],
        ];
    }

    public function testUserIdFromCache(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63e41035')->andReturn(6001);

        $dce = new SystemDce(cache: $cache);

        $this->assertSame(6001, $dce->userId());

        // Assert subsequent calls do not attempt to fetch from cache.
        $this->assertSame(6001, $dce->userId());
    }

    public function testUserIdFromCacheSetsIdentifierOnCache(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::returns('posix_geteuid', 1000);

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63e41035')->andReturnNull();
        $cache->expects('set')->with('__ramsey_id_63e41035', 1000)->andReturnTrue();

        $dce = new SystemDce(cache: $cache);

        $this->assertSame(1000, $dce->userId());

        // Assert subsequent calls do not attempt to fetch from cache.
        $this->assertSame(1000, $dce->userId());
    }

    public function testUserIdFromCacheThrowsException(): void
    {
        $exception = new class extends Exception implements CacheException {
        };

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63e41035')->andThrow($exception);

        $dce = new SystemDce(cache: $cache);

        try {
            $dce->userId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $caught) {
            $this->assertSame(self::USER_NOT_FOUND, $caught->getMessage());
            $this->assertSame($exception, $caught->getPrevious());
        }
    }

    public function testUserIdThrowsExceptionWhenIdentifierNotFound(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_63e41035')->andReturn(-1);

        $dce = new SystemDce(cache: $cache);

        try {
            $dce->userId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $caught) {
            $this->assertSame(self::USER_NOT_FOUND, $caught->getMessage());
            $this->assertNull($caught->getPrevious());
        }
    }

    public function testUserIdAcceptsZeroFromCache(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->allows('get')->andReturn(0);

        $this->assertSame(0, (new SystemDce(cache: $cache))->userId());
    }

    #[TestWith(['Linux', 1000])]
    #[TestWith(['Darwin', 501])]
    #[TestWith(['FreeBSD', 1001])]
    #[TestWith(['SunOS', 100])]
    #[TestWith(['Linux', 0])]
    #[TestWith(['Linux', 4294967295])]
    public function testUserIdIsReadWithThePosixFunction(string $system, int $id): void
    {
        $this->useSystem($system);
        ReplacedFunctions::returns('posix_geteuid', $id);

        $dce = new SystemDce();

        $this->assertSame($id, $dce->userId());

        // No command is run when the function exists.
        $this->assertSame([], $this->commands);
    }

    public function testUserIdIsKeptForEveryObjectOfTheProcess(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::returns('posix_geteuid', 1000, 2000);

        $this->assertSame(1000, (new SystemDce())->userId());
        $this->assertSame(1000, (new SystemDce())->userId());
    }

    #[TestWith(['42', 42])]
    #[TestWith(["42\n", 42])]
    #[TestWith([" 42\r\n", 42])]
    #[TestWith(['0', 0])]
    #[TestWith(['4294967295', 4294967295])]
    public function testUserIdPosix(string $output, int $expected): void
    {
        $this->useSystem('SunOS');
        ReplacedFunctions::remove('posix_geteuid');
        $this->useCommandOutput($output);

        $dce = new SystemDce();

        $this->assertSame($expected, $dce->userId());
        $this->assertSame(['id -u 2>&1'], $this->commands);
    }

    #[TestWith([''])]
    #[TestWith([" \n"])]
    #[TestWith([null])]
    #[TestWith([false])]
    public function testUserIdNotFoundPosix(string | false | null $output): void
    {
        $this->useSystem('SunOS');
        ReplacedFunctions::remove('posix_geteuid');
        $this->useCommandOutput($output);

        $dce = new SystemDce();

        try {
            $dce->userId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $caught) {
            $this->assertSame(self::USER_NOT_FOUND, $caught->getMessage());
            $this->assertNull($caught->getPrevious());
        }

        $this->assertSame(['id -u 2>&1'], $this->commands);
    }

    #[TestWith(['Linux'])]
    #[TestWith(['SunOS'])]
    public function testUserIdThrowsExceptionWhenAFunctionIsNotAvailable(string $system): void
    {
        $this->useSystem($system);
        ReplacedFunctions::remove('posix_geteuid');
        ReplacedFunctions::remove('shell_exec');

        $this->assertNotFoundForAMissingFunction(
            self::USER_NOT_FOUND,
            static fn (): int => (new SystemDce())->userId(),
        );
    }

    public function testUserIdOnWindowsThrowsExceptionWhenShellExecIsNotAvailable(): void
    {
        // The posix function exists, to show that it is not used on Windows.
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('posix_geteuid', 1000);
        ReplacedFunctions::remove('shell_exec');

        $this->assertNotFoundForAMissingFunction(
            self::USER_NOT_FOUND,
            static fn (): int => (new SystemDce())->userId(),
        );
    }

    #[TestWith(['posix_geteuid', 42])]
    #[TestWith(['shell_exec', '42'])]
    public function testUserIdLooksForEachFunctionOnceForEachObject(string $function, int | string $result): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::remove('posix_geteuid');
        ReplacedFunctions::remove('shell_exec');

        $dce = new SystemDce();

        // The function is there again, but the object was made without it.
        ReplacedFunctions::returns($function, $result);

        try {
            $dce->userId();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $exception) {
            $this->assertInstanceOf(MissingFunction::class, $exception->getPrevious());
        }

        $this->assertSame(42, (new SystemDce())->userId());
    }

    #[DataProvider('provideWindowsUserValues')]
    public function testUserIdWindows(string $whoamiResponse, ?int $expectedId = null): void
    {
        // The posix function throws if it is called, as isolateFromTheSystem()
        // set it.
        $this->useSystem('Windows NT');
        $this->useCommandOutput($whoamiResponse);

        $dce = new SystemDce();

        if ($expectedId === null) {
            try {
                $dce->userId();
                $this->fail('Expected ' . DceIdentifierNotFound::class);
            } catch (DceIdentifierNotFound $caught) {
                $this->assertSame(self::USER_NOT_FOUND, $caught->getMessage());
                $this->assertNull($caught->getPrevious());
            }
        } else {
            $this->assertSame($expectedId, $dce->userId());
        }

        $this->assertSame(['whoami /user /fo csv /nh 2>&1'], $this->commands);
    }

    #[TestWith([null])]
    #[TestWith([false])]
    public function testUserIdWindowsNotFoundWhenTheCommandReturnsNoOutput(?false $output): void
    {
        $this->useSystem('Windows NT');
        $this->useCommandOutput($output);

        $this->expectException(DceIdentifierNotFound::class);
        $this->expectExceptionMessage(self::USER_NOT_FOUND);

        (new SystemDce())->userId();
    }

    /**
     * @return list<array{whoamiResponse: string, expectedId?: int}>
     */
    public static function provideWindowsUserValues(): array
    {
        return [
            [
                'whoamiResponse' => '"Melilot Sackville","S-1-5-21-7375663-6890924511-1272660413-2944159"',
                'expectedId' => 2944159,
            ],
            [
                'whoamiResponse' => '"Brutus Sandheaver","S-1-3-12-1234525106-3567804255-30012867-1437"',
                'expectedId' => 1437,
            ],
            [
                'whoamiResponse' => '"Cora Rumble","S-345"',
                'expectedId' => 345,
            ],

            // These should all fail with an exception:
            ['whoamiResponse' => ''],
            ['whoamiResponse' => '"Cora Rumble","345"'],
        ];
    }

    public function testGroupIdAndUserIdAreReadSeparately(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::returns('posix_getegid', 20);
        ReplacedFunctions::returns('posix_geteuid', 501);

        $dce = new SystemDce();

        $this->assertSame(501, $dce->userId());
        $this->assertSame(20, $dce->groupId());
    }

    /**
     * Makes php_uname() return the name for the operating system
     */
    private function useSystem(string $name): void
    {
        ReplacedFunctions::returns('php_uname', $name);
    }

    /**
     * Makes shell_exec() return the output for every command, and records
     * each command it receives
     */
    private function useCommandOutput(string | false | null $output): void
    {
        ReplacedFunctions::replace('shell_exec', function (string $command) use ($output): string | false | null {
            $this->commands[] = $command;

            return $output;
        });
    }

    /**
     * Asserts that the call throws DceIdentifierNotFound with the message, and
     * that the previous exception says shell_exec() is not available
     *
     * @param Closure(): int $call
     */
    private function assertNotFoundForAMissingFunction(string $message, Closure $call): void
    {
        try {
            $call();
            $this->fail('Expected ' . DceIdentifierNotFound::class);
        } catch (DceIdentifierNotFound $caught) {
            $previous = $caught->getPrevious();

            $this->assertSame($message, $caught->getMessage());
            $this->assertInstanceOf(MissingFunction::class, $previous);
            $this->assertSame('shell_exec() is not available on this system', $previous->getMessage());
        }
    }
}
