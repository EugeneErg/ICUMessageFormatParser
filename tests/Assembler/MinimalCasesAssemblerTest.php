<?php

declare(strict_types=1);

namespace Tests\Assembler;

use EugeneErg\ICUMessageFormatParser\Assembler\MinimalCasesAssembler;
use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\ICUMessageFormatParser\Verification\EquivalenceChecker;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function strlen;

use const PHP_EOL;

/**
 * @internal
 */
final class MinimalCasesAssemblerTest extends TestCase
{
    private Parser $parser;

    protected function setUp(): void
    {
        $this->parser = new Parser();
    }

    #[DataProviderExternal(MessageCorpus::class, 'canonical')]
    #[Test]
    public function rebuildsTheOriginalMessage(string $message): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse($message));

        $this->assertSame($message, (string) (new MinimalCasesAssembler())->assemble($cases));
    }

    #[DataProviderExternal(MessageCorpus::class, 'equivalent')]
    #[RequiresPhpExtension('intl')]
    #[Test]
    public function rebuildsAnEquivalentMessage(string $message): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse($message));
        $rebuilt = (string) (new MinimalCasesAssembler())->assemble($cases);

        $difference = (new EquivalenceChecker())->firstDifference($message, $rebuilt);
        $this->assertNull($difference, $rebuilt . PHP_EOL . $difference?->describe());
    }

    #[DataProviderExternal(MessageCorpus::class, 'equivalent')]
    #[Test]
    public function isNeverLongerThanTheTree(string $message): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse($message));
        $minimal = (string) (new MinimalCasesAssembler())->assemble($cases);
        $tree = (string) (new TreeCasesAssembler())->assemble($cases);

        $this->assertLessThanOrEqual(strlen($tree), strlen($minimal));
    }

    #[DataProviderExternal(MessageCorpus::class, 'equivalent')]
    #[RequiresPhpExtension('intl')]
    #[Test]
    public function greedySearchStaysEquivalent(string $message): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse($message));
        $rebuilt = (string) (new MinimalCasesAssembler(exhaustiveLimit: 1))->assemble($cases);

        $this->assertTrue((new EquivalenceChecker())->areEquivalent($message, $rebuilt), $rebuilt);
    }

    #[Test]
    public function factorsTranslatedVariants(): void
    {
        $source = '{gender, select, male {He} female {She} other {They}} liked {count, plural, one {1 post} other {# posts}}.';
        $cases = $this->parser->typesToCases($this->parser->parse($source));
        $dictionary = [
            'He liked' => 'Он оценил',
            'She liked' => 'Она оценила',
            'They liked' => 'Они оценили',
            '1 post' => '1 пост',
            'posts' => 'постов',
        ];
        $translated = new Cases(
            array_map(fn (Types $variant): Types => $this->parser->parse(strtr((string) $variant, $dictionary)), $cases->types),
            $cases->variator,
        );

        $this->assertSame(
            '{gender, select, male {Он оценил} female {Она оценила} other {Они оценили}} {count, plural, one {1 пост} other {# постов}}.',
            (string) (new MinimalCasesAssembler())->assemble($translated),
        );
    }

    #[Test]
    public function mergesOptionsEqualToOther(): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse('{a, select, x {Same} y {Diff} other {Same}}'));

        $this->assertSame('{a, select, y {Diff} other {Same}}', (string) (new MinimalCasesAssembler())->assemble($cases));
    }

    #[Test]
    public function dropsSelectorsThatChangeNothing(): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse('{a, select, x {Same} other {Same}} text'));

        $this->assertSame('Same text', (string) (new MinimalCasesAssembler())->assemble($cases));
    }

    #[Test]
    public function doesNotCutWords(): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse('{g, select, male {He} other {She}}'));

        $this->assertSame('{g, select, male {He} other {She}}', (string) (new MinimalCasesAssembler())->assemble($cases));
    }

    #[Test]
    public function keepsEditedVariants(): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse('{g, select, male {He} other {They}} left.'));
        $edited = new Cases(['0' => new Types([new Pattern('Il est parti.')])] + $cases->types, $cases->variator);

        $this->assertSame(
            '{g, select, male {Il est parti} other {They left}}.',
            (string) (new MinimalCasesAssembler())->assemble($edited),
        );
    }

    #[Test]
    public function failsOnMissingVariant(): void
    {
        $cases = $this->parser->typesToCases($this->parser->parse('{g, select, male {He} other {They}}'));

        $this->expectException(InvalidMessageException::class);
        $this->expectExceptionMessage('No variant for case "1".');

        (new MinimalCasesAssembler())->assemble(new Cases(['0' => $cases->types['0']], $cases->variator));
    }
}
