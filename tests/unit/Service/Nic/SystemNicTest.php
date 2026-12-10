<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Service\Nic;

use Exception;
use LogicException;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\SimpleCache\CacheException;
use Psr\SimpleCache\CacheInterface;
use Ramsey\Identifier\Service\Nic\MacAddressNotFound;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Service\Nic\SystemNic;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use ReflectionClass;

use function array_keys;
use function sprintf;

use const GLOB_NOSORT;

class SystemNicTest extends TestCase
{
    private const string NETSTAT_LINE = "enp3s0    Link encap:Ethernet  HWaddr fe:dc:ba:98:76:54\n";

    /**
     * The address a RandomNic generates from RANDOM_NUMBER
     */
    private const string RANDOM_ADDRESS = '133456789abc';

    private const int RANDOM_NUMBER = 0x123456789abc;

    /**
     * The commands that shell_exec() received, in order
     *
     * @var list<string>
     */
    private array $commands = [];

    /**
     * The arguments that glob() received, in order
     *
     * @var list<array{string, int}>
     */
    private array $globCalls = [];

    /**
     * The paths that is_readable() received, in order
     *
     * @var list<string>
     */
    private array $readableCalls = [];

    /**
     * The paths that file_get_contents() received, in order
     *
     * @var list<string>
     */
    private array $readCalls = [];

    /**
     * Clears the addresses the classes keep for the process, and makes each
     * function that reads from the system throw, so that a test reads only
     * what it has set
     */
    #[Before]
    protected function isolateFromTheSystem(): void
    {
        $this->clearStoredAddresses();

        foreach (['file_get_contents', 'glob', 'is_readable', 'net_get_interfaces', 'shell_exec'] as $function) {
            ReplacedFunctions::throws($function, new LogicException(sprintf('Unexpected call to %s()', $function)));
        }

        ReplacedFunctions::returns('random_int', self::RANDOM_NUMBER);
    }

    #[After]
    protected function clearStoredAddresses(): void
    {
        (new ReflectionClass(SystemNic::class))->setStaticPropertyValue('address', null);
        (new ReflectionClass(RandomNic::class))->setStaticPropertyValue('address', null);
    }

    public function testAddressFoundInCache(): void
    {
        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_34f20f6f')->andReturn('aabbccddeeff');

        $nic = new SystemNic($cache);

        $this->assertSame('aabbccddeeff', $nic->address());

        // This second assertion tests that the cache is not accessed again.
        $this->assertSame('aabbccddeeff', $nic->address());
    }

    public function testAddressStoredInCache(): void
    {
        $this->useSystem('Darwin');
        $this->useCommandOutput('ether ec:35:86:38:c8:c2');

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_34f20f6f')->andReturnNull();
        $cache->expects('set')->with('__ramsey_id_34f20f6f', 'ec358638c8c2')->andReturnTrue();

        $nic = new SystemNic($cache);

        $this->assertSame('ec358638c8c2', $nic->address());

        // This second assertion tests that the cache get() and set() methods
        // are not called again, and that we still get the same address.
        $this->assertSame('ec358638c8c2', $nic->address());
        $this->assertSame(['ifconfig 2>&1'], $this->commands);
    }

    public function testAddressIsKeptForEveryObjectOfTheProcess(): void
    {
        $this->useSystem('Darwin');
        $this->useCommandOutput('ether ec:35:86:38:c8:c2');

        $this->assertSame('ec358638c8c2', (new SystemNic())->address());
        $this->assertSame('ec358638c8c2', (new SystemNic())->address());
        $this->assertSame(['ifconfig 2>&1'], $this->commands);
    }

    public function testAddressOnWindows(): void
    {
        $ipconfig = <<<'IPCONFIG'
            Windows IP Configuration
               Host Name . . . . . . . . . . . . : MSEDGEWIN10
               Primary Dns Suffix  . . . . . . . :
               Node Type . . . . . . . . . . . . : Hybrid
               IP Routing Enabled. . . . . . . . : No
               Some Address for Testing Purposes : 00-00-00-00-00-00
               WINS Proxy Enabled. . . . . . . . : No
               DNS Suffix Search List. . . . . . : network.lan
            Ethernet adapter Ethernet:
               Connection-specific DNS Suffix  . : network.lan
               Description . . . . . . . . . . . : Intel(R) PRO/1000 MT Desktop Adapter
               Physical Address. . . . . . . . . : 08-00-27-B8-42-C6
               DHCP Enabled. . . . . . . . . . . : Yes
               Autoconfiguration Enabled . . . . : Yes
               Link-local IPv6 Address . . . . . : fe80::606a:ae33:7ce1:b5e9%3(Preferred)
               IPv4 Address. . . . . . . . . . . : 10.0.2.15(Preferred)
               Subnet Mask . . . . . . . . . . . : 255.255.255.0
               Lease Obtained. . . . . . . . . . : Tuesday, January 30, 2018 11:25:31 PM
               Lease Expires . . . . . . . . . . : Wednesday, January 31, 2018 11:25:27 PM
               Default Gateway . . . . . . . . . : 10.0.2.2
               DHCP Server . . . . . . . . . . . : 10.0.2.2
               DHCPv6 IAID . . . . . . . . . . . : 34078759
               DHCPv6 Client DUID. . . . . . . . : 00-01-00-01-21-40-72-3F-08-00-27-B8-42-C6
               DNS Servers . . . . . . . . . . . : 10.0.2.3
               NetBIOS over Tcpip. . . . . . . . : Enabled
            Tunnel adapter isatap.network.lan:
               Media State . . . . . . . . . . . : Media disconnected
               Connection-specific DNS Suffix  . : network.lan
               Description . . . . . . . . . . . : Microsoft ISATAP Adapter
               Physical Address. . . . . . . . . : 00-00-00-00-00-00-00-E0
               DHCP Enabled. . . . . . . . . . . : No
               Autoconfiguration Enabled . . . . : Yes
            IPCONFIG;

        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', []);
        $this->useCommandOutput($ipconfig);

        $nic = new SystemNic();

        $this->assertSame('080027B842C6', $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame('080027B842C6', $nic->address());
        $this->assertSame(['ipconfig /all 2>&1'], $this->commands);
    }

    public function testAddressOnWindowsServer2025(): void
    {
        $ipconfig = <<<'IPCONFIG'

            Windows IP Configuration

               Host Name . . . . . . . . . . . . : EXAMPLE
               Primary Dns Suffix  . . . . . . . : example.test
               Node Type . . . . . . . . . . . . : Hybrid
               IP Routing Enabled. . . . . . . . : No
               WINS Proxy Enabled. . . . . . . . : No
               DNS Suffix Search List. . . . . . : example.test

            Ethernet adapter Ethernet 2:

               Connection-specific DNS Suffix  . : example.test
               Description . . . . . . . . . . . : Amazon Elastic Network Adapter #2
               Physical Address. . . . . . . . . : 0A-FF-FC-71-A4-DD
               DHCP Enabled. . . . . . . . . . . : Yes
               Autoconfiguration Enabled . . . . : Yes
               Link-local IPv6 Address . . . . . : fe80::89ad:6177:3a02:6d35%6(Preferred)
               IPv4 Address. . . . . . . . . . . : 172.31.32.147(Preferred)
               Subnet Mask . . . . . . . . . . . : 255.255.240.0
               Default Gateway . . . . . . . . . : 172.31.32.1
               DHCP Server . . . . . . . . . . . : 172.31.32.1
               DHCPv6 IAID . . . . . . . . . . . : 118161404
               DHCPv6 Client DUID. . . . . . . . : 00-01-00-01-32-96-5C-C8-0A-FF-D7-85-4C-0B
               DNS Servers . . . . . . . . . . . : ::1
                                                   127.0.0.1
               NetBIOS over Tcpip. . . . . . . . : Enabled
            IPCONFIG;

        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', []);
        $this->useCommandOutput($ipconfig);

        $this->assertSame('0AFFFC71A4DD', (new SystemNic())->address());
        $this->assertSame(['ipconfig /all 2>&1'], $this->commands);
    }

    public function testAddressIsNotTakenFromALongerValueThatComesFirst(): void
    {
        $ipconfig = <<<'IPCONFIG'
            PPP adapter Example:
               Description . . . . . . . . . . . : Example
               Physical Address. . . . . . . . . :
               DHCPv6 Client DUID. . . . . . . . : 00-01-00-01-32-96-5C-C8-0A-FF-D7-85-4C-0B
            Tunnel adapter Example:
               Physical Address. . . . . . . . . : 00-00-00-00-00-00-00-E0
            Ethernet adapter Ethernet:
               Physical Address. . . . . . . . . : 08-00-27-B8-42-C6
            IPCONFIG;

        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', []);
        $this->useCommandOutput($ipconfig);

        $this->assertSame('080027B842C6', (new SystemNic())->address());
    }

    #[TestWith(['DHCPv6 Client DUID. . . . . . . . : 00-01-00-01-32-96-5C-C8-0A-FF-D7-85-4C-0B'])]
    #[TestWith(['00-01-00-01-32-96-5C'])]
    #[TestWith(['infiniband 80:00:02:08:fe:80:00:00:00:00:00:00:00:02:c9:03:00:1e:f4:21'])]
    #[TestWith(['08:00:27:b8:42:c6:01'])]
    #[TestWith(['01:08:00:27:b8:42:c6'])]
    #[TestWith(['08-00-27-B8-42-C6:01'])]
    #[TestWith(['08:00:27:b8:42:c6-01'])]
    #[TestWith(['108-00-27-B8-42-C6'])]
    #[TestWith(['08-00-27-B8-42-C61'])]
    #[TestWith(['08-00-27:B8-42-C6'])]
    #[TestWith(['08-00-27-B8-42'])]
    #[TestWith(['00-00-00-00-00-00'])]
    #[TestWith(['00:00:00:00:00:00'])]
    #[TestWith([''])]
    public function testAddressUsesRandomNicWhenTheOnlyCandidateIsNotAnAddress(string $output): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', []);
        $this->useCommandOutput($output);

        $this->assertSame(self::RANDOM_ADDRESS, (new SystemNic())->address());
        $this->assertSame(['ipconfig /all 2>&1'], $this->commands);
    }

    #[TestWith(['08-00-27-B8-42-C6', '080027B842C6'])]
    #[TestWith(['08:00:27:b8:42:c6', '080027b842c6'])]
    #[TestWith(["08-00-27-B8-42-C6\r\n", '080027B842C6'])]
    #[TestWith(['ether 08:00:27:b8:42:c6', '080027b842c6'])]
    #[TestWith(['08:00:27:b8:42:c6 ether', '080027b842c6'])]
    #[TestWith(['(08-00-27-B8-42-C6)', '080027B842C6'])]
    #[TestWith(['Physical Address. . . . . . . . . : 00-00-00-00-00-00 08-00-27-B8-42-C6', '080027B842C6'])]
    #[TestWith(['00:00:00:00:00:00 08:00:27:b8:42:c6 0a:ff:fc:71:a4:dd', '080027b842c6'])]
    public function testAddressIsFoundAtTheEdgesOfTheOutput(string $output, string $expected): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', []);
        $this->useCommandOutput($output);

        $this->assertSame($expected, (new SystemNic())->address());
    }

    public function testAddressOnWindowsIsReadFromTheNetworkInterfaces(): void
    {
        $this->useSystem('Windows NT');
        $this->useCommandOutput('Physical Address. . . . . . . . . : 0A-FF-FC-71-A4-DD');
        ReplacedFunctions::returns('net_get_interfaces', [
            'Ethernet' => [
                'description' => 'Example Network Adapter',
                'mac' => '08-00-27-B8-42-C6',
                'mtu' => 1500,
                'unicast' => [['flags' => 1, 'family' => 2, 'address' => '192.0.2.15', 'netmask' => '255.255.255.0']],
                'up' => true,
            ],
            'Ethernet 2' => [
                'description' => 'Example Network Adapter #2',
                'mac' => '0A-FF-FC-71-A4-DD',
                'mtu' => 1500,
                'up' => true,
            ],
        ]);

        $nic = new SystemNic();

        $this->assertSame('080027B842C6', $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame('080027B842C6', $nic->address());

        // No command is run when the function finds an address.
        $this->assertSame([], $this->commands);
    }

    public function testAddressOnWindowsIsReadFromTheNetworkInterfacesWhenShellExecIsNotAvailable(): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::remove('shell_exec');
        ReplacedFunctions::returns('net_get_interfaces', ['Ethernet' => ['mac' => '08-00-27-B8-42-C6']]);

        $this->assertSame('080027B842C6', (new SystemNic())->address());
    }

    public function testAddressOnWindowsSkipsAnInterfaceWithNoAddress(): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', [
            'Loopback Pseudo-Interface 1' => [
                'description' => 'Software Loopback Interface 1',
                'mtu' => -1,
                'up' => true,
            ],
            'Ethernet' => ['mac' => '08-00-27-B8-42-C6', 'up' => true],
            'Ethernet 2' => ['mac' => '0A-FF-FC-71-A4-DD', 'up' => true],
        ]);

        $this->assertSame('080027B842C6', (new SystemNic())->address());
        $this->assertSame([], $this->commands);
    }

    #[TestWith(['00-00-00-00-00-00'])]
    #[TestWith(['00:00:00:00:00:00'])]
    #[TestWith(['00-00-00-00-00-00-00-E0'])]
    #[TestWith(['08-00-27-B8-42-C6-01-02'])]
    #[TestWith(['08-00-27-B8-42'])]
    #[TestWith(['08-00-27-B8-42-C'])]
    #[TestWith(['08-00-27-B8-42-C6-'])]
    #[TestWith(['-08-00-27-B8-42-C6'])]
    #[TestWith([' 08-00-27-B8-42-C6'])]
    #[TestWith(['08-00-27-B8-42-C6 '])]
    #[TestWith(["08-00-27-B8-42-C6\n"])]
    #[TestWith(['mac 08-00-27-B8-42-C6'])]
    #[TestWith(['08-00-27-B8-42-C6 (preferred)'])]
    #[TestWith(['08-00-27:B8-42-C6'])]
    #[TestWith(['080027B842C6'])]
    #[TestWith(['08-00-27-B8-42-G6'])]
    #[TestWith([''])]
    #[TestWith([null])]
    #[TestWith([false])]
    #[TestWith([8])]
    #[TestWith([['08-00-27-B8-42-C6']])]
    public function testAddressOnWindowsSkipsAValueThatIsNotAnAddress(mixed $value): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', [
            'Example' => ['mac' => $value],
            'Ethernet' => ['mac' => '0A-FF-FC-71-A4-DD'],
        ]);

        $address = $this->callWithoutPhpErrors(static fn (): string => (new SystemNic())->address());

        $this->assertSame('0AFFFC71A4DD', $address);
        $this->assertSame([], $this->commands);
    }

    #[TestWith(['08-00-27-B8-42-C6'])]
    #[TestWith([null])]
    #[TestWith([false])]
    #[TestWith([8])]
    public function testAddressOnWindowsSkipsAnInterfaceThatIsNotAnArray(mixed $interface): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', [
            'Example' => $interface,
            'Ethernet' => ['mac' => '0A-FF-FC-71-A4-DD'],
        ]);

        $this->assertSame('0AFFFC71A4DD', (new SystemNic())->address());
        $this->assertSame([], $this->commands);
    }

    #[TestWith(['08-00-27-b8-42-c6', '080027b842c6'])]
    #[TestWith(['08:00:27:b8:42:c6', '080027b842c6'])]
    #[TestWith(['08:00:27:B8:42:C6', '080027B842C6'])]
    #[TestWith(['0a-Ff-fC-71-A4-dd', '0aFffC71A4dd'])]
    #[TestWith(['00-00-00-00-00-01', '000000000001'])]
    #[TestWith(['10-00-00-00-00-00', '100000000000'])]
    public function testAddressOnWindowsKeepsTheCaseOfTheLetters(string $value, string $expected): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', ['Ethernet' => ['mac' => $value]]);

        $this->assertSame($expected, (new SystemNic())->address());
        $this->assertSame([], $this->commands);
    }

    public function testAddressOnWindowsRunsIpconfigWhenNetGetInterfacesIsNotAvailable(): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::remove('net_get_interfaces');
        $this->useCommandOutput('Physical Address. . . . . . . . . : 08-00-27-B8-42-C6');

        $this->assertSame('080027B842C6', (new SystemNic())->address());
        $this->assertSame(['ipconfig /all 2>&1'], $this->commands);
    }

    public function testAddressOnWindowsRunsIpconfigWhenNetGetInterfacesFails(): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', false);
        $this->useCommandOutput('Physical Address. . . . . . . . . : 08-00-27-B8-42-C6');

        $address = $this->callWithoutPhpErrors(static fn (): string => (new SystemNic())->address());

        $this->assertSame('080027B842C6', $address);
        $this->assertSame(['ipconfig /all 2>&1'], $this->commands);
    }

    public function testAddressOnWindowsRunsIpconfigWhenThereAreNoInterfaces(): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', []);
        $this->useCommandOutput('Physical Address. . . . . . . . . : 08-00-27-B8-42-C6');

        $this->assertSame('080027B842C6', (new SystemNic())->address());
        $this->assertSame(['ipconfig /all 2>&1'], $this->commands);
    }

    public function testAddressOnWindowsRunsIpconfigWhenNoInterfaceHasAnAddress(): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::returns('net_get_interfaces', [
            'Loopback Pseudo-Interface 1' => ['mtu' => -1, 'up' => true],
            'Example' => ['mac' => '00-00-00-00-00-00'],
            'isatap.example.test' => ['mac' => '00-00-00-00-00-00-00-E0'],
        ]);
        $this->useCommandOutput('Physical Address. . . . . . . . . : 08-00-27-B8-42-C6');

        $this->assertSame('080027B842C6', (new SystemNic())->address());
        $this->assertSame(['ipconfig /all 2>&1'], $this->commands);
    }

    public function testAddressOnWindowsUsesRandomNicWhenNeitherLookupIsAvailable(): void
    {
        $this->useSystem('Windows NT');
        ReplacedFunctions::remove('net_get_interfaces');
        ReplacedFunctions::remove('shell_exec');

        $nic = new SystemNic();

        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());
    }

    #[TestWith(['Darwin'])]
    #[TestWith(['FreeBSD'])]
    #[TestWith(['Linux'])]
    #[TestWith(['SunOS'])]
    public function testNetGetInterfacesIsCalledOnWindowsOnly(string $system): void
    {
        // The function throws if it is called, as isolateFromTheSystem() set it.
        $this->useSystem($system);
        $this->useSysfs([]);
        $this->useCommandOutput('08:00:27:b8:42:c6');

        $this->assertSame('080027b842c6', (new SystemNic())->address());
    }

    public function testAddressOnDarwin(): void
    {
        $ifconfig = <<<'IFCONFIG'
            lo0: flags=8049<UP,LOOPBACK,RUNNING,MULTICAST> mtu 16384
                options=1203<RXCSUM,TXCSUM,TXSTATUS,SW_TIMESTAMP>
                inet 127.0.0.1 netmask 0xff000000
                inet6 ::1 prefixlen 128
                inet6 fe80::1%lo0 prefixlen 64 scopeid 0x1
                nd6 options=201<PERFORMNUD,DAD>
            en0: flags=8863<UP,BROADCAST,SMART,RUNNING,SIMPLEX,MULTICAST> mtu 1500
                options=10b<RXCSUM,TXCSUM,VLAN_HWTAGGING,AV>
                ether 00:00:00:00:00:00
                inet6 fe80::c70:76f5:aa1:5db1%en0 prefixlen 64 secured scopeid 0x7
                inet 10.53.8.112 netmask 0xfffffc00 broadcast 10.53.11.255
                nd6 options=201<PERFORMNUD,DAD>
                media: autoselect (1000baseT <full-duplex>)
                status: active
            en1: flags=8863<UP,BROADCAST,SMART,RUNNING,SIMPLEX,MULTICAST> mtu 1500
                ether ec:35:86:38:c8:c2
                inet6 fe80::aa:d44f:5f5f:7fd4%en1 prefixlen 64 secured scopeid 0x8
                inet 10.53.17.196 netmask 0xfffffc00 broadcast 10.53.19.255
                nd6 options=201<PERFORMNUD,DAD>
                media: autoselect
                status: active
            en2: flags=8963<UP,BROADCAST,SMART,RUNNING,PROMISC,SIMPLEX,MULTICAST> mtu 1500
                options=60<TSO4,TSO6>
                ether 32:00:18:9b:dc:60
                media: autoselect <full-duplex>
                status: inactive
            en3: flags=8963<UP,BROADCAST,SMART,RUNNING,PROMISC,SIMPLEX,MULTICAST> mtu 1500
                options=60<TSO4,TSO6>
                ether 32:00:18:9b:dc:61
                media: autoselect <full-duplex>
                status: inactive
            IFCONFIG;

        $this->useSystem('Darwin');
        $this->useCommandOutput($ifconfig);

        $nic = new SystemNic();

        $this->assertSame('ec358638c8c2', $nic->address());
        $this->assertSame(['ifconfig 2>&1'], $this->commands);
    }

    #[TestWith(['FreeBSD'])]
    #[TestWith(['OpenBSD'])]
    #[TestWith(['NetBSD'])]
    #[TestWith(['DragonFly'])]
    public function testAddressOnBsd(string $system): void
    {
        $netstat = <<<'NETSTAT'
            Name    Mtu Network       Address              Ipkts Ierrs Idrop    Opkts Oerrs  Coll
            em0    1500 <Link#1>      00:00:00:00:00:00    65514     0     0    42918     0     0
            em1    1500 <Link#2>      08:00:27:d0:60:a0     1199     0     0      535     0     0
            lo0   16384 <Link#3>      lo0                      4     0     0        4     0     0
            NETSTAT;

        $this->useSystem($system);
        $this->useCommandOutput($netstat);

        $nic = new SystemNic();

        $this->assertSame('080027d060a0', $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame('080027d060a0', $nic->address());
        $this->assertSame(['netstat -in 2>&1'], $this->commands);
    }

    #[DataProvider('bsdListingProvider')]
    public function testAddressOnBsdIsFoundInTheListingOfEachSystem(string $system, string $netstat): void
    {
        $this->useSystem($system);
        $this->useCommandOutput($netstat);

        $this->assertSame('080027d060a0', (new SystemNic())->address());
        $this->assertSame(['netstat -in 2>&1'], $this->commands);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bsdListingProvider(): iterable
    {
        yield 'FreeBSD' => [
            'FreeBSD',
            <<<'NETSTAT'
                Name     Mtu Network          Address                            Ipkts Ierrs Idrop    Opkts Oerrs  Coll
                vtnet0  1500 <Link#1>         08:00:27:d0:60:a0                 727051     0     0     5636     0     0
                vtnet0     - fe80::%vtnet0/64 fe80::a00:27ff:fed0:60a0%vtnet0        6     -     -        4     -     -
                vtnet0     - 2001:db8::/64    2001:db8::a00:27ff:fed0:60a0           0     -     -        0     -     -
                vtnet0     - 192.0.2.0/24     192.0.2.4                          12227     -     -    25886     -     -
                lo0    16384 <Link#2>         lo0                                    0     0     0        0     0     0
                lo0        - ::1/128          ::1                                    0     -     -        0     -     -
                lo0        - fe80::%lo0/64    fe80::1%lo0                            0     -     -        0     -     -
                lo0        - 127.0.0.0/8      127.0.0.1                              0     -     -        0     -     -
                NETSTAT,
        ];

        yield 'OpenBSD' => [
            'OpenBSD',
            <<<'NETSTAT'
                Name    Mtu   Network     Address              Ipkts Ifail    Opkts Ofail Colls
                lo0     32768 <Link>                               0     0        0     0     0
                lo0     32768 ::1/128     ::1                      0     0        0     0     0
                lo0     32768 fe80::%lo0/ fe80::1%lo0              0     0        0     0     0
                lo0     32768 127/8       127.0.0.1                0     0        0     0     0
                vio0    1500  <Link>      08:00:27:d0:60:a0   178891     0    31387     0     0
                vio0    1500  192.0.2/24  192.0.2.5           178891     0    31387     0     0
                enc0*   0     <Link>                               0     0        0     0     0
                pflog0  33136 <Link>                               0     0        0     0     0
                NETSTAT,
        ];

        yield 'NetBSD' => [
            'NetBSD',
            <<<'NETSTAT'
                Name  Mtu   Network       Address              Ipkts Ierrs    Opkts Oerrs Colls
                vioif 1500  <Link>        08:00:27:d0:60:a0 383286552   255 14166098     0     0
                vioif 1500  fe80::/64     fe80::a00:27ff:fe 383286552   255 14166098     0     0
                vioif 1500  192.0.2/24    192.0.2.28        383286552   255 14166098     0     0
                vioif 1500  2001:db8:e00  2001:db8:e002:2e  383286552   255 14166098     0     0
                lo0   33624 <Link>                           3287854     0  3287854     0     0
                lo0   33624 127/8         127.0.0.1          3287854     0  3287854     0     0
                lo0   33624 ::1/128       ::1                3287854     0  3287854     0     0
                lo0   33624 fe80::/64     fe80::1            3287854     0  3287854     0     0
                NETSTAT,
        ];

        yield 'DragonFly' => [
            'DragonFly',
            <<<'NETSTAT'
                Name    Mtu   Network       Address            Ipkts Ierrs    Opkts Oerrs  Coll
                vtnet0  1500  <Link#1>    08:00:27:d0:60:a0        0     0        0     0     0
                vtnet0  1500  fe80:1::a00 fe80:1::a00:27ff:f       0     -        4     -     -
                vtnet0  1500  192.0.2/24    192.0.2.7          40872     -    14076     -     -
                lo0     16384 <Link#2>                             0     0        0     0     0
                lo0     16384 127           127.0.0.1              0     -        0     -     -
                lo0     16384 ::1/128     ::1                      0     -        0     -     -
                lo0     16384 fe80:2::1/6 fe80:2::1                0     -        0     -     -
                NETSTAT,
        ];
    }

    public function testAddressOnLinux(): void
    {
        $this->useSystem('Linux');
        $this->useSysfs([
            '/sys/class/net/foo/address' => null,
            '/sys/class/net/bar/address' => '00:00:00:00:00:00',
            '/sys/class/net/baz/address' => 'fe:dc:ba:98:76:54',
            '/sys/class/net/qux/address' => '08:00:27:d0:60:a0',
        ]);

        $nic = new SystemNic();

        $this->assertSame('fedcba987654', $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame('fedcba987654', $nic->address());

        $this->assertSame([['/sys/class/net/*/address', GLOB_NOSORT]], $this->globCalls);
        $this->assertSame(
            ['/sys/class/net/foo/address', '/sys/class/net/bar/address', '/sys/class/net/baz/address'],
            $this->readableCalls,
        );
        $this->assertSame(['/sys/class/net/bar/address', '/sys/class/net/baz/address'], $this->readCalls);
        $this->assertSame([], $this->commands);
    }

    public function testAddressOnLinuxFallsBackToNetstat(): void
    {
        $netstat = <<<'NETSTAT'
            Kernel Interface table
            docker0   Link encap:Ethernet  HWaddr 00:00:00:00:00:00
                      inet addr:172.17.0.1  Bcast:0.0.0.0  Mask:255.255.0.0
                      UP BROADCAST MULTICAST  MTU:1500  Metric:1
                      RX packets:0 errors:0 dropped:0 overruns:0 frame:0
                      TX packets:0 errors:0 dropped:0 overruns:0 carrier:0
                      collisions:0 txqueuelen:0
                      RX bytes:0 (0.0 B)  TX bytes:0 (0.0 B)
            enp3s0    Link encap:Ethernet  HWaddr fe:dc:ba:98:76:54
                      inet addr:10.0.0.1  Bcast:10.0.0.255  Mask:255.255.255.0
                      inet6 addr: ffee::ddcc:bbaa:9988:7766/64 Scope:Link
                      UP BROADCAST RUNNING MULTICAST  MTU:1500  Metric:1
                      RX packets:943077 errors:0 dropped:0 overruns:0 frame:0
                      TX packets:2168039 errors:0 dropped:0 overruns:0 carrier:0
                      collisions:0 txqueuelen:1000
                      RX bytes:748596414 (748.5 MB)  TX bytes:2930448282 (2.9 GB)
            lo        Link encap:Local Loopback
                      inet addr:127.0.0.1  Mask:255.0.0.0
                      inet6 addr: ::1/128 Scope:Host
                      UP LOOPBACK RUNNING  MTU:65536  Metric:1
                      RX packets:8302 errors:0 dropped:0 overruns:0 frame:0
                      TX packets:8302 errors:0 dropped:0 overruns:0 carrier:0
                      collisions:0 txqueuelen:1000
                      RX bytes:1094983 (1.0 MB)  TX bytes:1094983 (1.0 MB)
            NETSTAT;

        $this->useSystem('Linux');
        $this->useSysfs([
            '/sys/class/net/foo/address' => null,
            '/sys/class/net/bar/address' => ' foo bar ',
        ]);
        $this->useCommandOutput($netstat);

        $nic = new SystemNic();

        $this->assertSame('fedcba987654', $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame('fedcba987654', $nic->address());
        $this->assertSame(['netstat -ie 2>&1'], $this->commands);
    }

    #[TestWith(['fe:dc:ba:98:76'])]
    #[TestWith(['fe:dc:ba:98:76:54:32'])]
    #[TestWith(['fe-dc-ba-98-76-54'])]
    #[TestWith(['fedcba987654'])]
    #[TestWith(['fe:dc:ba:98:76:5g'])]
    #[TestWith(['address fe:dc:ba:98:76:54'])]
    #[TestWith(['fe:dc:ba:98:76:54 up'])]
    #[TestWith([''])]
    public function testAddressOnLinuxSkipsAFileThatDoesNotHoldAnAddress(string $contents): void
    {
        $this->useSystem('Linux');
        $this->useSysfs([
            '/sys/class/net/foo/address' => $contents,
            '/sys/class/net/bar/address' => '08:00:27:d0:60:a0',
        ]);

        $this->assertSame('080027d060a0', (new SystemNic())->address());
    }

    public function testAddressOnLinuxKeepsTheCaseOfTheLetters(): void
    {
        $this->useSystem('Linux');
        $this->useSysfs(['/sys/class/net/foo/address' => 'FE:DC:BA:98:76:54']);

        $this->assertSame('FEDCBA987654', (new SystemNic())->address());
    }

    public function testAddressOnLinuxSkipsAFileThatCannotBeRead(): void
    {
        $this->useSystem('Linux');
        $this->useSysfs([
            '/sys/class/net/foo/address' => false,
            '/sys/class/net/bar/address' => '08:00:27:d0:60:a0',
        ]);

        $this->assertSame('080027d060a0', (new SystemNic())->address());
        $this->assertSame(['/sys/class/net/foo/address', '/sys/class/net/bar/address'], $this->readCalls);
    }

    public function testAddressOnLinuxFallsBackToNetstatWhenGlobFails(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::returns('glob', false);
        $this->useCommandOutput(self::NETSTAT_LINE);

        $this->assertSame('fedcba987654', (new SystemNic())->address());
        $this->assertSame(['netstat -ie 2>&1'], $this->commands);
    }

    #[TestWith(['Darwin'])]
    #[TestWith(['FreeBSD'])]
    #[TestWith(['Windows NT'])]
    #[TestWith(['SunOS'])]
    public function testSysfsIsReadOnLinuxOnly(string $system): void
    {
        // glob() throws if it is called, as isolateFromTheSystem() set it.
        $this->useSystem($system);
        ReplacedFunctions::returns('net_get_interfaces', []);
        $this->useCommandOutput('08:00:27:b8:42:c6');

        $this->assertSame('080027b842c6', (new SystemNic())->address());
    }

    #[TestWith(['Haiku'])]
    #[TestWith(['GNU'])]
    public function testAddressOnAnUnknownSystemUsesRandomNicAndRunsNoCommand(string $system): void
    {
        $this->useSystem($system);
        $this->useCommandOutput(self::NETSTAT_LINE);

        $this->assertSame(self::RANDOM_ADDRESS, (new SystemNic())->address());
        $this->assertSame([], $this->commands);
    }

    public function testAddressOnSolarisIsReadFromDladm(): void
    {
        $this->useSystem('SunOS');
        $this->useCommandOutput("52:54:0:10:0:6\n");

        $this->assertSame('525400100006', (new SystemNic())->address());
        $this->assertSame(['/usr/sbin/dladm show-phys -m -p -o address 2>&1'], $this->commands);
    }

    #[TestWith(["8:0:27:b8:42:c6\n", '080027b842c6'])]
    #[TestWith(["08:00:27:B8:42:C6\n", '080027B842C6'])]
    #[TestWith(["a:B:c:D:e:F\n", '0a0B0c0D0e0F'])]
    #[TestWith(['0:0:0:0:0:1', '000000000001'])]
    #[TestWith(["0:0:0:0:0:0\n8:0:27:b8:42:c6\n", '080027b842c6'])]
    #[TestWith(["00:00:00:00:00:00\n8:0:27:b8:42:c6\n", '080027b842c6'])]
    #[TestWith(["8:0:27:b8:42:c6\n52:54:0:10:0:6\n", '080027b842c6'])]
    #[TestWith(["dladm: not an address\n8:0:27:b8:42:c6\n", '080027b842c6'])]
    public function testAddressOnSolarisHasTwoDigitsForEachPartOfTheFirstAddress(
        string $output,
        string $expected,
    ): void {
        $this->useSystem('SunOS');
        $this->useCommandOutput($output);

        $this->assertSame($expected, (new SystemNic())->address());
    }

    #[TestWith(["dladm: insufficient privileges\n"])]
    #[TestWith(['52\:54\:0\:10\:0\:6'])]
    #[TestWith(['52:54:0:10:0'])]
    #[TestWith(['52:54:0:10:0:6:7'])]
    #[TestWith(['052:54:0:10:0:6'])]
    #[TestWith(['52:54:0:10:0:006'])]
    #[TestWith(['5g:54:0:10:0:6'])]
    #[TestWith(['52:54::10:0:6'])]
    #[TestWith(['52-54-0-10-0-6'])]
    #[TestWith(['net0 52:54:0:10:0:6'])]
    #[TestWith(['52:54:0:10:0:6 yes'])]
    #[TestWith(['0:0:0:0:0:0'])]
    #[TestWith([''])]
    #[TestWith([null])]
    #[TestWith([false])]
    public function testAddressOnSolarisUsesRandomNicIfDladmPrintsNoAddress(string | false | null $output): void
    {
        $this->useSystem('SunOS');
        $this->useCommandOutput($output);

        $this->assertSame(self::RANDOM_ADDRESS, (new SystemNic())->address());
        $this->assertSame(['/usr/sbin/dladm show-phys -m -p -o address 2>&1'], $this->commands);
    }

    public function testAddressOnAixIsReadFromNetstat(): void
    {
        $netstat = <<<'NETSTAT'
            Name   Mtu   Network     Address                 Ipkts     Ierrs        Opkts     Oerrs  Coll
            lo0    16896 link#1                                7914711     0          7914711     0     0
            lo0    16896 127         127.0.0.1                 7914711     0          7914711     0     0
            lo0    16896 ::1%1                                 7914711     0          7914711     0     0
            en0    1500  link#2      8.0.27.d0.60.a0         150380086     0          2871076     0     0
            en0    1500  192.0.2     192.0.2.3               150380086     0          2871076     0     0
            en1    1500  link#3      8.0.27.d0.60.a1         664493645     0         53490378     0     0
            en1    1500  198.51.100  198.51.100.96           664493645     0         53490378     0     0
            NETSTAT;

        $this->useSystem('AIX');
        $this->useCommandOutput($netstat);

        $this->assertSame('080027d060a0', (new SystemNic())->address());
        $this->assertSame(['netstat -in 2>&1'], $this->commands);
    }

    #[TestWith(['en0 1500 link#2 8.0.27.b8.42.c6 1 0 1 0 0', '080027b842c6'])]
    #[TestWith(['en0 1500 link#2 08.00.27.B8.42.C6 1 0 1 0 0', '080027B842C6'])]
    #[TestWith(['en0 1500 link#2 a.B.c.D.e.F 1 0 1 0 0', '0a0B0c0D0e0F'])]
    #[TestWith(['en0 1500 link#2 0.0.0.0.0.1 1 0 1 0 0', '000000000001'])]
    #[TestWith(['en0 1500 LINK#12 8.0.27.b8.42.c6 1 0 1 0 0', '080027b842c6'])]
    #[TestWith(["en0\t1500\tlink#2\t8.0.27.b8.42.c6\t1\t0\t1\t0\t0", '080027b842c6'])]
    #[TestWith(['link#2 8.0.27.b8.42.c6', '080027b842c6'])]
    #[TestWith(["en0 1500 link#2 0.0.0.0.0.0 1 0\nen1 1500 link#3 8.0.27.b8.42.c6 1 0\n", '080027b842c6'])]
    #[TestWith(["en0 1500 link#2 00.00.00.00.00.00 1 0\nen1 1500 link#3 8.0.27.b8.42.c6 1 0\n", '080027b842c6'])]
    #[TestWith(["en0 1500 link#2 8.0.27.b8.42.c6 1 0\nen1 1500 link#3 52.54.0.10.0.6 1 0\n", '080027b842c6'])]
    #[TestWith(["en0 1500 192.0.2 1.2.3.4.5.6 1 0\nen0 1500 link#2 8.0.27.b8.42.c6 1 0\n", '080027b842c6'])]
    public function testAddressOnAixHasTwoDigitsForEachPartOfTheFirstAddress(string $output, string $expected): void
    {
        $this->useSystem('AIX');
        $this->useCommandOutput($output);

        $this->assertSame($expected, (new SystemNic())->address());
    }

    #[TestWith(["netstat: Not a recognized flag: e\n"])]
    #[TestWith(['en0 1500 link#2 8.0.27.b8.42 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 8.0.27.b8.42.c6.1 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 008.0.27.b8.42.c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 8.0.27.b8.42.0c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 8.0.27.g8.42.c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 8.0..b8.42.c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 8.0.27.b8.42.c6: 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 08:00:27:b8:42:c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 192.0.2 1.2.3.4.5.6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 uplink#2 8.0.27.b8.42.c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link# 8.0.27.b8.42.c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2x 8.0.27.b8.42.c6 1 0 1 0 0'])]
    #[TestWith(['en0 1500 link#2 1500 8.0.27.b8.42.c6 1 0 1 0 0'])]
    #[TestWith(["lo0 16896 link#1\n8.0.27.b8.42.c6 1 0 1 0 0"])]
    #[TestWith(['en0 1500 link#2 0.0.0.0.0.0 1 0 1 0 0'])]
    #[TestWith([''])]
    #[TestWith([null])]
    #[TestWith([false])]
    public function testAddressOnAixUsesRandomNicIfNetstatPrintsNoAddress(string | false | null $output): void
    {
        $this->useSystem('AIX');
        $this->useCommandOutput($output);

        $this->assertSame(self::RANDOM_ADDRESS, (new SystemNic())->address());
        $this->assertSame(['netstat -in 2>&1'], $this->commands);
    }

    public function testAddressUsesRandomNicIfAddressNotFound(): void
    {
        $netstat = <<<'NETSTAT'
            Kernel Interface table
            docker0   Link encap:Ethernet  HWaddr 00:00:00:00:00:00
                      inet addr:172.17.0.1  Bcast:0.0.0.0  Mask:255.255.0.0
                      UP BROADCAST MULTICAST  MTU:1500  Metric:1
                      RX packets:0 errors:0 dropped:0 overruns:0 frame:0
                      TX packets:0 errors:0 dropped:0 overruns:0 carrier:0
                      collisions:0 txqueuelen:0
                      RX bytes:0 (0.0 B)  TX bytes:0 (0.0 B)
            NETSTAT;

        $this->useSystem('Linux');
        $this->useSysfs([]);
        $this->useCommandOutput($netstat);

        $nic = new SystemNic();

        // The multicast bit is set, since this is a random MAC address.
        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());
        $this->assertSame(['netstat -ie 2>&1'], $this->commands);
    }

    public function testAddressUsesRandomNicIfAddressNotFoundWithCache(): void
    {
        $this->useSystem('SunOS');
        $this->useCommandOutput('docker0   Link encap:Ethernet  HWaddr 00:00:00:00:00:00');

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_34f20f6f')->andReturn('');
        $cache->expects('set')->with('__ramsey_id_34f20f6f', self::RANDOM_ADDRESS)->andReturnTrue();

        $nic = new SystemNic($cache);

        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());
    }

    #[TestWith([null])]
    #[TestWith([false])]
    public function testAddressUsesRandomNicWhenTheCommandReturnsNoOutput(?false $output): void
    {
        $this->useSystem('Darwin');
        $this->useCommandOutput($output);

        $this->assertSame(self::RANDOM_ADDRESS, (new SystemNic())->address());
        $this->assertSame(['ifconfig 2>&1'], $this->commands);
    }

    public function testAddressThrowsExceptionFromCache(): void
    {
        $exception = new class extends Exception implements CacheException {
        };

        $cache = $this->mockery(CacheInterface::class);
        $cache->expects('get')->with('__ramsey_id_34f20f6f')->andThrow($exception);

        $nic = new SystemNic($cache);

        try {
            $nic->address();
            $this->fail('Expected ' . MacAddressNotFound::class);
        } catch (MacAddressNotFound $caught) {
            $this->assertSame('Unable to retrieve MAC address from cache', $caught->getMessage());
            $this->assertSame($exception, $caught->getPrevious());
        }
    }

    public function testAddressUsesRandomNicIfAFunctionIsNotAvailable(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::remove('glob');
        ReplacedFunctions::remove('shell_exec');

        $nic = new SystemNic();

        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());

        // Called again returns the same MAC address.
        $this->assertSame(self::RANDOM_ADDRESS, $nic->address());
    }

    #[TestWith(['AIX'])]
    #[TestWith(['Darwin'])]
    #[TestWith(['FreeBSD'])]
    #[TestWith(['SunOS'])]
    #[TestWith(['Haiku'])]
    public function testAddressUsesRandomNicIfShellExecIsNotAvailable(string $system): void
    {
        $this->useSystem($system);
        ReplacedFunctions::remove('shell_exec');

        $this->assertSame(self::RANDOM_ADDRESS, (new SystemNic())->address());
    }

    public function testAddressOnLinuxFallsBackToNetstatIfAFunctionIsNotAvailable(): void
    {
        $this->useSystem('Linux');
        ReplacedFunctions::remove('glob');
        $this->useCommandOutput(self::NETSTAT_LINE);

        $this->assertSame('fedcba987654', (new SystemNic())->address());
        $this->assertSame(['netstat -ie 2>&1'], $this->commands);
    }

    public function testAddressOnLinuxFallsBackToNetstatIfIsReadableIsNotAvailable(): void
    {
        $this->useSystem('Linux');
        $this->useSysfs(['/sys/class/net/foo/address' => 'fe:dc:ba:98:76:54']);
        ReplacedFunctions::remove('is_readable');
        $this->useCommandOutput("enp3s0    Link encap:Ethernet  HWaddr 08:00:27:d0:60:a0\n");

        $this->assertSame('080027d060a0', (new SystemNic())->address());
        $this->assertSame([], $this->readCalls);
        $this->assertSame(['netstat -ie 2>&1'], $this->commands);
    }

    public function testAddressOnLinuxFallsBackToNetstatIfFileGetContentsIsNotAvailable(): void
    {
        $this->useSystem('Linux');
        $this->useSysfs(['/sys/class/net/foo/address' => 'fe:dc:ba:98:76:54']);
        ReplacedFunctions::remove('file_get_contents');
        $this->useCommandOutput("enp3s0    Link encap:Ethernet  HWaddr 08:00:27:d0:60:a0\n");

        $this->assertSame('080027d060a0', (new SystemNic())->address());
        $this->assertSame(['/sys/class/net/foo/address'], $this->readableCalls);
        $this->assertSame(['netstat -ie 2>&1'], $this->commands);
    }

    public function testAddressOnLinuxTrimsWhitespaceFromTheAddressFile(): void
    {
        $this->useSystem('Linux');
        $this->useSysfs(['/sys/class/net/foo/address' => " fe:dc:ba:98:76:54\n"]);

        $this->assertSame('fedcba987654', (new SystemNic())->address());
    }

    #[TestWith(['Linux', 'file_get_contents', '020000000003', '020000000001'])]
    #[TestWith(['Linux', 'glob', '020000000003', '020000000001'])]
    #[TestWith(['Linux', 'is_readable', '020000000003', '020000000001'])]
    #[TestWith(['Windows NT', 'net_get_interfaces', '020000000003', '020000000002'])]
    #[TestWith(['Darwin', 'shell_exec', self::RANDOM_ADDRESS, '020000000003'])]
    public function testEachFunctionIsLookedForOnceForEachObject(
        string $system,
        string $function,
        string $withoutTheFunction,
        string $withTheFunction,
    ): void {
        $this->useSystem($system);
        ReplacedFunctions::remove($function);

        $nic = new SystemNic();

        // The function is there again, but the object was made without it.
        // Each place an address is read from has an address of its own.
        $this->useSysfs(['/sys/class/net/foo/address' => '02:00:00:00:00:01']);
        ReplacedFunctions::returns('net_get_interfaces', ['Ethernet' => ['mac' => '02-00-00-00-00-02']]);
        $this->useCommandOutput('ether 02:00:00:00:00:03');

        $this->assertSame($withoutTheFunction, $nic->address());

        $this->clearStoredAddresses();

        $this->assertSame($withTheFunction, (new SystemNic())->address());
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
     * Makes glob() return the paths, in the order given, and records what
     * glob(), is_readable(), and file_get_contents() receive
     *
     * @param array<string, string | false | null> $files The contents of each
     *     path, false for a file that is readable but that
     *     file_get_contents() fails to read, or null for a file that is not
     *     readable
     */
    private function useSysfs(array $files): void
    {
        ReplacedFunctions::replace('glob', function (string $pattern, int $flags) use ($files): array {
            $this->globCalls[] = [$pattern, $flags];

            return array_keys($files);
        });

        ReplacedFunctions::replace('is_readable', function (string $filename) use ($files): bool {
            $this->readableCalls[] = $filename;

            return ($files[$filename] ?? null) !== null;
        });

        ReplacedFunctions::replace('file_get_contents', function (string $filename) use ($files): string | false {
            $this->readCalls[] = $filename;

            return $files[$filename] ?? false;
        });
    }
}
