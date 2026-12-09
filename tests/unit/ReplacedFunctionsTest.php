<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier;

use Error;
use PHPUnit\Framework\Attributes\DataProvider;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use RuntimeException;
use SimpleXMLElement;

use function array_diff;
use function array_intersect;
use function array_unique;
use function array_values;
use function dirname;
use function file_get_contents;

class ReplacedFunctionsTest extends TestCase
{
    private const string FALLBACK_RULE =
        'SlevomatCodingStandard.Namespaces.ReferenceUsedNamesOnly.ReferenceViaFallbackGlobalName';

    /**
     * @return array<string, array{string}>
     */
    public static function fileProvider(): array
    {
        $root = dirname(__DIR__, 2);
        $ruleset = new SimpleXMLElement((string) file_get_contents($root . '/phpcs.xml.dist'));
        $files = [];

        foreach ($ruleset->rule as $rule) {
            if ((string) $rule['ref'] !== self::FALLBACK_RULE) {
                continue;
            }

            foreach ($rule->{'exclude-pattern'} as $pattern) {
                $files[(string) $pattern] = [$root . '/' . $pattern];
            }
        }

        return $files;
    }

    public function testCodingStandardNamesAtLeastOneFile(): void
    {
        $this->assertNotSame([], self::fileProvider());
    }

    #[DataProvider('fileProvider')]
    public function testFileCallsOnlyReplacedFunctionsWithoutAnImport(string $path): void
    {
        $this->assertFileExists($path);

        [$imported, $called] = $this->readFunctionNames((string) file_get_contents($path));
        $notImported = array_values(array_diff($called, $imported));

        $this->assertNotSame([], $notImported, 'The file calls no function without an import');
        $this->assertSame(
            [],
            array_values(array_diff($notImported, ReplacedFunctions::NAMES)),
            'Each of these functions needs a "use function" line',
        );
        $this->assertSame(
            [],
            array_values(array_intersect($imported, ReplacedFunctions::NAMES)),
            'A test cannot replace a function that has a "use function" line',
        );
    }

    public function testReadFunctionNamesFindsCallsAndImports(): void
    {
        $code = <<<'PHP'
            <?php

            namespace Example;

            use Closure;
            use function strlen;
            use function substr, trim;
            use function Example\Functions\{first, second as other};
            use Example\{function third, Fourth};

            #[Attribute(1)]
            final class Example
            {
                #[Attribute(name: 'value')]
                public function strlen(string $value): int
                {
                    // ignored($value)
                    $this->method($value);
                    $this?->nullsafe($value);
                    self::staticMethod($value);
                    new Closure($value);
                    \fully_qualified($value);
                    Other\qualified($value);

                    return strlen(trim($value)) + random_int (0, 1) + microtime(true) + strlen('');
                }
            }
            PHP;

        $this->assertSame(
            [
                ['strlen', 'substr', 'trim', 'first', 'second', 'other', 'third'],
                ['strlen', 'trim', 'random_int', 'microtime'],
            ],
            $this->readFunctionNames($code),
        );
    }

    public function testCallPassesArgumentsToThePhpFunction(): void
    {
        $this->assertSame(3, ReplacedFunctions::call('strlen', 'abc'));
        $this->assertTrue(ReplacedFunctions::exists('strlen'));
        $this->assertFalse(ReplacedFunctions::exists('no_such_function'));
    }

    public function testReplaceCallsTheClosureWithTheArguments(): void
    {
        ReplacedFunctions::replace('no_such_function', static fn (int $a, int $b): int => $a + $b);

        $this->assertTrue(ReplacedFunctions::exists('no_such_function'));
        $this->assertSame(5, ReplacedFunctions::call('no_such_function', 2, 3));
    }

    public function testReturnsGivesEachValueInTurnAndThenTheLast(): void
    {
        ReplacedFunctions::returns('strlen', 1, 2, 3);

        $this->assertSame(1, ReplacedFunctions::call('strlen', 'abc'));
        $this->assertSame(2, ReplacedFunctions::call('strlen', 'abc'));
        $this->assertSame(3, ReplacedFunctions::call('strlen', 'abc'));
        $this->assertSame(3, ReplacedFunctions::call('strlen', 'abc'));
    }

    public function testThrowsMakesTheFunctionThrow(): void
    {
        $exception = new RuntimeException('failed');
        ReplacedFunctions::throws('strlen', $exception);

        try {
            ReplacedFunctions::call('strlen', 'abc');
            $this->fail('The function did not throw');
        } catch (RuntimeException $caught) {
            $this->assertSame($exception, $caught);
        }
    }

    public function testRemoveMakesTheFunctionMissing(): void
    {
        ReplacedFunctions::remove('strlen');

        $this->assertFalse(ReplacedFunctions::exists('strlen'));

        $this->expectException(Error::class);
        $this->expectExceptionMessage('Call to undefined function strlen()');

        ReplacedFunctions::call('strlen', 'abc');
    }

    public function testReplaceRestoresAFunctionThatWasRemoved(): void
    {
        ReplacedFunctions::remove('strlen');
        ReplacedFunctions::replace('strlen', static fn (): int => 7);

        $this->assertTrue(ReplacedFunctions::exists('strlen'));
        $this->assertSame(7, ReplacedFunctions::call('strlen', 'abc'));
    }

    public function testResetClearsEverythingATestSet(): void
    {
        ReplacedFunctions::remove('strlen');
        ReplacedFunctions::replace('substr', static fn (): string => 'replaced');
        ReplacedFunctions::reset();

        $this->assertSame(3, ReplacedFunctions::call('strlen', 'abc'));
        $this->assertSame('bc', ReplacedFunctions::call('substr', 'abc', 1));
    }

    /**
     * Returns the names a file imports with "use function", and the names it
     * calls as functions, each in the order they are found
     *
     * An import gives the name as it is written and, when that differs, the
     * name the file calls the function by. A call is listed only when its
     * name is written without a backslash.
     *
     * @return array{list<string>, list<string>}
     */
    private function readFunctionNames(string $code): array
    {
        $statements = (new ParserFactory())->createForHostVersion()->parse($code) ?? [];
        $imported = [];
        $called = [];

        foreach ((new NodeFinder())->find($statements, static fn (): bool => true) as $node) {
            if ($node instanceof FuncCall) {
                if ($node->name instanceof Name && $node->name->isUnqualified()) {
                    $called[] = $node->name->toString();
                }

                continue;
            }

            if (!$node instanceof Use_ && !$node instanceof GroupUse) {
                continue;
            }

            foreach ($node->uses as $item) {
                if ($node->type !== Use_::TYPE_FUNCTION && $item->type !== Use_::TYPE_FUNCTION) {
                    continue;
                }

                $name = $item->name->toString();
                $calledBy = $item->getAlias()->toString();
                $imported[] = $name;

                if ($calledBy !== $name) {
                    $imported[] = $calledBy;
                }
            }
        }

        return [$imported, array_values(array_unique($called))];
    }
}
