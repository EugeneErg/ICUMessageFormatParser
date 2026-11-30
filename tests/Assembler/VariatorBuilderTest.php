<?php

declare(strict_types=1);

namespace Tests\Assembler;

use EugeneErg\ICUMessageFormatParser\Assembler\VariatorBuilder;
use EugeneErg\ICUMessageFormatParser\Assembler\VariatorLeaves;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Select;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class VariatorBuilderTest extends TestCase
{
    #[Test]
    public function keepsPluralOffsetFromThePrototype(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases($parser->parse('{n, plural, offset:1 =0 {none} one {# more} other {# more}}'));

        $this->assertSame('{n, plural, offset:1 =0 {0} one {1} other {2}}', (string) $cases->variator);
    }

    #[Test]
    public function createsSelectorsFromClassesWithoutPrototype(): void
    {
        $builder = new VariatorBuilder(['select' => Select::class, 'plural' => Plural::class]);
        $variator = $builder->build([
            'a' => ['select' => ['g' => 'male']],
            'b' => ['select' => ['g' => ['male']]],
        ]);

        $this->assertSame('{g, select, male {a} other {b}}', (string) $variator);
    }

    #[Test]
    public function usesAnyBranchWhenOtherIsMissing(): void
    {
        $variator = (new VariatorBuilder(['select' => Select::class]))->build([
            'a' => ['select' => ['g' => 'male']],
            'b' => ['select' => ['g' => 'female']],
        ]);

        $this->assertSame('{g, select, male {a} other {b}}', (string) $variator);
    }

    #[Test]
    public function returnsTheKeyWhenThereIsNoSelector(): void
    {
        $this->assertSame('only', (string) (new VariatorBuilder())->build(['only' => []]));
    }

    #[Test]
    public function failsOnUnknownSelectorType(): void
    {
        $this->expectException(InvalidMessageException::class);
        $this->expectExceptionMessage('Unknown argument type "gender".');

        (new VariatorBuilder())->build(['a' => ['gender' => ['g' => 'x']]]);
    }

    #[Test]
    public function leavesListKeysWithTheirChoices(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases($parser->parse('{a, select, x {X} other {{b, select, y {Y} other {O}}}}'));

        $this->assertSame(
            [
                ['key' => '0', 'path' => ['select|a' => 'x']],
                ['key' => '1', 'path' => ['select|a' => 'other', 'select|b' => 'y']],
                ['key' => '2', 'path' => ['select|a' => 'other', 'select|b' => 'other']],
            ],
            (new VariatorLeaves())->collect($cases),
        );
    }

    #[Test]
    public function leavesDetectMissingVariants(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases($parser->parse('{a, select, x {X} other {O}}'));
        $leaves = new VariatorLeaves();

        $leaves->assertComplete($cases);
        $this->expectException(InvalidMessageException::class);
        $leaves->assertComplete(new Cases(['1' => new Types()], $cases->variator));
    }
}
