<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use RuntimeException;

class FastUuidExtensionTest extends TestCase
{
    #[DataProvider('versionProvider')]
    public function testIsUsableNeedsTheExtensionAndItsVersion(string | false $version, bool $expected): void
    {
        $this->pretendFastUuid($version);

        $this->assertSame($expected, FastUuidExtension::isUsable());
    }

    /**
     * @return array<string, array{string | false, bool}>
     */
    public static function versionProvider(): array
    {
        return [
            'the lowest version' => ['0.10.0', true],
            'a later patch version' => ['0.10.1', true],
            'a later major version' => ['1.0.0', true],
            'an earlier patch version' => ['0.9.9', false],
            'no version' => [false, false],
        ];
    }

    public function testIsUsableIsFalseWithoutTheExtensionAndDoesNotAskForItsVersion(): void
    {
        $this->pretendFastUuid();
        ReplacedFunctions::returns('extension_loaded', false);
        ReplacedFunctions::throws('phpversion', new RuntimeException('The version was requested'));

        $this->assertFalse(FastUuidExtension::isUsable());
    }

    public function testIsUsableAsksOnce(): void
    {
        $this->pretendFastUuid();

        $this->assertTrue(FastUuidExtension::isUsable());

        ReplacedFunctions::returns('extension_loaded', false);

        $this->assertTrue(FastUuidExtension::isUsable());
    }

    public function testTheTestsStartWithoutTheExtension(): void
    {
        $this->assertFalse(FastUuidExtension::isUsable());
    }
}
