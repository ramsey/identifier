<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use FastUuid\Exception\UnsupportedOperationException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Internal\RandomBytes;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;
use RuntimeException;

use function str_repeat;
use function strlen;

class RandomBytesTest extends TestCase
{
    public function testGenerateAsksPhpWithoutTheExtension(): void
    {
        ReplacedFunctions::replace('random_bytes', static fn (int $length): string => str_repeat('p', $length));
        ReplacedFunctions::throws('fast_uuid_random_bytes', new RuntimeException('The extension was reached'));

        $this->assertSame('pppppppp', RandomBytes::generate(8));
    }

    public function testGenerateAsksTheExtension(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::replace(
            'fast_uuid_random_bytes',
            static fn (int $length): string => str_repeat('e', $length),
        );
        ReplacedFunctions::throws('random_bytes', new RuntimeException('PHP was reached'));

        $this->assertSame('eeeeeeeeeeee', RandomBytes::generate(12));
    }

    public function testGenerateAsksPhpWhenTheExtensionThrows(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::throws('fast_uuid_random_bytes', new RandomException('The extension failed'));
        ReplacedFunctions::replace('random_bytes', static fn (int $length): string => str_repeat('p', $length));

        $this->assertSame('pppp', RandomBytes::generate(4));
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testGenerateAsksPhpWhenTheExtensionThrowsItsOwnException(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::throws('fast_uuid_random_bytes', new UnsupportedOperationException('The extension failed'));
        ReplacedFunctions::replace('random_bytes', static fn (int $length): string => str_repeat('p', $length));

        $this->assertSame('pppp', RandomBytes::generate(4));
    }

    public function testGenerateReportsAFailureWhenBothThrow(): void
    {
        $this->pretendFastUuid();

        $failure = new RandomException('PHP failed');

        ReplacedFunctions::throws('fast_uuid_random_bytes', new RandomException('The extension failed'));
        ReplacedFunctions::throws('random_bytes', $failure);

        try {
            RandomBytes::generate(16);

            $this->fail('No exception was thrown');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testGenerateReturnsBytesFromTheLoadedExtension(): void
    {
        $this->useFastUuid();

        $first = RandomBytes::generate(16);
        $second = RandomBytes::generate(16);

        $this->assertSame(16, strlen($first));
        $this->assertSame(16, strlen($second));
        $this->assertNotSame($first, $second);
    }
}
